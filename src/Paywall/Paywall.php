<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use WpX402\WpX402\Paywall\Meta\Category;
use WpX402\WpX402\Paywall\Meta\Post;
use function filter_var;
use function get_post_meta;
use function get_post_type;
use function get_term_meta;
use function get_the_category;
use const FILTER_VALIDATE_BOOL;

/**
 * Class Paywall
 * @package WpX402\WpX402\Paywall
 */
class Paywall
{

    /**
     * Check all given post categories for paywall exclusion metadata.
     * @param \WP_Term[] $categories
     * @return bool
     */
    public static function areCategoriesExcludedFromPaywall(array $categories): bool
    {
        foreach ($categories as $category) {
            if (self::isCategoryExcludedFromPaywall($category->term_id)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check category for paywall exclusion metadata.
     * @param int $term_id
     * @return bool
     */
    public static function isCategoryExcludedFromPaywall(int $term_id): bool
    {
        return (bool)filter_var(get_term_meta($term_id, Category::META_KEY, true), FILTER_VALIDATE_BOOL);
    }

    /**
     * Should the given post be paywalled? It must be a post (only posts have the paywall settings), its
     * "Enable Paywall" box must be checked (it is by default), and none of its categories may have
     * "Remove Paywall from Category" checked.
     * @param int|false $post_id
     * @return bool
     */
    public static function isPaywalled(int|false $post_id): bool
    {
        if ($post_id === false || get_post_type($post_id) !== PaywallInterface::POST_TYPE) {
            return false;
        }

        return self::isPaywallEnabled($post_id) &&
            !self::areCategoriesExcludedFromPaywall(get_the_category($post_id));
    }

    /**
     * Check if paywall is enabled for given post.
     * @param int|false $post_id
     * @return bool
     */
    public static function isPaywallEnabled(int|false $post_id): bool
    {
        if ($post_id === false) {
            return false;
        }

        return self::isPaywallEnabledForObject($post_id);
    }

    /**
     * Check if paywall is enabled for given object id.
     * @param int $post_id
     * @return bool
     */
    private static function isPaywallEnabledForObject(int $post_id): bool
    {
        // Registered with "yes" as its default ({@see Post::registerFields()}), so an unsaved post is paywalled.
        $paywall_enabled = get_post_meta($post_id, Post::META_KEY, true);
        return (bool)filter_var($paywall_enabled, FILTER_VALIDATE_BOOL);
    }
}
