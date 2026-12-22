# Settings

The settings live in **Settings → x402 Settings** in the WordPress admin.

## License

Paste the license key from your wp-x402.com purchase into **License Key** and save. The plugin activates the key for this site with the store, which counts it against your plan's site limit, and checks it again once a day. **Status**, under the key, shows the license's state as a badge (Active, Expired, Disabled, Not found, No sites left, Not active, or No license) with what it means, when it renews or expires, and this month's paid requests.

**On Mainnet, the paywall is off while the license isn't valid, and posts are free to read.** That covers a key that's missing, expired, disabled or out of sites. To move a license to another site, remove the key here first: that frees the site.

**Paid requests.** Each plan includes a number of paid requests (settled payments) a month, counted across every site on the license. **Status** shows this month's count against the limit and the date it resets, as of the last daily check, with an **At the limit** or **Payments paused** badge when one applies. From the limit, every wp-admin screen shows administrators a note; payments keep working up to 120% of it. Past that, payments pause until the count resets: the paywall still shows, but visitors and bots can't pay, and administrators see a warning with a link to upgrade on wp-x402.com. A payment the API refuses for this answers the client 429 with a `Retry-After` until the reset, and the site shows the warning straight away, before its next daily check.

**Testnet needs no license.** Any site can try the plugin on Testnet: the API serves it as a trial, limited to a number of requests an hour per server, and answers 429 past that. A valid license lifts the limit on Testnet too.

## Is it working?

**Tools → Site Health** has a test for the paywall. It says when the paywall is off and why (a wallet address that isn't valid, or Mainnet without an active license), when payments are paused for the month, and when a Mainnet site doesn't use HTTPS, which browser wallets need.

Its **Info** tab has an **x402 paywall** section with the version, settings and license status, for a support request. The wallet address is shortened, and the license key isn't in it.

## General

| Setting | What it does | Default |
| --- | --- | --- |
| Network | **Testnet** (Base Sepolia, test USDC) or **Mainnet** (real USDC). Mainnet charges real money and needs a license. | Testnet |
| Account | The wallet type payments go to: EVM (Base) or Solana. Browser payments need EVM; Solana works for bots only. | EVM |
| EVM Wallet / Solana Wallet | The address that receives payments for that account type | none |
| Price | What a post costs, in USDC | 0.01 |
| Access Duration | How many hours a person keeps access to a post after paying | 24 |

## What's paywalled

- **Posts:** every post has a **Paywall** setting in the editor's sidebar:
  - **Follow its categories** (the default): paywalled, unless one of its categories is free.
  - **Always paywall**: paywalled, even in a free category.
  - **Never paywall**: free, even when its categories are paywalled.
- **Categories:** to make a category's posts free, edit the category and tick **Remove Paywall from Category**. Posts
  set to **Always paywall** stay paywalled.
- **Pages and custom post types** aren't paywalled.
- **Anyone who can edit a post** always sees it in full, so check the paywall in a private window. On a paywalled post they also see a notice above it: what visitors see and pay, or why the paywall is off for everyone (a wallet that isn't valid, or Mainnet without a license). Administrators get a link to these settings. Filter who sees it with `wp_x402_show_editor_notice`, and its HTML with `wp_x402_editor_notice_html`.
- **The more tag:** a post shows everything before its *more* block, then the paywall.
- **REST API and feeds:** the paywall applies there too.
- **Archives:** the blog, category, tag and search pages show a paywalled post's teaser and a **Continue reading** link to it. A post with a *more* block shows what's before it, as usual. Filter the HTML with `wp_x402_archive_html`.
- **Excerpts:** an excerpt that would be the whole post (one shorter than the excerpt length) is left empty. Write a manual excerpt to show one.

## Styling the paywall

The paywall takes your theme's fonts, colours and button style. To change the box, set these in **Appearance → Customize → Additional CSS** or your theme:

```css
.wp-x402-paywall {
  --wp-x402-paywall-background: #f6f5f2;
  --wp-x402-paywall-border: 2px solid currentColor;
  --wp-x402-paywall-padding: 2rem;
  --wp-x402-paywall-radius: 0;
}
```

For more than that, style these classes. The plugin's own rules have no specificity (`:where()`), so yours win.

| Class | What it is |
| --- | --- |
| `.wp-x402-paywall` | The box on a post. While someone pays, `data-state` on it is `paying`, `verifying`, `pending` (sent, not confirmed yet) or `failed`. |
| `.wp-x402-paywall__pay` | The pay button, shown once a browser wallet is found |
| `.wp-x402-paywall__status` | The line that says how the payment is going. Keep it visible: it's how people learn a payment failed. |
| `.wp-x402-paywall__more` | The **Continue reading** link in archives |
| `.wp-x402-notice` | What people who can edit the post see instead |

Text needs a contrast of at least 4.5:1 on its background, and the button's focus ring 3:1.

To leave the plugin's stylesheet out, untick **Style the paywall** below, or for some posts only:

```php
add_filter('wp_x402_paywall_styles', static fn(bool $on, WP_Post $post): bool => $on && $post->post_type === 'post', 10, 2);
```

## Agents

The **Agents** list shows the bot user agents the plugin recognizes, from [ai.robots.txt](https://github.com/ai-robots-txt/ai.robots.txt), updated weekly. Bots on the list get an x402 payment request instead of the post.

Change the list with the `wp_x402_agents` filter. Each key is a name looked for in the User-Agent header (ignoring case); the value is that agent's details from ai.robots.txt, which the paywall doesn't use, so `[]` will do. The filter runs after the weekly cache, so a change shows up at once, and it still runs when the list couldn't be downloaded (it gets an empty array).

```php
add_filter('wp_x402_agents', static function (array $agents): array {
    $agents['MyBot'] = []; // Charge MyBot too.
    unset($agents['Applebot-Extended']); // Let Applebot-Extended through.

    return $agents;
});
```

## Misc

**Style the paywall** gives the paywall a simple box in your theme's own colours and fonts. It's on unless you untick it, and any rule in your theme or custom CSS wins over it. See [Styling the paywall](#styling-the-paywall).

**Allow telemetry** sends wp-x402.com one anonymous report a day, in the background. It's off unless you tick it, works without a license, and helps decide which versions to support and what to work on. A report has:

- the versions of the plugin, WordPress, PHP and the database, and which database and web server they run on
- the network and account type in the settings, whether the site has a valid license, and whether it's a multisite
- how many payments the site asked for, received and failed to receive on each of the last 7 days
- a random ID for the site, so its next report replaces this one

It never has the site's address, license key, wallet, prices, posts or anything about a visitor. The request comes from your server's IP address, like any other.

**Messages from wp-x402.** News and notices from wp-x402.com, such as a release or planned maintenance, come with the daily license check, which also sends the newest message ID the site has, and nothing else; new ones arrive within a day. These settings always show every current message, dismissed or not, by the **Save All Changes** button. A message wp-x402.com ends goes away with the next check.

**Show messages from wp-x402 across wp-admin** also shows them to administrators as notices on every other wp-admin screen. It's off unless you tick it. Each of those notices has a **Dismiss** button.

**Delete everything with the plugin** deletes the settings, license key, payments log, and the paywall choices on posts and categories when you delete the plugin, and takes the site off its license. It's off unless you tick it, so deleting the plugin to install it another way loses nothing. [Download your payments](payments.md) first if you need them for your records.

## Your privacy policy

**Settings → Privacy → Policy Guide** has text to copy about paying for posts: what's kept about a payment, who handles it, that it's on a public blockchain, and the cookie that remembers it. It's a starting point, not legal advice.
