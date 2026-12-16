<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Paywall;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\Paywall\ForHumans;
use WP_Post;
use WP_REST_Response;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Paywall\AbstractPaywall;
use WpX402\WpX402\Paywall\Access;
use WpX402\WpX402\Paywall\ForRestAndFeeds;
use WpX402\WpX402\Paywall\Paywall;
use WpX402\WpX402\Paywall\PaywallInterface;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\General;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Tests\TestCase;
use function carbon_set_post_meta;
use function get_permalink;
use function get_post;
use function sprintf;
use function wp_delete_post;
use function wp_delete_user;
use function wp_insert_post;
use function wp_insert_user;
use function wp_set_current_user;
use const ABSPATH;

/**
 * Class ForRestAndFeedsTest
 * @package WpX402\WpX402\Tests\Paywall
 */
#[CoversClass(ForRestAndFeeds::class)]
#[UsesClass(AbstractPaywall::class)]
#[UsesClass(Answer::class)]
#[UsesClass(License::class)]
#[UsesClass(Access::class)]
#[UsesClass(Api::class)]
#[UsesClass(Paywall::class)]
#[UsesClass(ServiceProvider::class)]
#[UsesClass(Setting::class)]
#[UsesClass(ForHumans::class)]
class ForRestAndFeedsTest extends TestCase
{

    private const string CONTENT = '<p>The paid content.</p>';
    private const string EVM_WALLET = '0x209693Bc6afc0C5328bA36FaF03C514EF312287C';
    private const string EXCERPT = 'The free teaser.';
    private const string UNCHECKED = '';

    private ForRestAndFeeds $paywall;
    private WP_Post $post;
    private int $user_id = 0;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->setGeneralSettings([
            General::ACCOUNT => 'base',
            sprintf(General::WALLET, 'base') => self::EVM_WALLET,
        ]);
        $this->setLicenseStatus(Status::Valid);
        $this->paywall = new ForRestAndFeeds($this->getContainer());
        $this->post = get_post(wp_insert_post([
            'post_title' => __CLASS__,
            'post_content' => self::CONTENT,
            'post_excerpt' => self::EXCERPT,
            'post_status' => 'publish',
        ]));
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        wp_delete_post($this->post->ID, true);
        wp_set_current_user(0);
        if ($this->user_id > 0) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($this->user_id);
            $this->user_id = 0;
        }
        $this->setLicenseStatus(null);
        parent::tearDown();
    }

    /**
     * Test restPreparePost() empties a paywalled post's content.
     */
    public function testRestPreparePostHidesContent(): void
    {
        $data = $this->restPreparePost()->get_data();
        $this->assertSame('', $data['content']['rendered']);
        $this->assertTrue($data['content']['protected']);
    }

    /**
     * Test restPreparePost() keeps the content when the post's paywall is off.
     */
    public function testRestPreparePostKeepsContentWhenDisabled(): void
    {
        carbon_set_post_meta($this->post->ID, PaywallInterface::PAYWALL_ENABLED, self::UNCHECKED);
        $this->assertSame(self::CONTENT, $this->restPreparePost()->get_data()['content']['rendered']);
    }

    /**
     * Test restPreparePost() keeps the content on Mainnet without a valid license, like the paywalls on the
     * post's page.
     */
    public function testRestPreparePostKeepsContentWithoutLicense(): void
    {
        $this->setGeneralSettings([
            General::ACCOUNT => 'base',
            sprintf(General::WALLET, 'base') => self::EVM_WALLET,
            General::NETWORK => Mainnet::class,
        ]);
        $this->setLicenseStatus(Status::SiteInactive);
        $this->assertSame(self::CONTENT, $this->restPreparePost()->get_data()['content']['rendered']);
    }

    /**
     * Test restPreparePost() hides the content on Testnet without a license: Testnet is free to try.
     */
    public function testRestPreparePostHidesContentOnTestnetWithoutLicense(): void
    {
        $this->setLicenseStatus(null);
        $this->assertSame('', $this->restPreparePost()->get_data()['content']['rendered']);
    }

    /**
     * Test restPreparePost() keeps the content for a user who can edit the post.
     */
    public function testRestPreparePostKeepsContentForEditors(): void
    {
        $this->user_id = (int)wp_insert_user([
            'user_login' => __FUNCTION__,
            'user_pass' => __FUNCTION__,
            'role' => 'editor',
        ]);
        wp_set_current_user($this->user_id);
        $this->assertSame(self::CONTENT, $this->restPreparePost()->get_data()['content']['rendered']);
    }

    /**
     * Test theContentFeed() replaces a paywalled post's content with its excerpt and a link.
     */
    public function testTheContentFeedShowsExcerpt(): void
    {
        $GLOBALS['post'] = $this->post;
        $content = $this->invoke($this->paywall, 'theContentFeed', self::CONTENT);
        unset($GLOBALS['post']);

        $this->assertStringNotContainsString(self::CONTENT, $content);
        $this->assertStringContainsString(self::EXCERPT, $content);
        $this->assertStringContainsString((string)get_permalink($this->post), $content);
    }

    /**
     * Test theContentFeed() keeps the content when the post's paywall is off.
     */
    public function testTheContentFeedKeepsContentWhenDisabled(): void
    {
        carbon_set_post_meta($this->post->ID, PaywallInterface::PAYWALL_ENABLED, self::UNCHECKED);
        $GLOBALS['post'] = $this->post;
        $content = $this->invoke($this->paywall, 'theContentFeed', self::CONTENT);
        unset($GLOBALS['post']);

        $this->assertSame(self::CONTENT, $content);
    }

    /**
     * Run restPreparePost() on a response shaped like the posts endpoint's.
     * @return WP_REST_Response
     */
    private function restPreparePost(): WP_REST_Response
    {
        $response = new WP_REST_Response([
            'id' => $this->post->ID,
            'content' => ['rendered' => self::CONTENT, 'protected' => false],
        ]);

        return $this->invoke($this->paywall, 'restPreparePost', $response, $this->post);
    }
}
