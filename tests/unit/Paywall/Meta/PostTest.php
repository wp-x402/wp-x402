<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Paywall\Meta;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\WpUtilities\PostMeta\Fields\Select;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\MetaBoxContext;
use TheFrosty\WpUtilities\PostMeta\MetaBoxPriority;
use TheFrosty\WpUtilities\WpAdmin\Models\OptionValueLabel;
use TheFrosty\WpUtilities\WpAdmin\RestrictPostsInterface;
use WpX402\WpX402\Paywall\Meta\Post;
use WpX402\WpX402\Paywall\PaywallInterface;
use WpX402\WpX402\Paywall\PaywallMode;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Tests\TestCase;
use function apply_filters;
use function array_map;
use function do_action;
use function get_post;
use function get_post_meta;
use function registered_meta_key_exists;
use function wp_delete_post;
use function wp_insert_post;

/**
 * Class PostTest
 * @package WpX402\WpX402\Tests\Paywall\Meta
 */
#[CoversClass(Post::class)]
#[CoversClass(PaywallMode::class)]
#[UsesClass(ServiceProvider::class)]
class PostTest extends TestCase
{

    private Post $meta;

    private int $post_id = 0;

    public function setUp(): void
    {
        parent::setUp();
        $this->meta = new Post($this->getContainer());
        $this->invoke($this->meta, 'registerFields');
    }

    public function tearDown(): void
    {
        if ($this->post_id) {
            wp_delete_post($this->post_id, true);
        }
        parent::tearDown();
    }

    /**
     * Test the Paywall setting is registered on posts, as a select following the categories by default.
     */
    public function testRegistersTheMetaCheckedByDefault(): void
    {
        $this->assertTrue(registered_meta_key_exists('post', Post::META_KEY, PaywallInterface::POST_TYPE));
        $this->assertSame('_x402', Post::META_KEY);

        $this->post_id = (int)wp_insert_post(['post_title' => __FUNCTION__, 'post_status' => 'publish']);
        $this->assertSame(PaywallMode::Follow->value, get_post_meta($this->post_id, Post::META_KEY, true));

        $field = FieldsRegistrar::get(Post::META_KEY, PaywallInterface::POST_TYPE);
        $this->assertInstanceOf(Select::class, $field);
        $this->assertSame(
            ['follow' => 'Follow its categories', 'always' => 'Always paywall', 'never' => 'Never paywall'],
            $field->getOptions()
        );
    }

    /**
     * Test the box goes low in the post editor's sidebar.
     */
    public function testAddsTheBoxToThePostSidebar(): void
    {
        global $wp_meta_boxes;
        require_once ABSPATH . 'wp-admin/includes/template.php';
        $this->post_id = (int)wp_insert_post(['post_title' => __FUNCTION__, 'post_status' => 'publish']);

        do_action('add_meta_boxes_' . PaywallInterface::POST_TYPE, get_post($this->post_id));

        $boxes = $wp_meta_boxes[PaywallInterface::POST_TYPE][MetaBoxContext::SIDE->value] ?? [];
        $this->assertIsArray($boxes[MetaBoxPriority::LOW->value][Post::BOX_ID] ?? null);
    }

    /**
     * Test the posts list filter offers the paywall meta key and its values.
     */
    public function testFiltersTheMetaKeyForPosts(): void
    {
        $this->meta->addHooks();

        $keys = apply_filters(RestrictPostsInterface::TAG_FILTER_META_KEYS, [], PaywallInterface::POST_TYPE);
        $values = apply_filters(RestrictPostsInterface::TAG_FILTER_META_VALUES, [], PaywallInterface::POST_TYPE);

        $this->assertArrayHasKey(Post::META_KEY, $keys);
        $this->assertSame(
            ['always', 'follow', 'never', Post::COMPARE_NOT_SET],
            array_map(static fn(OptionValueLabel $option): string => $option->getValue(), $values[Post::META_KEY])
        );
        $this->assertSame([], apply_filters(RestrictPostsInterface::TAG_FILTER_META_KEYS, [], 'page'));
    }
}
