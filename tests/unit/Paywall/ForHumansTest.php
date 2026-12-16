<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Paywall;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Request;
use WP_Post;
use WP_Query;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Models\PaymentRequired;
use WpX402\WpX402\Models\PaymentRequired\Accepts;
use WpX402\WpX402\Models\PaymentRequired\UrlResource;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Paywall\AbstractPaywall;
use WpX402\WpX402\Paywall\Access;
use WpX402\WpX402\Paywall\Entitlement;
use WpX402\WpX402\Paywall\ForHumans;
use WpX402\WpX402\Paywall\Paywall;
use WpX402\WpX402\Paywall\PaywallInterface;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\General;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Tests\TestCase;
use function add_filter;
use function base64_decode;
use function carbon_set_post_meta;
use function get_permalink;
use function get_post;
use function json_decode;
use function preg_match;
use function remove_all_filters;
use function sprintf;
use function time;
use function wp_delete_post;
use function wp_dequeue_script;
use function wp_deregister_script;
use function wp_insert_post;
use function wp_script_is;
use const HOUR_IN_SECONDS;
use const JSON_THROW_ON_ERROR;

/**
 * Class ForHumansTest
 * @package WpX402\WpX402\Tests\Paywall
 */
#[CoversClass(ForHumans::class)]
#[UsesClass(AbstractPaywall::class)]
#[UsesClass(Answer::class)]
#[UsesClass(License::class)]
#[UsesClass(Access::class)]
#[UsesClass(Api::class)]
#[UsesClass(Entitlement::class)]
#[UsesClass(Mainnet::class)]
#[UsesClass(PaymentRequired::class)]
#[UsesClass(Accepts::class)]
#[UsesClass(UrlResource::class)]
#[UsesClass(Paywall::class)]
#[UsesClass(ServiceProvider::class)]
#[UsesClass(Setting::class)]
#[UsesClass(Testnet::class)]
class ForHumansTest extends TestCase
{

    private const string EVM_WALLET = '0x209693Bc6afc0C5328bA36FaF03C514EF312287C';
    private const string EXCERPT = 'The free teaser.';
    private const string FREE = '<p>The free part.</p>';
    private const string PAID = '<p>The paid part.</p>';
    private const int TEASER_LENGTH = 3;
    private const string UNCHECKED = '';

