# Development

## Run it

The quickest way is [wp-x402/local](https://github.com/wp-x402/local). It runs a test WordPress site with this checkout mounted as the plugin, next to the API and the store, and sets up a wallet, a license and a sample post.

1. Run `composer install` in this repo.
2. Check it out next to wp-x402/local.
3. Follow that repo's README.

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

wp-x402/local's mu-plugin uses both to point the test site at the local stack.
