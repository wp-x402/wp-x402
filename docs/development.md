# Development

## Install

### With Composer

The package is `wp-x402/wp-x402`, of type `wordpress-plugin`. It goes on [Packagist](https://packagist.org/) at launch. Until then, add this repository to the site's `composer.json`:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/wp-x402/wp-x402"
    }
  ]
}
```

Then require it:

```sh
composer require wp-x402/wp-x402
```

The site needs [`composer/installers`](https://github.com/composer/installers) to put the plugin in its plugins directory; [Bedrock](https://roots.io/bedrock/) sites already have it. The plugin's dependencies install into the site's `vendor/`, so the site must load Composer's autoloader, as Bedrock does. Then activate the plugin as usual, for example with `wp plugin activate wp-x402`.

Once it's on Packagist, the `repositories` entry is no longer needed.

### From a release

Download `wp-x402.zip` from the [latest release](https://github.com/wp-x402/wp-x402/releases/latest) and upload it under **Plugins → Add New → Upload Plugin**. The zip includes its dependencies. Sites installed this way update from GitHub releases (see [Releases](releases.md)).

## Run it from a checkout

1. Run `composer install`.
2. Mount or symlink this checkout into a WordPress site's `wp-content/plugins/wp-x402`, and activate it.
3. In **Settings → x402 Settings**, choose **Testnet**, add a Base Sepolia wallet and a license key.

To point the plugin at a local copy of the API or the store, use the filters below.

## Tests and checks

| Command | What it runs |
| --- | --- |
| `composer phpunit` | PHPUnit, against a WordPress test install |
| `composer phpstan` | PHPStan on changed files (`phpstan:full` for everything). CI doesn't run it for now, until it moves to a shared wp-utilities-dev action. |
| `composer phpcs` | PHP_CodeSniffer on changed files (`phpcs:full` for everything) |

CI (`.github/workflows/main.yml`) runs PHPUnit and PHP_CodeSniffer on PHP 8.4 and the latest WordPress.

## Layout

| Path | What it holds |
| --- | --- |
| `wp-x402.php` | Bootstrap: the version, the services and the updater |
| `src/Paywall/` | The paywall: `ForBots`, `ForHumans`, `ForRestAndFeeds`, and the post and category meta boxes |
| `src/Admin/` | The Site Health test and info, and the suggested privacy policy text |
| `src/Uninstaller.php` | What `uninstall.php` deletes, when the site's settings ask for it |
| `src/Payments/` | The payments log, and the Tools → x402 Payments page, dashboard box and CSV download that read it |
| `src/Api/` | The calls to the API, and the bot agent list |
| `src/License/` | The store's license client, the saved license and the daily check |
| `src/Settings/` | The settings page sections |
| `src/Telemetry/` | The daily report a site sends when it allows telemetry |
| `src/Networks/` | Testnet and Mainnet |
| `src/ServiceProvider.php` | The shared services |

## Filters for other environments

| Filter | Changes |
| --- | --- |
| `wp_x402_api_url` | The API's URL (default `https://api.wp-x402.com`) |
| `wp_x402_license_api_url` | The store's license API (default `https://wp-x402.com/api/x402`) |

An mu-plugin can set them for a local or staging setup, for example `add_filter('wp_x402_api_url', fn(): string => 'http://localhost:8888');`.
