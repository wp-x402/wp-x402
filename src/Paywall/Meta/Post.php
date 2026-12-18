<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall\Meta;

use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\PostMetaManager;
use TheFrosty\WpUtilities\WpAdmin\Models\OptionValueLabel;
use TheFrosty\WpUtilities\WpAdmin\RestrictPostsInterface;
use WpX402\WpX402\Paywall\PaywallInterface;
use function array_filter;
use function current_user_can;
use function esc_html__;

/**
 * Class Post
 * @package WpX402\WpX402\Paywall\Meta
 */
class Post extends AbstractContainerProvider
{

    /**
     * The meta box goes low in the post editor's sidebar.
     */
    public const string BOX_CONTEXT = 'side';

    /**
     * The meta box's ID, also its nonce's name and action.
     */
    public const string BOX_ID = 'x402';

    public const string BOX_PRIORITY = 'low';

    /**
     * The "Enable Paywall" meta key: the underscore keeps it out of the Custom Fields box.
     */
    public const string META_KEY = '_' . PaywallInterface::PAYWALL_ENABLED;

    protected const string DEFAULT_VALUE = Checkbox::DEFAULT_OPTION_VALUE;

    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'registerFields']);
        $this->addFilter(RestrictPostsInterface::TAG_FILTER_ADVANCED_SEARCH, '__return_false');
        $this->addFilter(RestrictPostsInterface::TAG_FILTER_META_KEYS, [$this, 'filterKeys'], 10, 2);
        $this->addFilter(RestrictPostsInterface::TAG_FILTER_META_VALUES, [$this, 'filterValues'], 10, 2);
        $this->addFilter(RestrictPostsInterface::TAG_FILTER_SCRIPT_DEPENDENCIES, [$this, 'filterDependencies']);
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
                new OptionValueLabel(self::DEFAULT_VALUE, 'Enabled'),
                new OptionValueLabel('COMPARE:=:', 'Disabled'),
                new OptionValueLabel('COMPARE:NOT EXISTS:NULL', 'Not Set'),
            ];
        }

        return $options;
    }

    /**
     * Remove 'select2' as a dependency.
     * @param array $dependencies
     * @return array
     */
    protected function filterDependencies(array $dependencies): array
    {
        return array_filter($dependencies, static fn(string $value): bool => $value !== 'select2');
    }

    /**
     * Register the "Enable Paywall" meta (checked by default) and its box in the post editor's sidebar.
     */
    protected function registerFields(): void
    {
        FieldsRegistrar::add([
            'auth_callback' => static fn(bool $allowed, string $meta_key, int $post_id): bool =>
                current_user_can('edit_post', $post_id),
            'default' => self::DEFAULT_VALUE,
            'field' => Checkbox::class,
            'id' => self::META_KEY,
            'label' => esc_html__('Enable Paywall', 'wp-x402'),
            'show_in_rest' => true,
            'single' => true,
        ], PaywallInterface::POST_TYPE);

        $manager = new PostMetaManager(
            self::BOX_ID,
            esc_html__('x402 Paywall Settings', 'wp-x402'),
            [],
            PaywallInterface::POST_TYPE,
            self::BOX_CONTEXT,
            self::BOX_PRIORITY
        );
        $manager->addField(self::META_KEY, PaywallInterface::POST_TYPE);
        $manager->setRequest();
        $manager->addHooks();
    }
}
