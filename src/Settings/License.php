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
use WpX402\WpX402\License\Client;
use WpX402\WpX402\License\License as LicenseState;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\License\UsageNotice;
use function __;
use function add_settings_error;
use function date_i18n;
use function esc_html;
use function esc_html__;
use function get_option;
use function is_string;
use function sanitize_text_field;
use function sprintf;
use function trim;

/**
 * The License settings section: the license key, activated on this site when it's saved.
 * @package WpX402\WpX402\Settings
 */
class License extends AbstractContainerProvider
{

    public const string ERROR_UNREACHABLE = 'license_unreachable';
    public const string LICENSE_KEY = 'license_key';
    public const string SECTION_ID = Factory::PREFIX . 'license_settings';

    /**
     * Return the message for a license status.
     * @param Status|null $status
     * @return string
     */
    public static function getMessage(?Status $status): string
    {
        return match ($status) {
            Status::Valid => __('License active on this site.', 'wp-x402'),
            Status::Expired => __('This license has expired. Renew it at wp-x402.com.', 'wp-x402'),
            Status::Disabled => __('This license has been disabled.', 'wp-x402'),
            Status::NoActivationsLeft => __(
                'This license is active on as many sites as its plan allows. Deactivate it on another site first.',
                'wp-x402'
            ),
            Status::Invalid => __('This license key wasn\'t found.', 'wp-x402'),
            null => __('Enter your license key to use Mainnet. Testnet works without one.', 'wp-x402'),
            default => __('This license isn\'t active on this site.', 'wp-x402'),
        };
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction(WpSettingsApi::HOOK_INIT, [$this, 'init'], 11, 3);
    }

    /**
     * Activate the saved key on this site with the store, when it's new or not yet active.
     * A new key is activated before the old one is deactivated, so a failed activation keeps the old license.
     * @param mixed $value
     * @return string The key to keep in the setting.
     */
    public function sanitizeKey(mixed $value): string
    {
        $key = is_string($value) ? sanitize_text_field(trim($value)) : '';
        $current = LicenseState::getKey();
        if ($key !== '' && $key === $current && LicenseState::getStatus() === Status::Valid) {
            return $key;
        }

        $client = new Client();
        if ($key === '') {
            if ($current !== '') {
                $client->deactivate($current);
            }
            LicenseState::clear();

            return '';
        }

        $answer = $client->activate($key);
        if ($answer === null) {
            add_settings_error(
                self::SECTION_ID,
                self::ERROR_UNREACHABLE,
                __('The license server couldn\'t be reached, so the key wasn\'t changed. Try again shortly.', 'wp-x402')
            );

            return $current;
        }

        if ($current !== '' && $current !== $key) {
            $client->deactivate($current);
        }
        LicenseState::save($key, $answer);
        if ($answer->status !== Status::Valid) {
            add_settings_error(self::SECTION_ID, $answer->status->value, self::getMessage($answer->status));
        }

        return $key;
    }

    /**
     * Add the License section and its key field.
     * @param SectionManager $section_manager
     * @param FieldManager $field_manager
     * @param WpSettingsApi $wp_settings_api
     */
    protected function init(
        SectionManager $section_manager,
        FieldManager $field_manager,
        WpSettingsApi $wp_settings_api
    ): void {
        if (!$wp_settings_api->isCurrentMenuSlug($this->getPlugin()->getSlug())) {
            return;
        }

        $settings_section_id = $section_manager->addSection(
            new SettingSection([
                SettingSection::SECTION_ID => self::SECTION_ID,
                SettingSection::SECTION_TITLE => esc_html__('License', 'wp-x402'),
            ])
        );

        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::LICENSE_KEY,
                SettingField::LABEL => esc_html__('License Key', 'wp-x402'),
                SettingField::DESC => esc_html($this->getDescription()),
                SettingField::DEFAULT => '',
                SettingField::TYPE => FieldTypes::FIELD_TYPE_TEXT,
                SettingField::SANITIZE => fn(mixed $value): string => $this->sanitizeKey($value),
                SettingField::SECTION_ID => $settings_section_id,
            ])
        );
    }

    /**
     * Describe the license's state: its status, when it expires, and its paid requests this month.
     * @return string
     */
    private function getDescription(): string
    {
        $status = LicenseState::getStatus();
        $expires = LicenseState::getExpires();
        if ($status !== Status::Valid) {
            return self::getMessage($status);
        }

        $description = $expires === null ?
            self::getMessage($status) :
            sprintf(
                /* translators: 1: "License active on this site." 2: The expiry date. */
                __('%1$s Renews or expires %2$s.', 'wp-x402'),
                self::getMessage($status),
                date_i18n((string)get_option('date_format'), $expires->getTimestamp())
            );
        $paidRequests = LicenseState::getPaidRequests();

        return $paidRequests === null ? $description : $description . ' ' . UsageNotice::describe($paidRequests);
    }
}
