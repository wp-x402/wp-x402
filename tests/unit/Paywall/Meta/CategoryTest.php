<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Paywall\Meta;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\TermMetaManager;
use WpX402\WpX402\Paywall\Meta\Category;
use WpX402\WpX402\Paywall\Paywall;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Tests\TestCase;
use function get_term_meta;
use function registered_meta_key_exists;
use function update_term_meta;
use function wp_create_nonce;
use function wp_delete_term;
use function wp_insert_term;
use function wp_set_current_user;
use function wp_update_term;

/**
 * Class CategoryTest
 * @package WpX402\WpX402\Tests\Paywall\Meta
 */
#[CoversClass(Category::class)]
#[UsesClass(Paywall::class)]
#[UsesClass(ServiceProvider::class)]
class CategoryTest extends TestCase
{

    private Category $meta;

    private int $term_id = 0;

    public function setUp(): void
    {
        parent::setUp();
        $this->meta = new Category($this->getContainer());
        $this->invoke($this->meta, 'registerFields');
        $this->term_id = (int)wp_insert_term('x402 ' . $this->name(), Category::TAXONOMY)['term_id'];
    }

    public function tearDown(): void
    {
        wp_delete_term($this->term_id, Category::TAXONOMY);
        // An empty request, not null: every TermMetaManager reads it when a category is created or edited.
        $this->setStaticRequest(TermMetaManager::class, new Request());
        wp_set_current_user(0);
        parent::tearDown();
    }

    /**
     * Test the "Remove Paywall from Category" meta is registered on categories, unchecked by default.
     */
    public function testRegistersTheMetaUncheckedByDefault(): void
    {
        $this->assertTrue(registered_meta_key_exists('term', Category::META_KEY, Category::TAXONOMY));
        $this->assertSame('_x402', Category::META_KEY);
        $this->assertSame(Checkbox::UNCHECKED, get_term_meta($this->term_id, Category::META_KEY, true));
    }

    /**
     * Test the Edit Category form saves the box checked, then unchecked.
     */
    public function testTheEditFormSavesTheBox(): void
    {
        wp_set_current_user(1);
        $this->submit([Category::META_KEY => Checkbox::DEFAULT_OPTION_VALUE]);
        $this->assertSame(Checkbox::DEFAULT_OPTION_VALUE, get_term_meta($this->term_id, Category::META_KEY, true));

        $this->submit([]);
        $this->assertSame(Checkbox::UNCHECKED, get_term_meta($this->term_id, Category::META_KEY, true));
    }

    /**
     * Test the categories list shows which categories are excluded.
     */
    public function testColumnStatusShowsTheExclusion(): void
    {
        $html = $this->invoke($this->meta, 'addColumnStatus', '', Category::COLUMN_HEADER, $this->term_id);
        $this->assertStringContainsString('x402-green', $html);

        update_term_meta($this->term_id, Category::META_KEY, Checkbox::DEFAULT_OPTION_VALUE);
        $html = $this->invoke($this->meta, 'addColumnStatus', '', Category::COLUMN_HEADER, $this->term_id);
        $this->assertStringContainsString('x402-red', $html);
        $this->assertSame('other', $this->invoke($this->meta, 'addColumnStatus', 'other', 'name', $this->term_id));
    }

    /**
     * Submit the Edit Category form with the given fields, as wp-admin does.
     * @param array $fields
     */
    private function submit(array $fields): void
    {
        $this->setStaticRequest(
            TermMetaManager::class,
            new Request(request: [Category::BOX_ID => wp_create_nonce(Category::BOX_ID), ...$fields])
        );
        wp_update_term($this->term_id, Category::TAXONOMY);
    }
}
