<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\Admin\SiteHealth;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\PaidRequests;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\License\UsageNotice;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Paywall\SetupProblem;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\General;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Tests\TestCase;
use function apply_filters;
use function remove_all_filters;
use function sprintf;
use function update_option;
use function wp_json_encode;

/**
 * Class SiteHealthTest
 * @package WpX402\WpX402\Tests\Admin
 */
#[CoversClass(SiteHealth::class)]
#[CoversClass(SetupProblem::class)]
#[UsesClass(Answer::class)]
#[UsesClass(Api::class)]
#[UsesClass(License::class)]
#[UsesClass(PaidRequests::class)]
#[UsesClass(ServiceProvider::class)]
#[UsesClass(Setting::class)]
#[UsesClass(UsageNotice::class)]
class SiteHealthTest extends TestCase
{

    private const string WALLET = '0x209693Bc6afc0C5328bA36FaF03C514EF312287C';

    private SiteHealth $health;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->health = new SiteHealth($this->getContainer());
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        License::clear();
        update_option('home', 'http://example.org');
        update_option('siteurl', 'http://example.org');
        parent::tearDown();
    }

    /**
     * Test each state of the setup, from the worst.
     */
    public function testStates(): void
    {
        $this->assertResult('critical', 'no valid wallet');

        $this->configure(false);
        $this->assertResult('good', 'on Testnet');

        $this->configure(true);
        $this->assertResult('critical', 'needs an active license');

        $this->setLicenseStatus(Status::Valid);
        $this->assertResult('recommended', 'without HTTPS');

        update_option('home', 'https://example.org');
        update_option('siteurl', 'https://example.org');
        $this->assertResult('good', 'is taking payments');

        License::save(self::LICENSE_KEY, new Answer(Status::Valid, null, 1, 1, new PaidRequests(3601, 3000)));
        License::savePaused('2099-01-01T00:00:00+00:00');
        $this->assertResult('critical', 'payments are paused');
    }

    /**
     * Test the test and the info section are added, without the key or the whole wallet.
     */
    public function testAddHooks(): void
    {
        $this->configure(true);
        $this->setLicenseStatus(Status::Valid);
        remove_all_filters('debug_information');
        remove_all_filters('site_status_tests');
        $this->health->addHooks();

        $tests = apply_filters('site_status_tests', ['direct' => []]);
        $this->assertArrayHasKey(SiteHealth::TEST, $tests['direct']);

        $fields = apply_filters('debug_information', [])[SiteHealth::ID]['fields'];
        $this->assertSame('mainnet', $fields['network']['value']);
        $this->assertSame('0x20…287C', $fields['wallet']['value']);
        $this->assertSame('valid', $fields['license']['value']);
        $json = (string)wp_json_encode($fields);
        $this->assertStringNotContainsString(self::WALLET, $json);
        $this->assertStringNotContainsString(self::LICENSE_KEY, $json);
        $this->assertSame('Not set', SiteHealth::shorten(''));
    }

    /**
     * Assert the test's result.
     * @param string $status
     * @param string $label Part of the label.
     */
    private function assertResult(string $status, string $label): void
    {
        $result = $this->health->test();
        $this->assertStringContainsString($label, $result['label']);
        $this->assertSame($status, $result['status'], $result['label']);
        $this->assertStringContainsString('page=wp-x402', $result['actions']);
    }

    /**
     * Save a wallet and a network.
     * @param bool $mainnet
     */
    private function configure(bool $mainnet): void
    {
        $settings = [General::ACCOUNT => 'base', sprintf(General::WALLET, 'base') => self::WALLET];
        $this->setGeneralSettings($mainnet ? $settings + [General::NETWORK => Mainnet::class] : $settings);
    }
}
