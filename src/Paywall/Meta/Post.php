<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall\Meta;

use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\PostMeta\Fields\Select;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\MetaBoxContext;
use TheFrosty\WpUtilities\PostMeta\MetaBoxPriority;
use TheFrosty\WpUtilities\PostMeta\PostMetaManager;
use TheFrosty\WpUtilities\WpAdmin\Models\OptionValueLabel;
use TheFrosty\WpUtilities\WpAdmin\RestrictPostsInterface;
use WpX402\WpX402\Paywall\PaywallInterface;
use WpX402\WpX402\Paywall\PaywallMode;
use function array_map;
use function esc_html__;

/**
 * Class Post
 * @package WpX402\WpX402\Paywall\Meta
 */
class Post extends AbstractContainerProvider
{

    /**
     * The meta box's ID, also its nonce's name and action.
     */
    public const string BOX_ID = 'x402';

    /**
     * The posts list filter's value for posts never saved with a Paywall setting (RestrictManagePosts syntax).
     */
    public const string COMPARE_NOT_SET = 'COMPARE:NOT EXISTS:NULL';

    /**
     * The Paywall setting's meta key (a PaywallMode value): the underscore keeps it out of the Custom Fields box.
     */
    public const string META_KEY = '_' . PaywallInterface::PAYWALL_MODE;

    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'registerFields']);
        $this->addFilter(RestrictPostsInterface::TAG_FILTER_ADVANCED_SEARCH, '__return_false');
        $this->addFilter(RestrictPostsInterface::TAG_FILTER_META_KEYS, [$this, 'filterKeys'], 10, 2);
        $this->addFilter(RestrictPostsInterface::TAG_FILTER_META_VALUES, [$this, 'filterValues'], 10, 2);
    }

    /**
     * Add the custom fields to the array of filterable options.
     * @param array $options
     * @param string $post_type
     * @return array
     */
    protected function filterKeys(array $options, string $post_type): array
    {
        if ($post_type === PaywallInterface::POST_TYPE) {
            $options[self::META_KEY] = [
                new OptionValueLabel(
                    self::META_KEY,
                    esc_html__('Paywall', 'wp-x402')
                ),
            ];
        }

        return $options;
    }

    /**
     * Add programs to the array of filterable options.
     * @param array $options
     * @param string $post_type
     * @return array
     */
    protected function filterValues(array $options, string $post_type): array
    {
        if ($post_type === PaywallInterface::POST_TYPE) {
            $options[self::META_KEY] = [
                ...array_map(
                    static fn(PaywallMode $mode): OptionValueLabel => new OptionValueLabel(
                        $mode->value,
                        $mode->label()
                    ),
                    PaywallMode::cases()
                ),
                new OptionValueLabel(self::COMPARE_NOT_SET, esc_html__('Not set (follows its categories)', 'wp-x402')),
            ];
        }

        return $options;
    }

    /**
     * Register the Paywall setting ("Follow its categories" by default) and its box in the post editor's sidebar.
     */
    protected function registerFields(): void
    {
        // A protected key (it starts with "_"): wp-utilities adds an auth_callback checking edit_post.
        FieldsRegistrar::add([
            'default' => PaywallMode::Follow->value,
            'field' => Select::class,
            'id' => self::META_KEY,
            'label' => esc_html__('Paywall', 'wp-x402'),
            'options' => PaywallMode::options(),
            'show_in_rest' => true,
            'single' => true,
        ], PaywallInterface::POST_TYPE);

        $manager = new PostMetaManager(
            self::BOX_ID,
            esc_html__('x402 Paywall Settings', 'wp-x402'),
            [],
            PaywallInterface::POST_TYPE,
            MetaBoxContext::SIDE,
            MetaBoxPriority::LOW
        );
        $manager->addField(self::META_KEY, PaywallInterface::POST_TYPE);
        $manager->addHooks();
    }
}
