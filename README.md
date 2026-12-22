<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/banner-dark.png">
  <img src=".github/assets/banner.png" alt="wp-x402. Get paid when AI bots and readers open your WordPress posts." width="1280">
</picture>

# wp-x402

[![Latest release](https://img.shields.io/github/v/release/wp-x402/wp-x402?color=ffcd05&labelColor=191921&style=flat-square&label=release&logo=github&logoColor=ffcd05)](https://github.com/wp-x402/wp-x402/releases/latest)
[![Tests](https://img.shields.io/github/actions/workflow/status/wp-x402/wp-x402/main.yml?branch=main&color=ffcd05&labelColor=191921&style=flat-square&label=tests&logo=githubactions&logoColor=ffcd05)](https://github.com/wp-x402/wp-x402/actions/workflows/main.yml)
[![PHP 8.4 or later](https://img.shields.io/badge/PHP-8.4%2B-ffcd05?labelColor=191921&style=flat-square&logo=php&logoColor=ffcd05)](#requirements)
[![WordPress 6.7 or later](https://img.shields.io/badge/WordPress-6.7%2B-ffcd05?labelColor=191921&style=flat-square&logo=wordpress&logoColor=ffcd05)](#requirements)
[![x402 version 2](https://img.shields.io/badge/x402-v2-ffcd05?labelColor=191921&style=flat-square)](https://www.x402.org/)
[![MIT license](https://img.shields.io/github/license/wp-x402/wp-x402?color=ffcd05&labelColor=191921&style=flat-square)](LICENSE)

**Get paid when AI bots and readers open your posts.** wp-x402 puts an HTTP 402 paywall on the WordPress posts you choose. Bots and readers pay in USDC through [x402](https://www.x402.org/), straight to your wallet.

[![Download free](https://img.shields.io/badge/Download_free-ffcd05?style=for-the-badge&logo=wordpress&logoColor=0a0500)](https://github.com/wp-x402/wp-x402/releases/latest/download/wp-x402.zip)
[![See pricing](https://img.shields.io/badge/See_pricing-ffcd05?style=for-the-badge)](https://wp-x402.com/pricing/)
[![Read the docs](https://img.shields.io/badge/Read_the_docs-ffcd05?style=for-the-badge)](docs/README.md)

Free on Testnet. A license for Mainnet.

## One paywall, two kinds of visitor

| Bots pay per request | Readers pay in the browser |
| --- | --- |
| AI crawlers on the [ai.robots.txt](https://github.com/ai-robots-txt/ai.robots.txt) list get an x402 payment request instead of the post, and pay to read it. | People see a teaser, pay with MetaMask or Coinbase Wallet, and keep access for 24 hours, or as long as you choose. |

**Paid straight to you.** USDC goes from the payer to your wallet. wp-x402 never holds it and takes no cut.

## How it works

```mermaid
%%{init: {"sequence": {"mirrorActors": false}, "themeVariables": {"actorBkg": "#ffcd05", "actorBorder": "#8a6400", "actorTextColor": "#0a0500", "actorLineColor": "#a37800", "noteBkgColor": "#fff8db", "noteBorderColor": "#8a6400", "noteTextColor": "#0a0500"}}}%%
sequenceDiagram
    participant Bot as AI bot
    participant Site as Your site
    participant API as wp-x402 API
    Bot->>Site: Open a post
    Site-->>Bot: 402 Payment Required, with the price
    Bot->>Site: The same request, with a signed payment
    Site->>API: Check and settle the payment
    Note over Bot,API: USDC moves from the bot's wallet to yours
    API-->>Site: Settled
    Site-->>Bot: 200 OK, with the post
```

Readers take the same path from a button on the page, with their browser wallet.

<details>
<summary><strong>See what a bot gets</strong></summary>

Before it pays, a **402** with the price and where to send it. The `PAYMENT-REQUIRED` header is Base64; decoded, it reads:

```json
{
  "x402Version": 2,
  "error": "`PAYMENT-SIGNATURE` header is required",
  "resource": {
    "url": "https://example.com/a-paywalled-post/",
    "description": "Payment Required",
    "mimeType": "text/html"
  },
  "accepts": [
    {
      "scheme": "exact",
      "network": "eip155:84532",
      "amount": "10000",
      "asset": "0x036CbD53842c5426634e7929541eC2318f3dCF7e",
      "payTo": "0xYourWallet",
      "maxTimeoutSeconds": 60,
      "extra": { "name": "USDC", "version": "2" }
    }
  ]
}
```

That's 0.01 USDC (it has 6 decimals) on Base Sepolia, the test network. Once it has paid, a **200** with the post:

```json
{
  "status": "paid",
  "access": "granted",
  "title": "A paywalled post",
  "content": "The whole post, as text.",
  "id": 42,
  "date": "2026-12-22T09:00:00+00:00"
}
```

Try it on a paywalled post of your own:

```sh
curl -i -A "GPTBot" https://example.com/a-paywalled-post/
```

</details>

## Set up in a few minutes

1. **Install it.** [Download wp-x402.zip](https://github.com/wp-x402/wp-x402/releases/latest/download/wp-x402.zip) and upload it under **Plugins → Add New → Upload Plugin**, or [use Composer](docs/development.md#with-composer).
2. **Add your wallet and price** in **Settings → x402 Settings**. Pick Testnet to try it, or Mainnet with a license.
3. **Choose what's paywalled.** Each post follows its categories, or is always or never paywalled.
4. **Get paid.** See what came in under **Tools → x402 Payments**.

> [!TIP]
> Try the whole thing on Testnet first, with test USDC on Base Sepolia. No license, no card. Open the post in a private window: anyone who can edit it sees it in full.

> [!IMPORTANT]
> Mainnet charges real USDC and needs a [license](https://wp-x402.com/pricing/). Without a valid one the paywall is off, and your posts are free to read. Every plan has the same features; they differ in how many sites and paid requests a month they cover.

## What's included

- **A payments log:** earnings, top posts and every transaction, with a CSV download for your books.
- **No side doors:** the paywall also covers feeds, archives and the REST API.
- **Your theme's look:** it takes your fonts, colours and button style, and [CSS variables](docs/settings.md#styling-the-paywall) change the rest.
- **No double charges:** when a payment is slow to confirm, nobody is asked to pay again.
- **Help when it's off:** a Site Health test says whether the paywall is working, and why not.
- **Private by default:** telemetry is anonymous, and off unless you turn it on.

## Make it yours

Change which bots pay with a filter:

```php
add_filter('wp_x402_agents', static function (array $agents): array {
    $agents['MyBot'] = []; // Charge MyBot too.
    unset($agents['Applebot-Extended']); // Let Applebot-Extended through.

    return $agents;
});
```

[Settings](docs/settings.md) has the others, for the paywall's HTML, styles and notices.

## Requirements

- WordPress 6.7 or later
- PHP 8.4 or later
- A wallet address that can receive USDC: Base for bots and readers, or Solana for bots only
- HTTPS on Mainnet, which browser wallets need

## Docs

| Doc | What's in it |
| --- | --- |
| [Settings](docs/settings.md) | Setting it up, choosing what's paywalled, and styling it |
| [Payments](docs/payments.md) | What the paywall earned, and the CSV download |
| [Development](docs/development.md) | Composer, running it from a checkout, tests and code layout |
| [Releases](docs/releases.md) | Versions, and how sites update |

Found a bug or have an idea? [Open an issue](https://github.com/wp-x402/wp-x402/issues).

wp-x402 is [MIT licensed](LICENSE).
