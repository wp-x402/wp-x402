<?php

declare(strict_types=1);

namespace WpX402\WpX402;

use Dwnload\EddSoftwareLicenseManager\Edd\License;
use Dwnload\WpSettingsApi\WpSettingsApi;
use Multicoin\AddressValidator\CurrencyFactory;
use Multicoin\AddressValidator\WalletAddressValidator;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Plugin\DefaultServiceProvider;
use WpX402\WpX402\Settings\Factory;
use function apply_filters;
use function is_array;

/**
 * Class ServiceProvider
 * Registers wp-utilities' default request & view entries, plus the plugin's own services.
 * @package WpX402
 */
class ServiceProvider extends DefaultServiceProvider
{

    public const string HTTP_FOUNDATION_REQUEST = 'http.request';
    public const string LICENSE_DATA = 'license_data';
    public const string WALLET_ADDRESS_VALIDATOR = 'address_validator';
    public const string WP_SETTINGS_API = 'wp_settings_api';

    /**
     * Container definitions.
     * @return array<string, callable>
     */
    public function getDefinitions(): array
    {
        return [
            ...parent::getDefinitions(),
            self::HTTP_FOUNDATION_REQUEST => static fn(ContainerInterface $container): Request => $container->get(
                self::REQUEST
            ),
            self::LICENSE_DATA => static fn(): array => self::getLicenseData(),
            self::WALLET_ADDRESS_VALIDATOR => static fn(): WalletAddressValidator => new WalletAddressValidator(
                CurrencyFactory::createRegistry()
            ),
            self::WP_SETTINGS_API => static fn(ContainerInterface $container): WpSettingsApi => new WpSettingsApi(
                Factory::getPluginSettings($container->get(PLUGIN_SLUG))
            ),
        ];
    }

    /**
     * Build the EDD License Manager's config data array.
     * @return array<string, int|string>
     */
    private static function getLicenseData(): array
    {
        static $data;
        if (is_array($data)) {
            return $data;
        }
        $data = [
            'api_url' => apply_filters('wp_x402_license_api_url', 'https://wp-x402.com/'),
            'license' => License::getLicenseKey(PLUGIN_SLUG),
            'item_name' => 'x402', // Name of this plugin (matching your EDD Download title).
            'author' => 'wp-x402',
            'item_id' => 14,
            'version' => VERSION,
        ];
        return $data;
    }
}
