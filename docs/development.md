# Development

## Run it

1. Run `composer install`.
2. Mount or symlink this checkout into a WordPress site's `wp-content/plugins/wp-x402`, and activate it.
3. In **Settings → x402 Settings**, choose **Testnet**, add a Base Sepolia wallet and a license key.

To point the plugin at a local copy of the API or the store, use the filters below.

## Tests and checks

| Command | What it runs |
| --- | --- |
| `composer phpunit` | PHPUnit, against a WordPress test install |
| `composer phpstan` | PHPStan on changed files (`phpstan:full` for everything) |
| `composer phpcs` | PHP_CodeSniffer on changed files (`phpcs:full` for everything) |

CI (`.github/workflows/main.yml`) runs all three on PHP 8.4 and the latest WordPress.

## Layout

| Path | What it holds |
| --- | --- |
| `wp-x402.php` | Bootstrap: the version, the services and the updater |
| `src/Paywall/` | The paywall: `ForBots`, `ForHumans`, `ForRestAndFeeds`, and the post and category meta boxes |
| `src/Api/` | The calls to the API, and the bot agent list |
| `src/License/` | The store's license client, the saved license and the daily check |
| `src/Settings/` | The settings page sections |
| `src/Networks/` | Testnet and Mainnet |
| `src/ServiceProvider.php` | The shared services |

## Filters for other environments

| Filter | Changes |
| --- | --- |
| `wp_x402_api_url` | The API's URL (default `https://api.wp-x402.com`) |
| `wp_x402_license_api_url` | The store's license API (default `https://wp-x402.com/api/x402`) |

An mu-plugin can set them for a local or staging setup, for example `add_filter('wp_x402_api_url', fn(): string => 'http://localhost:8888');`.
