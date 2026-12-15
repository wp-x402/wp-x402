# Settings

The settings live in **Settings → x402 Settings** in the WordPress admin.

## License

Paste the license key from your wp-x402.com purchase into **License Key** and save. The plugin activates the key for this site with the store, which counts it against your plan's site limit, and checks it again once a day.

**While the license isn't valid, the paywall is off and posts are free to read.** That covers a key that's missing, expired, disabled or out of sites. To move a license to another site, remove the key here first: that frees the site.

## General

| Setting | What it does | Default |
| --- | --- | --- |
| Network | **Testnet** (Base Sepolia, test USDC) or **Mainnet** (real USDC). Mainnet charges real money. | Testnet |
| Account | The wallet type payments go to: EVM (Base) or Solana. Browser payments need EVM; Solana works for bots only. | EVM |
| EVM Wallet / Solana Wallet | The address that receives payments for that account type | none |
| Price | What a post costs, in USDC | 0.01 |
| Access Duration | How many hours a person keeps access to a post after paying | 24 |

## What's paywalled

- **Posts:** every post has a **Paywall** box with **Enable Paywall**, which is on by default.
- **Categories:** to make a category's posts free, edit the category and tick **Remove Paywall from Category**.
- **Pages and custom post types** aren't paywalled.
- **Anyone who can edit a post** always sees it in full, so check the paywall in a private window.
- **The more tag:** a post shows everything before its *more* block, then the paywall.
- **REST API and feeds:** the paywall applies there too.

## Agents

The **Agents** list shows the bot user agents the plugin recognizes, from [ai.robots.txt](https://github.com/ai-robots-txt/ai.robots.txt), updated weekly. Bots on the list get an x402 payment request instead of the post.

## Misc

**Allow telemetry** sends counts of payment attempts, successes and failures to wp-x402. It's off unless you tick it.
