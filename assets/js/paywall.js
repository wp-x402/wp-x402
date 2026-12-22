/**
 * x402 browser paywall.
 *
 * Pays for a post with the reader's browser wallet (EIP-1193, e.g. Coinbase Wallet or MetaMask) using the x402
 * `exact` scheme on EVM networks: the wallet signs an EIP-3009 `TransferWithAuthorization` for the USDC amount,
 * and the signed PaymentPayload is sent back to the post's URL in the `PAYMENT-SIGNATURE` header. The server
 * verifies and settles it, then sets the reader's access cookie, so the page is reloaded to show the post.
 */
(() => {
  'use strict'

  const HEADER = 'PAYMENT-SIGNATURE'
  const SCHEME = 'exact'
  const EVM_NAMESPACE = 'eip155:'
  // Allow for clock drift between the reader's device and the chain, as the x402 clients do.
  const VALID_AFTER_SECONDS = 600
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
   * Sign the payment with the wallet, and send it to the post's URL.
   * @param {object} required The PaymentRequired object.
   * @param {object} accepted The requirement being paid.
   * @param {function(string, string=): void} setStatus
   * @returns {Promise<void>}
   */
  const pay = async (required, accepted, setStatus) => {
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

    setStatus(i18n.verifying, 'verifying')
    const response = await fetch(required.resource.url, {
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        [HEADER]: encode({
          x402Version: required.x402Version,
          resource: required.resource,
          accepted,
          payload: { signature, authorization },
          extensions: {}
        })
      }
    })

    if (!response.ok) {
      const body = await response.json().catch(() => ({}))
      throw new Error(body.error || i18n.failed)
    }

    // Paid: the response set the access cookie, so the page now renders the whole post. It starts with an element of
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

    button.hidden = false
    button.addEventListener('click', async () => {
      button.disabled = true
      try {
        await pay(required, accepted, setStatus)
      } catch (error) {
        setStatus((error && error.message) || i18n.failed, 'failed')
        button.disabled = false
        // Disabling the button dropped its focus, unless the reader has moved on.
        if (document.activeElement === document.body) {
          button.focus()
        }
      }
    })
  }

  document.querySelectorAll('.wp-x402-paywall[data-payment-required]').forEach(init)
})()
