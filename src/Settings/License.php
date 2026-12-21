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
use function wp_add_inline_style;

/**
 * The License settings section: the license key, activated on this site when it's saved, and the license's status.
 * @package WpX402\WpX402\Settings
 */
class License extends AbstractContainerProvider
{

    public const string BADGE_CLASS = 'wp-x402-badge';
    public const string ERROR_UNREACHABLE = 'license_unreachable';
    public const string LICENSE_KEY = 'license_key';
    public const string LICENSE_STATUS = 'license_status';
    public const string SECTION_ID = Factory::PREFIX . 'license_settings';
    public const string STYLE_HANDLE = 'common';

    /**
     * The badges' look: the state is in the badge's words, the colour only repeats it. Each text colour is at least
     * 4.5:1 on its background.
     */
    public const string STYLES = '.wp-x402-badge{border-radius:3px;display:inline-block;font-weight:600;' .
        'margin-right:.5em;padding:0 .5em}' .
        '.wp-x402-badge--success{background:#edfaef;color:#005c12}' .
        '.wp-x402-badge--warning{background:#fcf9e8;color:#614a00}' .
        '.wp-x402-badge--error{background:#fcf0f1;color:#8a2424}' .
        '.wp-x402-badge--neutral{background:#f0f0f1;color:#1d2327}';
    private const string BADGE = '<span class="%1$s %1$s--%2$s">%3$s</span>';
    private const string BADGE_ERROR = 'error';
    private const string BADGE_NEUTRAL = 'neutral';
    private const string BADGE_SUCCESS = 'success';
    private const string BADGE_WARNING = 'warning';
    private const string HOOK_SUFFIX = 'settings_page_';
    private const string PARAGRAPH = '<p>%s</p>';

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
     * The license's state as HTML for the Status field: a badge with the state in words, the message, when it renews
     * or expires, and the paid requests this month (with a badge at the limit, or once payments pause).
     * @return string
     */
    public static function getStatusHtml(): string
    {
        $status = LicenseState::getStatus();
        $html = sprintf(
            self::PARAGRAPH,
            self::getBadge($status) . esc_html(self::getMessage($status))
        );
        if ($status !== Status::Valid) {
            return $html;
        }

        $expires = LicenseState::getExpires();
        if ($expires !== null) {
            $html .= sprintf(
                self::PARAGRAPH,
                sprintf(
                    /* translators: %s: The date the license renews or expires. */
                    esc_html__('Renews or expires %s.', 'wp-x402'),
                    '<strong>' . esc_html(date_i18n((string)get_option('date_format'), $expires->getTimestamp())) .
                    '</strong>'
                )
            );
        }

        $paidRequests = LicenseState::getPaidRequests();
        if ($paidRequests === null) {
            return $html;
        }

        $badge = match (true) {
            $paidRequests->isBlocked() => self::badge(self::BADGE_ERROR, __('Payments paused', 'wp-x402')),
            $paidRequests->isAtLimit() => self::badge(self::BADGE_WARNING, __('At the limit', 'wp-x402')),
            default => '',
        };

        return $html . sprintf(self::PARAGRAPH, $badge . esc_html(UsageNotice::describe($paidRequests)));
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction(WpSettingsApi::HOOK_INIT, [$this, 'init'], 11, 3);
        $this->addAction('admin_enqueue_scripts', [$this, 'addInlineStyles']);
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
     * Add the status badges' styles to core's admin stylesheet, on the plugin's settings page only.
     * @param string $hook The admin page's hook suffix.
     */
    protected function addInlineStyles(string $hook): void
    {
        if ($hook !== self::HOOK_SUFFIX . $this->getPlugin()->getSlug()) {
            return;
        }

        wp_add_inline_style(self::STYLE_HANDLE, self::STYLES);
    }

    /**
     * Add the License section, its key field and the license's status.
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
                SettingField::DESC => esc_html__(
                    'The key from your wp-x402.com account. Saving it activates the license on this site.',
                    'wp-x402'
                ),
                SettingField::DEFAULT => '',
                SettingField::TYPE => FieldTypes::FIELD_TYPE_TEXT,
                SettingField::SANITIZE => fn(mixed $value): string => $this->sanitizeKey($value),
                SettingField::SECTION_ID => $settings_section_id,
            ])
        );

        // An HTML field has no input, so it's never saved: the default is always the current state.
        $field_manager->addField(
            new SettingField([
                SettingField::NAME => self::LICENSE_STATUS,
                SettingField::LABEL => esc_html__('Status', 'wp-x402'),
                SettingField::DEFAULT => self::getStatusHtml(),
                SettingField::TYPE => FieldTypes::FIELD_TYPE_HTML,
                SettingField::SECTION_ID => $settings_section_id,
            ])
        );
    }

    /**
     * The badge for a license status: its state in a word or two.
     * @param Status|null $status
     * @return string
     */
    private static function getBadge(?Status $status): string
    {
        return match ($status) {
            Status::Valid => self::badge(self::BADGE_SUCCESS, __('Active', 'wp-x402')),
            Status::Expired => self::badge(self::BADGE_ERROR, __('Expired', 'wp-x402')),
            Status::Disabled => self::badge(self::BADGE_ERROR, __('Disabled', 'wp-x402')),
            Status::Invalid => self::badge(self::BADGE_ERROR, __('Not found', 'wp-x402')),
            Status::NoActivationsLeft => self::badge(self::BADGE_WARNING, __('No sites left', 'wp-x402')),
            null => self::badge(self::BADGE_NEUTRAL, __('No license', 'wp-x402')),
            default => self::badge(self::BADGE_WARNING, __('Not active', 'wp-x402')),
        };
    }

    /**
     * A badge.
     * @param string $type One of the BADGE_ types.
     * @param string $label
     * @return string
     */
    private static function badge(string $type, string $label): string
    {
        return sprintf(self::BADGE, self::BADGE_CLASS, $type, esc_html($label));
    }
}
