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
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use WpX402\WpX402\Settings\Factory;
use function apply_filters;
use function is_array;
use function is_string;

/**
 * Class ServiceProvider
 * Registers wp-utilities' default request & view entries, plus the plugin's own services.
 * @package WpX402
 */
class ServiceProvider extends DefaultServiceProvider
{

    public const string HTTP_FOUNDATION_REQUEST = 'http.request';
    public const string LICENSE_API_URL = 'https://wp-x402.com/';
    public const string LICENSE_DATA = 'license_data';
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
            self::LICENSE_DATA => static fn(): array => self::getLicenseData(),
            self::WALLET_ADDRESS_VALIDATOR => static fn(): WalletAddressValidator => new WalletAddressValidator(
                CurrencyFactory::createRegistry()
            ),
            self::WP_SETTINGS_API => static fn(): WpSettingsApi => new WpSettingsApi(
                Factory::getPluginSettings(PluginFactory::create(PLUGIN_SLUG))
            ),
        ];
    }

    /**
     * The EDD store URL for license checks and plugin updates. Filter with `wp_x402_license_api_url`.
     * @return string
     */
    public static function getLicenseApiUrl(): string
    {
        $url = apply_filters('wp_x402_license_api_url', self::LICENSE_API_URL);

        return is_string($url) && $url !== '' ? $url : self::LICENSE_API_URL;
    }

    /**
     * Build the EDD License Manager's config data array.
     * @return array<string, mixed>
     */
    public static function getLicenseData(): array
    {
        /** @var array<string, mixed>|null $data */
        static $data;
        if (is_array($data)) {
            return $data;
        }
        $data = [
            'api_url' => self::getLicenseApiUrl(),
            'license' => License::getLicenseKey(PLUGIN_SLUG),
            'item_name' => 'x402', // Name of this plugin (matching your EDD Download title).
            'author' => 'wp-x402',
            'item_id' => 14,
            'version' => VERSION,
        ];
        return $data;
    }
}
