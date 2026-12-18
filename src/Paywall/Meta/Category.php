<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall\Meta;

use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\TermMetaManager;
use WpX402\WpX402\Paywall\Paywall;
use WpX402\WpX402\Paywall\PaywallInterface;
use function esc_attr__;
use function esc_html__;
use function wp_doing_ajax;

/**
 * Class Category
 * @package WpX402\WpX402\Paywall\Meta
 */
class Category extends AbstractContainerProvider
{

    /**
     * The fields' ID on the category forms, also their nonce's name and action.
     */
    public const string BOX_ID = 'x402';

    public const string COLUMN_HEADER = 'x402';

    /**
     * The "Remove Paywall from Category" meta key: the underscore keeps it protected. The same key as the post's
     * Paywall setting, which can't clash: term meta and post meta are separate.
     */
    public const string META_KEY = '_' . PaywallInterface::PAYWALL_MODE;

    public const string TAXONOMY = 'category';

    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'registerFields']);
        $this->addFilter('manage_edit-category_columns', [$this, 'addColumnHeader']);
        $this->addFilter('manage_category_custom_column', [$this, 'addColumnStatus'], 10, 3);
        $this->addAction('admin_head-edit-tags.php', [$this, 'addStyles']);
    }

    /**
     * Register the "Remove Paywall from Category" meta (unchecked by default) on the category forms.
     */
    protected function registerFields(): void
    {
        // A protected key (it starts with "_"): wp-utilities adds an auth_callback checking edit_term.
        FieldsRegistrar::add([
            'default' => Checkbox::UNCHECKED,
            'field' => Checkbox::class,
            'id' => self::META_KEY,
            'label' => esc_html__('Remove Paywall from Category', 'wp-x402'),
            'show_in_rest' => true,
            'single' => true,
        ], self::TAXONOMY, TermMetaManager::OBJECT_TYPE);

        $manager = new TermMetaManager(
            self::BOX_ID,
            esc_html__('x402 Paywall Settings', 'wp-x402'),
            [],
            self::TAXONOMY
        );
        $manager->addField(self::META_KEY);
        $manager->addHooks();
    }

    /**
     * Adds x402 column header to category view.
     * @param array $columns
     * @return array
     */
    protected function addColumnHeader(array $columns): array
    {
        $columns[self::COLUMN_HEADER] = 'x402';
        return $columns;
    }

    /**
     * Adds a green or red icon to represent whether category has x402 exclusion.
     * @param mixed $content The content.
     * @param string $column_name The column name.
     * @param int $term_id The cat term ID.
     * @return mixed
     */
    protected function addColumnStatus(mixed $content, string $column_name, int $term_id): mixed
    {
        if ($column_name === self::COLUMN_HEADER) {
            $content = sprintf(
                '<span class="dashicons dashicons-money-alt x402-green" 
title="%s"></span>',
                esc_attr__('Not excluded from x402 Paywall', 'wp-x402')
            );
            if (Paywall::isCategoryExcludedFromPaywall($term_id)) {
                $content = sprintf(
                    '<span class="dashicons dashicons-yes-alt x402-red" title="%s"></span>',
                    esc_attr__('Excluded from x402 Paywall', 'wp-x402')
                );
            }
        }

        return $content;
    }

    /**
     * Adds Status Column styles for category view.
     */
    protected function addStyles(): void
    {
        if (wp_doing_ajax()) {
            return;
        }
        echo <<<'STYLE'
            <style>
                #x402 {
                    width: 45px;
                }
                .term_x402 {
                    text-align: center;
                }
                .x402-red {
                    color: #F94449;
                }    
                .x402-green {
                    color: #6FC276;
                    font-weight: bolder;
                }
                .x402-has-tooltip {
                    position: relative;
                    text-decoration: line-through;
                }
                .x402-tooltip {
                    position: absolute;
                    top: -325%;
                    left: -50%;
                    display: none;
                    width: 200%;
                    height: 37px;
                    padding: 10%;
                    text-align: center;
                    color: white;
                    font-size: 0.75em;
                    line-height: 1.1em;
                    background: rgba(0, 0, 0, 0.75);
                    border-radius: 3px;
                }
                .x402-tooltip:before {
                    position: absolute;
                    bottom: -10px;
                    left: 40%;
                    display: block;
                    width: 0;
                    height: 0;
                    content: '';
                    border-width: 5px;
                    border-style: solid;
                    border-color: rgba(0, 0, 0, 0.75) transparent transparent transparent;
                }
                .x402-has-tooltip:hover .x402-tooltip {
                    display: block;
                }
            </style>
            STYLE;
    }
}
