# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

This is a WordPress plugin called "x402" that implements a payments middleware for WordPress. It provides a paywall
system that allows content to be restricted based on payment verification, primarily targeting bots and automated
systems.

Key features include:

- Bot detection and handling for automated requests
- Payment verification using blockchain-based payment systems
- Integration with WordPress post and category paywall settings
- License validation against the wp-x402.com store's `/api/x402` license API
- A payments log (Tools → x402 Payments), and an opt-in, anonymous daily telemetry report

## Architecture and Structure

The plugin follows a structured PHP architecture with:

- Main plugin namespace: `WpX402\WpX402`
- Core functionality organized in `src/` directory
- Paywall system with different implementations (bots, regular users)
- API integration for payment verification
- Settings and configuration management
- Telemetry and event tracking

Key components:

- `src/Paywall/ForBots.php` - Main bot paywall handler
- `src/Api/Bots.php` - Bot agent detection and management
- Various service providers and models for payment handling
- WordPress integration hooks and filters

## Development Setup

### Prerequisites

- PHP 8.4 or higher
- WordPress 6.8 or higher
- Composer for dependency management

### Commands

#### Installation

```bash
composer install
```

#### Code Quality

```bash
# Run PHP_CodeSniffer
composer phpcs

# Run PHPStan
composer phpstan

# Run full PHP_CodeSniffer
composer phpcs:full

# Run full PHPStan
composer phpstan:full
```

#### Testing

```bash
# Run PHPUnit tests
composer phpunit

# Run PHPUnit with coverage
composer phpunit:coverage
```

### Key Files to Understand

- `src/Paywall/ForBots.php` - Core bot paywall logic
- `src/Api/Bots.php` - Bot detection and agent management
- `src/functions.php` - Global plugin functions
- `composer.json` - Dependencies and scripts

### WordPress Integration

The plugin integrates with WordPress through:

- WordPress hooks (`template_redirect`, etc.)
- WordPress settings API for configuration
- WordPress post and category paywall settings
- WordPress transient API for caching bot agents

### External Dependencies

- `thefrosty/wp-utilities` - Common WordPress utilities, including the post and category paywall settings (`PostMeta`).
  It brings `symfony/http-foundation` (HTTP request/response handling), so don't require that directly.

## Accessibility

Everything people see or use must meet [WCAG 2.2](https://www.w3.org/TR/WCAG22/) Level AA, on the front end and in wp-admin. That covers WCAG 2.1 AA, the standard the US Department of Justice adopted for web content under the ADA. It applies to every visual or functional change: new markup, styles, scripts, emails and copy. A failure is a bug to fix in the same pull request, not polish for later.

- **Semantic HTML first:** real `<button>`, `<a href>`, `<label for>`, `<fieldset>`/`<legend>`, lists, and headings in order. Use ARIA only where HTML has no element for it, never to make a `<div>` act like a button.
- **Keyboard:** everything works by keyboard alone, in reading order, with no traps. Focus is always visible (`:focus-visible`, a 3:1 indicator not hidden by other content). A dialog moves focus in, keeps it there, closes on Escape and returns focus to what opened it.
- **Contrast:** text 4.5:1 (3:1 at 24px, or 18.66px bold); icons, input borders and focus rings 3:1 against what's next to them.
- **Not colour alone:** status, errors, the selected option and links in text also carry words, an icon or an underline.
- **Forms:** each field has a visible label and its purpose (`autocomplete` where it fits). An error names the field and how to fix it, is tied to it with `aria-describedby`, and is announced. Required fields say so in text.
- **Changes on the page** (a Turbo frame, a status that updates, a payment confirming) are announced through a polite live region, without moving focus unless the user asked for it.
- **Images and icons:** decorative SVGs get `aria-hidden="true" focusable="false"`; images that carry meaning get alt text; an icon-only button or link gets an accessible name.
- **Size and layout:** targets at least 24×24 CSS px (44×44 for primary actions). Pages work at 200% zoom and reflow at 320px wide without sideways scrolling.
- **Motion and time:** honour `prefers-reduced-motion`, nothing flashes more than three times a second, and anything that moves or refreshes by itself can be paused or is short and announced.
- **Words:** the page has a `lang`; link and button text says what it does ("Compare plans", not "Click here"); a link that opens a new tab says so.

**Check every change** before the pull request: run [axe](https://www.deque.com/axe/) (the browser extension) with no violations, tab through it with the keyboard alone, and try it with VoiceOver (development is on macOS). Say in the pull request what you checked.

In this plugin that means:

- **The human paywall** (`src/Paywall/ForHumans.php`, `assets/js/paywall.js`): the teaser, price and pay button are announced in order. Each step of a wallet payment (connecting, waiting for approval, confirming, paid, failed) is announced through a live region. When the post unlocks, focus moves to its content. The wallet's own prompt belongs to the wallet; everything the plugin draws around it is accessible.
- **Filtered HTML** (`wp_x402_paywall_html`, `wp_x402_archive_html`, `wp_x402_editor_notice_html`): the default markup meets these rules, and the docs for each filter say so.
- **The editor notice and the admin settings** (`src/Settings/`, built on WpSettingsApi) use labelled controls and real notices. The post's x402 box (`src/Paywall/Meta/Post.php`) has a labelled select.
- **Bot responses** (HTTP 402 and JSON) aren't pages, but any HTML the plugin returns, an error page included, follows the same rules.
