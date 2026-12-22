/**
 * x402 browser paywall.
 *
 * Pays for a post with the reader's browser wallet (EIP-1193, e.g. Coinbase Wallet or MetaMask) using the x402
 * `exact` scheme on EVM networks: the wallet signs an EIP-3009 `TransferWithAuthorization` for the USDC amount,
 * and the signed PaymentPayload is sent back to the post's URL in the `PAYMENT-SIGNATURE` header. The server
 * verifies and settles it, then sets the reader's access cookie, so the page is reloaded to show the post.
 *
 * A payment can be slow to confirm. Until its outcome is known, the same signed payment is sent again, which can't
 * charge the reader twice, and they're never asked to sign another.
 */
(() => {
  'use strict'

  const HEADER = 'PAYMENT-SIGNATURE'
  const SCHEME = 'exact'
  const EVM_NAMESPACE = 'eip155:'
  // Allow for clock drift between the reader's device and the chain, as the x402 clients do.
  const VALID_AFTER_SECONDS = 600
  const HTTP_ACCEPTED = 202
  const HTTP_SERVER_ERROR = 500
  const RETRY_SECONDS = 5
  const TRIES = 6
  const i18n = window.wpX402Paywall || {}

  const TYPES = {
    EIP712Domain: [
      { name: 'name', type: 'string' },
      { name: 'version', type: 'string' },
      { name: 'chainId', type: 'uint256' },
      { name: 'verifyingContract', type: 'address' }
    ],
    TransferWithAuthorization: [
      { name: 'from', type: 'address' },
      { name: 'to', type: 'address' },
      { name: 'value', type: 'uint256' },
      { name: 'validAfter', type: 'uint256' },
      { name: 'validBefore', type: 'uint256' },
      { name: 'nonce', type: 'bytes32' }
    ]
  }

  /** Decode base64 JSON (UTF-8). */
  const decode = (value) =>
    JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(value), (c) => c.charCodeAt(0))))

  /** Encode JSON as base64 (UTF-8). */
  const encode = (value) =>
    btoa(Array.from(new TextEncoder().encode(JSON.stringify(value)), (b) => String.fromCharCode(b)).join(''))

  /** A random 32-byte hex nonce. */
  const nonce = () =>
    '0x' + Array.from(crypto.getRandomValues(new Uint8Array(32)), (b) => b.toString(16).padStart(2, '0')).join('')

  /**
   * Return the EVM `exact` requirement the reader can pay, if any.
   * @param {object} required The PaymentRequired object.
   * @returns {object|undefined}
   */
  const getAccepted = (required) =>
    (required.accepts || []).find(
      (accepts) => accepts.scheme === SCHEME && String(accepts.network).startsWith(EVM_NAMESPACE) && accepts.extra
    )

  /**
   * Sign the payment with the wallet.
   * @param {object} required The PaymentRequired object.
   * @param {object} accepted The requirement being paid.
   * @param {function(string, string=): void} setStatus
   * @returns {Promise<string>} The PAYMENT-SIGNATURE header.
   */
  const sign = async (required, accepted, setStatus) => {
    const { ethereum } = window
    const chainId = Number(accepted.network.slice(EVM_NAMESPACE.length))

    setStatus(i18n.paying, 'paying')
    const [from] = await ethereum.request({ method: 'eth_requestAccounts' })
    if (Number(await ethereum.request({ method: 'eth_chainId' })) !== chainId) {
      await ethereum.request({
        method: 'wallet_switchEthereumChain',
        params: [{ chainId: '0x' + chainId.toString(16) }]
      })
    }

    const now = Math.floor(Date.now() / 1000)
    const authorization = {
      from,
      to: accepted.payTo,
      value: String(accepted.amount),
      validAfter: String(now - VALID_AFTER_SECONDS),
      validBefore: String(now + Number(accepted.maxTimeoutSeconds)),
      nonce: nonce()
    }
    const signature = await ethereum.request({
      method: 'eth_signTypedData_v4',
      params: [
        from,
        JSON.stringify({
          types: TYPES,
          primaryType: 'TransferWithAuthorization',
          domain: {
            name: accepted.extra.name,
            version: accepted.extra.version,
            chainId,
            verifyingContract: accepted.asset
          },
          message: authorization
        })
      ]
    })

    return encode({
      x402Version: required.x402Version,
      resource: required.resource,
      accepted,
      payload: { signature, authorization },
      extensions: {}
    })
  }

  /**
   * Send the payment to the post's URL, until the site says whether it went through.
   * No answer, a server error and a 202 all mean it may have.
   * @param {object} required The PaymentRequired object.
   * @param {string} payment The PAYMENT-SIGNATURE header.
   * @param {function(string, string=): void} setStatus
   * @returns {Promise<boolean>} Whether it's paid: false when that isn't known yet.
   * @throws {Error} When the payment was refused.
   */
  const send = async (required, payment, setStatus) => {
    setStatus(i18n.verifying, 'verifying')
    for (let tries = 1; tries <= TRIES; tries++) {
      const response = await fetch(required.resource.url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', [HEADER]: payment }
      }).catch(() => null)

      if (response && response.status !== HTTP_ACCEPTED && response.status < HTTP_SERVER_ERROR) {
        if (!response.ok) {
          const body = await response.json().catch(() => ({}))
          throw new Error(body.error || i18n.failed)
        }
        return true
      }

      setStatus(i18n.confirming, 'verifying')
      if (tries < TRIES) {
        const seconds = Number(response && response.headers.get('Retry-After')) || RETRY_SECONDS
        await new Promise((resolve) => setTimeout(resolve, seconds * 1000))
      }
    }

    return false
  }

  /**
   * Show the post, once it's paid.
   */
  const unlock = () => {
    // The response set the access cookie, so the page now renders the whole post. It starts with an element of
    // this ID (ForHumans::UNLOCKED_ID), which moves a keyboard or screen reader there instead of to the page's top.
    if (i18n.unlocked) {
      window.location.hash = i18n.unlocked
    }
    window.location.reload()
  }

  /**
   * Set up a paywall element's pay button.
   * @param {HTMLElement} paywall
   */
  const init = (paywall) => {
    const button = paywall.querySelector('.wp-x402-paywall__pay')
    const status = paywall.querySelector('.wp-x402-paywall__status')
    // The state is for styles: the message says the same in words, and the live region announces it.
    const setStatus = (message, state = '') => {
      paywall.dataset.state = state
      status.textContent = message || ''
    }

    let required
    try {
      required = decode(paywall.dataset.paymentRequired)
    } catch {
      return
    }

    const accepted = getAccepted(required)
    if (!accepted) {
      setStatus(i18n.unsupported)
      return
    }
    if (!window.ethereum) {
      setStatus(i18n.noWallet)
      return
    }

    const label = button.textContent
    // The signed payment, until its outcome is known.
    let payment = null

    button.hidden = false
    button.addEventListener('click', async () => {
      button.disabled = true
      try {
        payment = payment || (await sign(required, accepted, setStatus))
        if (await send(required, payment, setStatus)) {
          unlock()
          return
        }
        setStatus(i18n.unconfirmed, 'pending')
        button.textContent = i18n.check
      } catch (error) {
        payment = null
        setStatus((error && error.message) || i18n.failed, 'failed')
        button.textContent = label
      }
      button.disabled = false
      // Disabling the button dropped its focus, unless the reader has moved on.
      if (document.activeElement === document.body) {
        button.focus()
      }
    })
  }

  document.querySelectorAll('.wp-x402-paywall[data-payment-required]').forEach(init)
})()
