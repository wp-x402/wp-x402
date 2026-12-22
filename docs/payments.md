# Payments

**Tools → x402 Payments** shows administrators what the paywall earned, with Mainnet and Testnet on separate tabs:

- **Earnings** in the last 7 days, the last 30 days and ever.
- **Top posts** in the last 30 days, by what they earned.
- **Requests** in the last 30 days: how many times the site asked a bot for a payment, and how many payments were made or failed. These counts cover every network.
- **Payments**, newest first: the date, post, amount, the wallet that paid, and a link to the transaction on the network's block explorer.

**Download all payments (CSV)** saves every payment on that tab's network, for bookkeeping. Dates in the file are in UTC.

The dashboard's **x402 Payments** box shows the last 7 and 30 days for the network in the settings.

## What's kept

The site logs a payment once it has settled, in its own database: the post, amount, network, payer's wallet, transaction and time, all of which are public on the blockchain. Payments from before the version that added the log aren't in it. None of this is sent to wp-x402.

The money itself never passes through the site or wp-x402: it goes from the payer's wallet to yours. If the log and your wallet disagree, the wallet is right.

## Payments that are slow to confirm

A payment settles when the blockchain confirms it, usually within seconds. When that takes longer, the payer may already have paid, so nobody is asked to pay again:

- **People** see that the payment was sent, and the page checks it for them for about half a minute. After that the button becomes **Check my payment**, which never charges them.
- **Bots** get a `202` with `"status": "pending"` and a `Retry-After` header, not a `402`. Sending the same `PAYMENT-SIGNATURE` again checks the payment, for up to a day, and returns the post once it's confirmed.

The payment is logged when it's confirmed. If someone closes the page before that, their payment reaches your wallet but isn't in the log: find it by its transaction on the blockchain.
