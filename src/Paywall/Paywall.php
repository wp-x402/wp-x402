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
use function is_string;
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
     * Should the given post be paywalled? It must be a post (only posts have the paywall settings). Then its Paywall
     * setting decides: "Always" and "Never" win over its categories, and "Follow its categories" (the default)
     * paywalls it unless one of them has "Remove Paywall from Category" checked.
     * @param int|false $post_id
     * @return bool
     */
    public static function isPaywalled(int|false $post_id): bool
    {
        if ($post_id === false || get_post_type($post_id) !== PaywallInterface::POST_TYPE) {
            return false;
        }

        return match (self::getMode($post_id)) {
            PaywallMode::Always => true,
            PaywallMode::Never => false,
            PaywallMode::Follow => !self::areCategoriesExcludedFromPaywall(get_the_category($post_id)),
        };
    }

    /**
     * The post's Paywall setting. Registered with "follow" as its default ({@see Post::registerFields()}), so an
     * unsaved post follows its categories, as does anything that isn't a setting.
     * @param int $post_id
     * @return PaywallMode
     */
    public static function getMode(int $post_id): PaywallMode
    {
        $mode = get_post_meta($post_id, Post::META_KEY, true);

        return PaywallMode::tryFrom(is_string($mode) ? $mode : '') ?? PaywallMode::Follow;
    }
}
