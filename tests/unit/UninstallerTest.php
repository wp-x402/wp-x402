<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\Admin\PrivacyPolicy;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\Client;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\Payments\Schema;
use WpX402\WpX402\Paywall\Meta\Post;
use WpX402\WpX402\Paywall\PaywallMode;
use WpX402\WpX402\Settings\General;
use WpX402\WpX402\Settings\Misc;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Uninstaller;
use function get_option;
use function get_post_meta;
use function json_decode;
use function update_post_meta;
use function wp_delete_post;
use function wp_insert_post;

/**
 * Tests for what's deleted with the plugin, and the suggested privacy policy.
 * @package WpX402\WpX402\Tests
 */
#[CoversClass(PrivacyPolicy::class)]
#[CoversClass(Uninstaller::class)]
#[UsesClass(Answer::class)]
#[UsesClass(Client::class)]
#[UsesClass(License::class)]
#[UsesClass(Repository::class)]
#[UsesClass(Schema::class)]
#[UsesClass(Setting::class)]
class UninstallerTest extends TestCase
{

    /**
     * Tear down: put the tables back for the other tests.
     */
    public function tearDown(): void
    {
        Schema::install();
        License::clear();
        parent::tearDown();
    }

    /**
     * Test nothing is deleted unless the settings ask for it, and then everything is.
     */
    public function testRun(): void
    {
        global $wpdb;

        $this->getPayments();
        $this->setLicenseStatus(Status::Valid);
        $this->setGeneralSettings([General::PRICE => '1']);
        $post = (int)wp_insert_post(['post_title' => __METHOD__, 'post_status' => 'publish']);
        update_post_meta($post, Post::META_KEY, PaywallMode::Never->value);
        $this->fakeHttp([Answer::KEY_STATUS => 'deactivated']);
        $table = Schema::getTable(Schema::TABLE_PAYMENTS);
        $exists = static fn(): bool => $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;

        Uninstaller::run();
        $this->assertTrue($exists());
        $this->assertCount(0, $this->requests);
        $this->assertSame('$1.00', Setting::getPrice());

        $this->setMiscSettings([Misc::DELETE_DATA => 'on']);
        Uninstaller::run();
        $meta = get_post_meta($post, Post::META_KEY, true);
        wp_delete_post($post, true);

        $this->assertFalse($exists());
        $this->assertCount(1, $this->requests, 'The site is taken off its license.');
        $body = json_decode($this->requests[0]['args']['body'], true);
        $this->assertSame(Client::ACTION_DEACTIVATE, $body[Client::FIELD_ACTION]);
        $this->assertSame(PaywallMode::Follow->value, $meta, 'The default again.');
        foreach ([General::SECTION_ID, License::OPTION, Misc::SECTION_ID, Schema::OPTION] as $option) {
            $this->assertFalse(get_option($option), $option);
        }
    }

    /**
     * Test the policy names the cookie only when there is one.
     */
    public function testPrivacyPolicy(): void
    {
        $this->setGeneralSettings([General::ACCESS_HOURS => '24']);
        $content = (new PrivacyPolicy())->getContent();
        $this->assertStringContainsString('wallet address', $content);
        $this->assertStringContainsString('for 24 hours', $content);

        $this->setGeneralSettings([General::ACCESS_HOURS => '0']);
        $this->assertStringNotContainsString('cookie', (new PrivacyPolicy())->getContent());
    }
}
