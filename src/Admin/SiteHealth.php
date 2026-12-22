<?php

declare(strict_types=1);

namespace WpX402\WpX402\Admin;

use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\UsageNotice;
use WpX402\WpX402\Paywall\SetupProblem;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Setting;
use function __;
use function admin_url;
use function esc_html;
use function esc_html__;
use function esc_url;
use function sprintf;
use function substr;
use function wp_is_using_https;
use const WpX402\WpX402\PLUGIN_SLUG;
use const WpX402\WpX402\VERSION;

/**
 * Tools → Site Health: a test that says whether the paywall is charging, and why not, and a section for the Info tab
 * to paste into a support request. Neither shows the license key or the whole wallet address.
 * @package WpX402\WpX402\Admin
 */
class SiteHealth extends AbstractContainerProvider
{

    public const string ID = 'wp-x402';
    public const string TEST = 'wp_x402_paywall';
    private const string STATUS_CRITICAL = 'critical';
    private const string STATUS_GOOD = 'good';
    private const string STATUS_RECOMMENDED = 'recommended';
    private const int WALLET_ENDS = 4;

    /**
     * Shorten a wallet address to its ends, such as "0x20…287C".
     * @param string $wallet
     * @return string
     */
    public static function shorten(string $wallet): string
    {
        return $wallet === '' ?
            __('Not set', 'wp-x402') :
            sprintf('%1$s…%2$s', substr($wallet, 0, self::WALLET_ENDS), substr($wallet, -self::WALLET_ENDS));
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addFilter('debug_information', [$this, 'addInformation']);
        $this->addFilter('site_status_tests', [$this, 'addTest']);
    }

    /**
     * The test: is the paywall charging?
     * @return array<string, mixed> A Site Health result.
     */
    public function test(): array
    {
        $problem = $this->getProblem();
        $mainnet = Setting::isMainnet();

        return match (true) {
            $problem === SetupProblem::Wallet => self::result(
                self::STATUS_CRITICAL,
                __('The x402 paywall is off: there\'s no valid wallet address', 'wp-x402'),
                __('Paywalled posts are free to read until the settings have a wallet to pay.', 'wp-x402')
            ),
            $problem === SetupProblem::License => self::result(
                self::STATUS_CRITICAL,
                __('The x402 paywall is off: Mainnet needs an active license', 'wp-x402'),
                __('Paywalled posts are free to read. Add a license, or switch to Testnet to try it out.', 'wp-x402')
            ),
            $mainnet && License::getPaidRequests()?->isBlocked() === true => self::result(
                self::STATUS_CRITICAL,
                __('x402 payments are paused: the license is out of paid requests this month', 'wp-x402'),
                UsageNotice::describe(License::getPaidRequests())
            ),
            $mainnet && !wp_is_using_https() => self::result(
                self::STATUS_RECOMMENDED,
                __('The x402 paywall takes payments without HTTPS', 'wp-x402'),
                __('Browser wallets need HTTPS, so people can\'t pay on this site until it uses it.', 'wp-x402')
            ),
            !$mainnet => self::result(
                self::STATUS_GOOD,
                __('The x402 paywall is on Testnet', 'wp-x402'),
                __('Payments use test USDC, so they earn nothing. Switch to Mainnet when you\'re ready.', 'wp-x402')
            ),
            default => self::result(
                self::STATUS_GOOD,
                __('The x402 paywall is taking payments', 'wp-x402'),
                __('The wallet address and the license are valid.', 'wp-x402')
            ),
        };
    }

    /**
     * Add the section to the Info tab.
     * @param array<string, array<string, mixed>> $information
     * @return array<string, array<string, mixed>>
     */
    protected function addInformation(array $information): array
    {
        $field = static fn(string $label, string $value): array => ['label' => $label, 'value' => $value];
        $information[self::ID] = [
            'label' => __('x402 paywall', 'wp-x402'),
            'fields' => [
                'version' => $field(__('Version', 'wp-x402'), VERSION),
                'network' => $field(__('Network', 'wp-x402'), Setting::getNetworkName()),
                'account' => $field(__('Account', 'wp-x402'), Setting::getAccount()),
                'wallet' => $field(__('Wallet', 'wp-x402'), self::shorten(Setting::getWallet())),
                'price' => $field(__('Price', 'wp-x402'), Setting::getPrice()),
                'access_hours' => $field(__('Access duration (hours)', 'wp-x402'), (string)Setting::getAccessHours()),
                'license' => $field(
                    __('License', 'wp-x402'),
                    License::getStatus()?->value ?? __('No license', 'wp-x402')
                ),
                'problem' => $field(
                    __('What keeps the paywall off', 'wp-x402'),
                    $this->getProblem()?->value ?? __('Nothing', 'wp-x402')
                ),
                'telemetry' => $field(
                    __('Telemetry', 'wp-x402'),
                    Setting::allowTelemetry() ? __('On', 'wp-x402') : __('Off', 'wp-x402')
                ),
            ],
        ];

        return $information;
    }

    /**
     * Add the test to the Status tab.
     * @param array<string, array<string, mixed>> $tests
     * @return array<string, array<string, mixed>>
     */
    protected function addTest(array $tests): array
    {
        $tests['direct'][self::TEST] = ['label' => __('x402 paywall', 'wp-x402'), 'test' => [$this, 'test']];

        return $tests;
    }

    /**
     * A Site Health result.
     * @param string $status
     * @param string $label
     * @param string $description
     * @return array<string, mixed>
     */
    private static function result(string $status, string $label, string $description): array
    {
        return [
            'label' => $label,
            'status' => $status,
            'badge' => ['label' => __('x402', 'wp-x402'), 'color' => 'blue'],
            'description' => sprintf('<p>%s</p>', esc_html($description)),
            'actions' => sprintf(
                '<p><a href="%1$s">%2$s</a></p>',
                esc_url(admin_url('options-general.php?page=' . PLUGIN_SLUG)),
                esc_html__('Open the x402 settings', 'wp-x402')
            ),
            'test' => self::TEST,
        ];
    }

    /**
     * What keeps the paywall off, if anything.
     * @return SetupProblem|null
     */
    private function getProblem(): ?SetupProblem
    {
        return SetupProblem::find($this->getContainer()?->get(ServiceProvider::WALLET_ADDRESS_VALIDATOR));
    }
}
