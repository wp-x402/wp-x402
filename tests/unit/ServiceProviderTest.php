<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests;

use DI\Container;
use DI\ContainerBuilder;
use Dwnload\WpSettingsApi\WpSettingsApi;
use Multicoin\AddressValidator\WalletAddressValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Plugin\ContainerWriter;
use TheFrosty\WpUtilities\Plugin\DefaultServiceProvider;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Factory;
use function add_filter;
use function remove_all_filters;
use const WpX402\WpX402\VERSION;

/**
 * Class ServiceProviderTest
 * @package WpX402\WpX402\Tests
 */
#[CoversClass(ServiceProvider::class)]
#[UsesClass(Factory::class)]
class ServiceProviderTest extends TestCase
{

    /**
     * Test getDefinitions() registers the default and plugin services.
     */
    public function testGetDefinitions(): void
    {
        $container = new ContainerBuilder()->useAutowiring(true)->build();
        foreach ((new ServiceProvider())->getDefinitions() as $id => $value) {
            ContainerWriter::set($container, $id, $value);
        }

        // wp-utilities' defaults.
        $this->assertInstanceOf(Request::class, $container->get(DefaultServiceProvider::REQUEST));
        // The plugin's request entry is the same request.
        $this->assertSame(
            $container->get(DefaultServiceProvider::REQUEST),
            $container->get(ServiceProvider::HTTP_FOUNDATION_REQUEST)
        );
        $this->assertInstanceOf(
            WalletAddressValidator::class,
            $container->get(ServiceProvider::WALLET_ADDRESS_VALIDATOR)
        );
        $this->assertInstanceOf(WpSettingsApi::class, $container->get(ServiceProvider::WP_SETTINGS_API));

        $license = $container->get(ServiceProvider::LICENSE_DATA);
        $this->assertIsArray($license);
        $this->assertSame(ServiceProvider::LICENSE_API_URL, $license['api_url']);
        $this->assertSame(14, $license['item_id']);
        $this->assertSame(VERSION, $license['version']);
    }

    /**
     * Test the plugin's container has the services registered on load.
     */
    public function testPluginContainer(): void
    {
        $container = $this->plugin->getContainer();
        // PluginFactory builds a PHP-DI container when PHP-DI is installed.
        $this->assertInstanceOf(Container::class, $container);
        $this->assertTrue($container->has(ServiceProvider::LICENSE_DATA));
        $this->assertTrue($container->has(ServiceProvider::WALLET_ADDRESS_VALIDATOR));
    }

    /**
     * Test getLicenseApiUrl() defaults to the store, and can be filtered.
     */
    public function testGetLicenseApiUrl(): void
    {
        $this->assertSame(ServiceProvider::LICENSE_API_URL, ServiceProvider::getLicenseApiUrl());

        add_filter('wp_x402_license_api_url', static fn(): string => 'https://store.example.test/');
        $this->assertSame('https://store.example.test/', ServiceProvider::getLicenseApiUrl());
        remove_all_filters('wp_x402_license_api_url');

        // Anything that isn't a non-empty string falls back to the store.
        add_filter('wp_x402_license_api_url', '__return_empty_string');
        $this->assertSame(ServiceProvider::LICENSE_API_URL, ServiceProvider::getLicenseApiUrl());
        remove_all_filters('wp_x402_license_api_url');
    }
}
