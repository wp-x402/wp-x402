<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Paywall;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WpX402\WpX402\Paywall\Meta\Category;
use WpX402\WpX402\Paywall\Meta\Post;
use WpX402\WpX402\Paywall\Paywall;
use WpX402\WpX402\Paywall\PaywallMode;
use WpX402\WpX402\Tests\TestCase;
use function update_post_meta;
use function update_term_meta;
use function wp_delete_post;
use function wp_delete_term;
use function wp_insert_post;
use function wp_insert_term;
use function wp_set_post_categories;

/**
 * Class PaywallTest
 * @package WpX402\WpX402\Tests\Paywall
 */
#[CoversClass(Paywall::class)]
#[CoversClass(PaywallMode::class)]
class PaywallTest extends TestCase
{

    private const string CHECKED = 'yes';
    private const string PAGE = 'page';
    private const string TAXONOMY = 'category';
    private const string UNKNOWN = 'yes';

    private int $post_id = 0;
    private int $term_id = 0;

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        if ($this->post_id > 0) {
            wp_delete_post($this->post_id, true);
        }
        if ($this->term_id > 0) {
            wp_delete_term($this->term_id, self::TAXONOMY);
        }
        $this->post_id = $this->term_id = 0;
        parent::tearDown();
    }

    /**
     * Post Paywall setting (null when never saved), category excluded, is paywalled.
     * @return array<string, array{string|null, bool, bool}>
     */
    public static function isPaywalledProvider(): array
    {
        return [
            'never saved: follows a paywalled category' => [null, false, true],
            'never saved: follows a free category' => [null, true, false],
            'follow, paywalled category' => [PaywallMode::Follow->value, false, true],
            'follow, free category' => [PaywallMode::Follow->value, true, false],
            'always, paywalled category' => [PaywallMode::Always->value, false, true],
            'always, free category: the post wins' => [PaywallMode::Always->value, true, true],
            'never, paywalled category: the post wins' => [PaywallMode::Never->value, false, false],
            'never, free category' => [PaywallMode::Never->value, true, false],
            'not a setting: follows' => [self::UNKNOWN, true, false],
        ];
    }

    /**
     * Test isPaywalled(): "Always" and "Never" win over the categories, "Follow" (the default) uses them.
     */
    #[DataProvider('isPaywalledProvider')]
    public function testIsPaywalled(?string $mode, bool $excluded, bool $expected): void
    {
        $this->post_id = (int)wp_insert_post(['post_title' => __FUNCTION__, 'post_status' => 'publish']);
        if ($mode !== null) {
            update_post_meta($this->post_id, Post::META_KEY, $mode);
        }

        $term = wp_insert_term(__FUNCTION__, self::TAXONOMY);
        $this->term_id = (int)$term['term_id'];
        wp_set_post_categories($this->post_id, [$this->term_id]);
        if ($excluded) {
            update_term_meta($this->term_id, Category::META_KEY, self::CHECKED);
        }

        $this->assertSame($expected, Paywall::isPaywalled($this->post_id));
    }

    /**
     * Test isPaywalled() leaves pages alone: only posts have the paywall settings.
     */
    public function testIsPaywalledSkipsPages(): void
    {
        $this->post_id = (int)wp_insert_post([
            'post_title' => __FUNCTION__,
            'post_status' => 'publish',
            'post_type' => self::PAGE,
        ]);

        $this->assertFalse(Paywall::isPaywalled($this->post_id));
    }

    /**
     * Test isPaywalled() without a post.
     */
    public function testIsPaywalledWithoutPost(): void
    {
        $this->assertFalse(Paywall::isPaywalled(false));
    }

    /**
     * Test getMode() reads the post's setting, and falls back to "Follow".
     */
    public function testGetMode(): void
    {
        $this->post_id = (int)wp_insert_post(['post_title' => __FUNCTION__, 'post_status' => 'publish']);
        $this->assertSame(PaywallMode::Follow, Paywall::getMode($this->post_id));

        update_post_meta($this->post_id, Post::META_KEY, PaywallMode::Always->value);
        $this->assertSame(PaywallMode::Always, Paywall::getMode($this->post_id));

        update_post_meta($this->post_id, Post::META_KEY, self::UNKNOWN);
        $this->assertSame(PaywallMode::Follow, Paywall::getMode($this->post_id));
    }

    /**
     * Test areCategoriesExcludedFromPaywall() without categories.
     */
    public function testAreCategoriesExcludedFromPaywallWithoutCategories(): void
    {
        $this->assertFalse(Paywall::areCategoriesExcludedFromPaywall([]));
    }
}