    private ForHumans $paywall;
    private WP_Post $post;
    private ?WP_Query $wp_query;
    private ?WP_Query $wp_the_query;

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
        $this->paywall = new ForHumans($this->getContainer());
        $this->post = get_post(wp_insert_post([
            'post_title' => __CLASS__,
            'post_content' => self::FREE . self::PAID,
            'post_status' => 'publish',
        ]));
        $this->wp_query = $GLOBALS['wp_query'] ?? null;
        $this->wp_the_query = $GLOBALS['wp_the_query'] ?? null;
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        $GLOBALS['wp_query'] = $this->wp_query;
        $GLOBALS['wp_the_query'] = $this->wp_the_query;
        unset($GLOBALS['post']);
        $this->setStaticRequest(AbstractPaywall::class, null);
        wp_delete_post($this->post->ID, true);
        $this->setLicenseStatus(null);
        parent::tearDown();
    }

    /**
     * Test theContent() replaces the content with the first words and the paywall.
     */
    public function testTheContentShowsTeaserAndPaywall(): void
    {
        add_filter('excerpt_length', static fn(): int => self::TEASER_LENGTH);
        $this->goToPost();
        $content = $this->theContent(self::FREE . self::PAID);
        remove_all_filters('excerpt_length');

        $this->assertStringContainsString('The free part.' . ForHumans::MORE, $content);
        $this->assertStringNotContainsString('The paid part.', $content);
        $this->assertStringContainsString('class="wp-x402-paywall"', $content);
    }

    /**
     * Test theContent() gives a post no longer than the teaser no teaser, only the paywall.
     */
    public function testTheContentHidesShortPost(): void
    {
        $this->goToPost();
        $content = $this->theContent(self::FREE . self::PAID);

        $this->assertStringNotContainsString('The free part.', $content);
        $this->assertStringContainsString('class="wp-x402-paywall"', $content);
    }

    /**
     * Test theContent() shows the content before the "more" tag.
     */
    public function testTheContentStopsAtMoreTag(): void
    {
        $this->goToPost();
        $more = sprintf('<p><span id="more-%d"></span></p>', $this->post->ID);
        $content = $this->theContent(self::FREE . $more . self::PAID);

        $this->assertStringStartsWith(self::FREE, $content);
        $this->assertStringNotContainsString('The paid part.', $content);
    }

    /**
     * Test theContent() shows the manual excerpt.
     */
    public function testTheContentShowsExcerpt(): void
    {
        $this->post->post_excerpt = self::EXCERPT;
        $this->goToPost();
        $content = $this->theContent(self::FREE . self::PAID);

        $this->assertStringContainsString(self::EXCERPT, $content);
        $this->assertStringNotContainsString('The paid part.', $content);
    }

    /**
     * Test enqueueScripts() loads the payment script on a paywalled post's page.
     */
    public function testEnqueueScripts(): void
    {
        $this->paywall->setPlugin($this->plugin);
        $this->goToPost();
        $this->invoke($this->paywall, 'enqueueScripts');

        $this->assertTrue(wp_script_is(ForHumans::SCRIPT_HANDLE));
        wp_dequeue_script(ForHumans::SCRIPT_HANDLE);
        wp_deregister_script(ForHumans::SCRIPT_HANDLE);
    }

    /**
     * Test enqueueScripts() skips posts that aren't paywalled.
     */
    public function testEnqueueScriptsWhenDisabled(): void
    {
        carbon_set_post_meta($this->post->ID, PaywallInterface::PAYWALL_ENABLED, self::UNCHECKED);
        $this->paywall->setPlugin($this->plugin);
        $this->goToPost();
        $this->invoke($this->paywall, 'enqueueScripts');

        $this->assertFalse(wp_script_is(ForHumans::SCRIPT_HANDLE));
    }

    /**
     * Test the paywall carries the post's PaymentRequired object, and a hidden pay button for the script.
     */
    public function testPaywallCarriesPaymentRequired(): void
    {
        $this->goToPost();
        $content = $this->theContent(self::FREE . self::PAID);

        $this->assertSame(1, preg_match('/data-payment-required="([^"]+)"/', $content, $matches));
        $payment_required = json_decode(base64_decode($matches[1]), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(
            (string)get_permalink($this->post),
            $payment_required[PaymentRequired::RESOURCE][UrlResource::URL]
        );
        $this->assertStringContainsString('class="wp-x402-paywall__pay" hidden', $content);
    }

    /**
     * Test theContent() keeps the content when the post's paywall is off.
     */
    public function testTheContentKeepsContentWhenDisabled(): void
    {
        carbon_set_post_meta($this->post->ID, PaywallInterface::PAYWALL_ENABLED, self::UNCHECKED);
        $this->goToPost();

        $this->assertSame(self::FREE . self::PAID, $this->theContent(self::FREE . self::PAID));
    }

    /**
     * Test theContent() keeps the content for a reader who paid for the post.
     */
    public function testTheContentKeepsContentWithAccess(): void
    {
        $cookie = Access::getValue($this->post->ID, time() + HOUR_IN_SECONDS);
        $this->setStaticRequest(
            AbstractPaywall::class,
            new Request(cookies: [Access::getCookieName($this->post->ID) => $cookie])
        );
        $this->goToPost();

        $this->assertSame(self::FREE . self::PAID, $this->theContent(self::FREE . self::PAID));
    }

    /**
     * Test theContent() keeps the content on the post's page outside the main query's loop (widgets).
     */
    public function testTheContentKeepsContentOutsideTheLoop(): void
    {
        $this->goToPost();
        $GLOBALS['wp_query']->in_the_loop = false;

        $this->assertSame(self::FREE . self::PAID, $this->theContent(self::FREE . self::PAID));
    }

    /**
     * Test theContent() shows a teaser and a link to the post in an archive, without the paywall.
     */
    public function testTheContentInArchive(): void
    {
        add_filter('excerpt_length', static fn(): int => self::TEASER_LENGTH);
        $this->goToArchive();
        $content = $this->theContent(self::FREE . self::PAID);
        remove_all_filters('excerpt_length');

        $this->assertStringContainsString('The free part.' . ForHumans::MORE, $content);
        $this->assertStringNotContainsString('The paid part.', $content);
        $this->assertStringNotContainsString('class="wp-x402-paywall"', $content);
        $this->assertStringContainsString(sprintf('href="%s"', get_permalink($this->post)), $content);
    }

    /**
     * Test theContent() keeps an archive's content when WordPress stopped it at the "more" tag.
     */
    public function testTheContentInArchiveKeepsMoreTag(): void
    {
        $this->post->post_content = self::FREE . '<!--more-->' . self::PAID;
        $this->goToArchive();

        $this->assertSame(self::FREE, $this->theContent(self::FREE));
    }

    /**
     * Test theContent() keeps an archive's content when the paywall is off for the post.
     */
    public function testTheContentInArchiveWhenDisabled(): void
    {
        carbon_set_post_meta($this->post->ID, PaywallInterface::PAYWALL_ENABLED, self::UNCHECKED);
        $this->goToArchive();

        $this->assertSame(self::FREE . self::PAID, $this->theContent(self::FREE . self::PAID));
    }

    /**
     * Test getTheExcerpt() empties an excerpt that is the whole paywalled post, and keeps the others.
     */
    public function testGetTheExcerpt(): void
    {
        $whole = 'The free part. The paid part.';
        $trimmed = 'The free part' . ForHumans::EXCERPT_MORE;

        $this->assertSame('', $this->invoke($this->paywall, 'getTheExcerpt', $whole, $this->post));
        $this->assertSame($trimmed, $this->invoke($this->paywall, 'getTheExcerpt', $trimmed, $this->post));
        $this->assertSame($whole, $this->invoke($this->paywall, 'getTheExcerpt', $whole, null));

        $this->post->post_excerpt = self::EXCERPT;
        $this->assertSame(self::EXCERPT, $this->invoke($this->paywall, 'getTheExcerpt', self::EXCERPT, $this->post));
        $this->post->post_excerpt = '';

        $this->post->post_content = self::FREE . '<!--more-->' . self::PAID;
        $free = 'The free part.';
        $this->assertSame($free, $this->invoke($this->paywall, 'getTheExcerpt', $free, $this->post));

        carbon_set_post_meta($this->post->ID, PaywallInterface::PAYWALL_ENABLED, self::UNCHECKED);
        $this->post->post_content = self::FREE . self::PAID;
        $this->assertSame($whole, $this->invoke($this->paywall, 'getTheExcerpt', $whole, $this->post));
    }

    /**
     * Set up the main query for the post, inside the loop.
     */
    private function goToPost(): void
    {
        $query = new WP_Query(['p' => $this->post->ID]);
        $GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = $query;
        $query->the_post();
        $GLOBALS['post'] = $this->post;
    }

    /**
     * Set up the main query as the blog's archive, inside the loop on the post.
     */
    private function goToArchive(): void
    {
        $query = new WP_Query(['post__in' => [$this->post->ID]]);
        $GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = $query;
        $query->the_post();
        $GLOBALS['post'] = $this->post;
    }

    /**
     * Run theContent().
     * @param string $content
     * @return string
     */
    private function theContent(string $content): string
    {
        return $this->invoke($this->paywall, 'theContent', $content);
    }
}
