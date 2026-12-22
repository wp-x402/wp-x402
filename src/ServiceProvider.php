<?php

declare(strict_types=1);

namespace WpX402\WpX402;

use Dwnload\WpSettingsApi\WpSettingsApi;
use Multicoin\AddressValidator\CurrencyFactory;
use Multicoin\AddressValidator\WalletAddressValidator;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Plugin\DefaultServiceProvider;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\Settings\Factory;

/**
 * Class ServiceProvider
 * Registers wp-utilities' default request & view entries, plus the plugin's own services.
 * @package WpX402
 */
class ServiceProvider extends DefaultServiceProvider
{

    public const string HTTP_FOUNDATION_REQUEST = 'http.request';
    public const string PAYMENTS = 'payments';
    public const string WALLET_ADDRESS_VALIDATOR = 'address_validator';
    public const string WP_SETTINGS_API = 'wp_settings_api';

    /**
     * Container definitions.
     * @return array<string, mixed>
     */
    public function getDefinitions(): array
    {
        return [
            ...parent::getDefinitions(),
            self::HTTP_FOUNDATION_REQUEST => static function (ContainerInterface $container): Request {
                $request = $container->get(self::REQUEST);

                return $request instanceof Request ? $request : Request::createFromGlobals();
            },
            self::PAYMENTS => static function (): Repository {
                global $wpdb;

                return new Repository($wpdb);
            },
            self::WALLET_ADDRESS_VALIDATOR => static fn(): WalletAddressValidator => new WalletAddressValidator(
                CurrencyFactory::createRegistry()
            ),
            self::WP_SETTINGS_API => static fn(): WpSettingsApi => new WpSettingsApi(
                Factory::getPluginSettings(PluginFactory::create(PLUGIN_SLUG))
            ),
        ];
    }

    /**
     * The plugin's views (src/resources/views/), for the shared View.
     * @return string[]
     */
    protected function getViewPaths(): array
    {
        return [__DIR__ . '/resources/views/'];
    }
}
