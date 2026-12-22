<?php

declare(strict_types=1);

namespace WpX402\WpX402\Settings;

use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Api\SettingSection;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use function esc_html__;

/**
 * Class Misc
 * @package WpX402\WpLoginLocker\Settings
 */
class Misc extends AbstractContainerProvider
{

    use ValidateSetting;

    public const string DELETE_DATA = 'delete_data';
    public const string MESSAGES = 'messages';
    public const string SECTION_ID = Factory::PREFIX . 'misc_settings';
    public const string STYLES = 'paywall_styles';
    public const string TELEMETRY = 'telemetry';

    /**
     * Register our callback to the WP Settings API action hook
     * `WpSettingsApi::ACTION_PREFIX . 'init'`. This custom action passes three parameters (two prior to version 2.7)
     * so you have to register a priority and the parameter count.
     */
    public function addHooks(): void
    {
        $this->addAction(WpSettingsApi::HOOK_INIT, [$this, 'init'], 12, 3);
    }

    /**
     * Initiate our setting to the Section & Field Manager classes.
     * SettingField requires the following settings (passes as an array or set explicitly):
     * [
     *  SettingField::NAME
     *  SettingField::LABEL
     *  SettingField::DESC
     *  SettingField::TYPE
     *  SettingField::SECTION_ID
     * ]
     * @param SectionManager $section_manager
     * @param FieldManager $field_manager
     * @param WpSettingsApi $wp_settings_api
     * @see SettingField for additional options for each field passed to the output
     */
    protected function init(
        SectionManager $section_manager,
        FieldManager $field_manager,
        WpSettingsApi $wp_settings_api
    ): void {
        if (!$wp_settings_api->isCurrentMenuSlug($this->getPlugin()->getSlug())) {
            return;
        }

        /**
         * Settings Section
         */
        $settings_section_id = $section_manager->addSection(
            new SettingSection([
                SettingSection::SECTION_ID => self::SECTION_ID, // Unique section ID.
                SettingSection::SECTION_TITLE => 'Misc Settings',
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::MESSAGES,
                SettingField::LABEL => esc_html__('Show messages from wp-x402 across wp-admin', 'wp-x402'),
                SettingField::DESC => esc_html__(
                    'News and notices from wp-x402.com, such as releases, always show on this page.',
                    'wp-x402'
                ) . ' ' . esc_html__('Check this to show them to administrators on every wp-admin screen.', 'wp-x402'),
                SettingField::DEFAULT => 'off',
                SettingField::TYPE => FieldTypes::FIELD_TYPE_CHECKBOX,
                SettingField::SECTION_ID => $settings_section_id,
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::STYLES,
                SettingField::LABEL => esc_html__('Style the paywall', 'wp-x402'),
                SettingField::DESC => esc_html__(
                    'Uncheck this if your theme or custom CSS styles the paywall itself.',
                    'wp-x402'
                ),
                SettingField::DEFAULT => 'on',
                SettingField::TYPE => FieldTypes::FIELD_TYPE_CHECKBOX,
                SettingField::SECTION_ID => $settings_section_id,
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::TELEMETRY,
                SettingField::LABEL => esc_html__('Allow telemetry', 'wp-x402'),
                SettingField::DESC => esc_html__(
                    'Check this to send wp-x402 an anonymous report once a day.',
                    'wp-x402'
                ) . ' ' . esc_html__(
                    'It has this site\'s versions (plugin, WordPress, PHP, database, server) and payment counts.',
                    'wp-x402'
                ) . ' ' . esc_html__(
                    'It never has its address, license key, wallet, prices or posts.',
                    'wp-x402'
                ),
                SettingField::DEFAULT => 'off',
                SettingField::TYPE => FieldTypes::FIELD_TYPE_CHECKBOX,
                SettingField::SECTION_ID => $settings_section_id,
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::DELETE_DATA,
                SettingField::LABEL => esc_html__('Delete everything with the plugin', 'wp-x402'),
                SettingField::DESC => esc_html__(
                    'Check this to delete the settings, license key and payments log when you delete the plugin.',
                    'wp-x402'
                ) . ' ' . esc_html__('Download your payments first, if you need them for your records.', 'wp-x402'),
                SettingField::DEFAULT => 'off',
                SettingField::TYPE => FieldTypes::FIELD_TYPE_CHECKBOX,
                SettingField::SECTION_ID => $settings_section_id,
            ])
        );
    }
}
