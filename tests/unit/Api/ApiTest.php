<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Api;

use Multicoin\AddressValidator\CurrencyFactory;
use Multicoin\AddressValidator\WalletAddressValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\License\License;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Tests\TestCase;
use function add_filter;
use function home_url;
use function json_decode;
use function remove_all_filters;
use const JSON_THROW_ON_ERROR;
use const WpX402\WpX402\VERSION;

/**
 * Class ApiTest
 * @package WpX402\WpX402\Tests\Api
 */
#[CoversClass(Api::class)]
#[UsesClass(License::class)]
#[UsesClass(Setting::class)]
class ApiTest extends TestCase
{

    /**
     * Wallet address, is valid.
     * @return array<string, array{string, bool}>
     */
    public static function walletProvider(): array
    {
        return [
            'evm' => ['0x209693Bc6afc0C5328bA36FaF03C514EF312287C', true],
            'solana' => ['EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v', true],
            'empty' => ['', false],
            'garbage' => ['not-a-wallet', false],
        ];
    }

    /**
     * Test isValidWallet().
     */
    #[DataProvider('walletProvider')]
    public function testIsValidWallet(string $wallet, bool $expected): void
    {
        $validator = new WalletAddressValidator(CurrencyFactory::createRegistry());
        $this->assertSame($expected, Api::isValidWallet($validator, $wallet));
    }

    /**
     * Test getApiUrl().
     */
    public function testGetApiUrl(): void
    {
        $this->assertSame('https://api.wp-x402.com/verify', Api::getApiUrl(Api::ACTION_VERIFY));
        $this->assertSame('https://api.wp-x402.com/', Api::getApiUrl(null));

        add_filter('wp_x402_api_url', static fn(): string => 'https://api.example.test');
        $this->assertSame('https://api.example.test/collect', Api::getApiUrl(Api::ACTION_COLLECT));
        remove_all_filters('wp_x402_api_url');
    }

    /**
     * Test wpRemote() sends a JSON POST with our user agent, and the site's license, network and URL.
     */
    public function testWpRemote(): void
    {
        $this->fakeHttp(['success' => true]);
        $response = Api::wpRemote(Api::getApiUrl(Api::ACTION_VERIFY), ['foo' => 'bar']);

        $this->assertIsArray($response);
        $this->assertCount(1, $this->requests);
        $request = $this->requests[0];
        $this->assertSame('https://api.wp-x402.com/verify', $request['url']);
        $this->assertSame('POST', $request['args']['method']);
        $this->assertSame(
            [
                'foo' => 'bar',
                Api::LICENSE => License::getKey(),
                Api::NETWORK => Api::NETWORK_TESTNET,
                Api::SITE_URL => home_url(),
            ],
            json_decode($request['args']['body'], true, flags: JSON_THROW_ON_ERROR)
        );
        $this->assertSame('application/json', $request['args']['headers']['Content-Type']);
        $this->assertStringStartsWith(Api::USER_AGENT . '/' . VERSION . '; ', $request['args']['user-agent']);
    }
}
