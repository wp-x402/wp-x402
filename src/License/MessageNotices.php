<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP_Http;
use WpX402\WpX402\Settings\Setting;
use function __;
use function admin_url;
use function check_admin_referer;
use function current_user_can;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function esc_url;
use function printf;
use function sprintf;
use function TheFrosty\WpUtilities\exitOrThrow;
use function TheFrosty\WpUtilities\getRequest;
use function wp_add_inline_style;
use function wp_die;
use function wp_get_referer;
use function wp_nonce_field;
use function wp_safe_redirect;

/**
 * Shows administrators the messages from wp-x402.com. The plugin's own settings page always shows the current ones,
 * dismissed ones too, in WpSettingsApi's notice area by the Save button. Across the rest of wp-admin they show as
 * notices when the site chose that, each with a Dismiss button (a plain form, so it works without JavaScript).
 * The settings page is this plugin's only: WpSettingsApi fires the hook on every settings page built with it.
 * @package WpX402\WpX402\License
 */
class MessageNotices extends AbstractHookProvider
{

    public const string ACTION = 'wp_x402_dismiss_message';
    public const string ARG_ID = 'message';
    public const string ARG_PAGE = 'page';
    public const string CAPABILITY = 'manage_options';
    public const string CLASS_NAME = 'wp-x402-message';
    public const string NONCE = 'wp_x402_dismiss_message';
    public const string STYLE_HANDLE = 'common';
    public const string STYLES = '.wp-x402-message{align-items:center;display:flex;flex-wrap:wrap;gap:0 1rem}' .
        '.wp-x402-message>p{flex:1 1 20rem;min-width:0}' .
        '.wp-x402-message>form{margin:.5em 0 .5em auto}';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_notices', [$this, 'render']);
        $this->addAction(ActionHookName::SETTINGS_STICKY_ADMIN_NOTICE, [$this, 'renderOnSettings']);
        $this->addAction('admin_post_' . self::ACTION, [$this, 'dismiss']);
        $this->addAction('admin_enqueue_scripts', [$this, 'addInlineStyles']);
    }

    /**
     * Show each message across wp-admin, when the site chose that (not on the settings page, which has its own).
     */
    protected function render(): void
    {
        foreach ($this->getNoticeMessages() as $message) {
            printf(
                '<div class="notice notice-%1$s %12$s"><p><strong>%2$s</strong> %3$s%4$s</p>' .
                '<form method="post" action="%5$s"><input type="hidden" name="action" value="%6$s">' .
                '<input type="hidden" name="%7$s" value="%8$d">%9$s<button type="submit" class="button" ' .
                'aria-label="%10$s">%11$s</button></form></div>',
                $message->level === Message::LEVEL_WARNING ? 'warning' : 'info',
                esc_html(self::getTitle($message)),
                esc_html($message->body),
                self::getLink($message),
                esc_url(admin_url('admin-post.php')),
                self::ACTION,
                self::ARG_ID,
                $message->id,
                wp_nonce_field(self::NONCE, '_wpnonce', true, false),
                esc_attr(sprintf(
                    /* translators: %s: The message's title. */
                    __('Dismiss "%s"', 'wp-x402'),
                    $message->title
                )),
                esc_html__('Dismiss', 'wp-x402'),
                self::CLASS_NAME
            );
        }
    }

    /**
     * Lay out each notice as a row: the message, then its Dismiss button on the right, under the message on narrow
     * screens. Added to core's admin stylesheet, so there's no file to load, and only when the screen shows one.
     */
    protected function addInlineStyles(): void
    {
        if ($this->getNoticeMessages() === []) {
            return;
        }

        wp_add_inline_style(self::STYLE_HANDLE, self::STYLES);
    }

    /**
     * Show every current message on this plugin's settings page, dismissed ones too, without a Dismiss button.
     * @param WpSettingsApi $wpSettingsApi The settings page's instance, to tell this plugin's page from others.
     */
    protected function renderOnSettings(WpSettingsApi $wpSettingsApi): void
    {
        if (!$wpSettingsApi->isCurrentMenuSlug($this->getPlugin()->getSlug()) || !current_user_can(self::CAPABILITY)) {
            return;
        }

        $messages = Messages::current();
        if ($messages === []) {
            return;
        }

        printf(
            '<section class="wp-x402-messages" aria-labelledby="wp-x402-messages-title"><h2 ' .
            'id="wp-x402-messages-title" class="screen-reader-text">%s</h2>',
            esc_html__('Messages from wp-x402', 'wp-x402')
        );
        foreach ($messages as $message) {
            printf(
                '<div class="notice notice-%1$s inline"><p><strong>%2$s</strong> %3$s%4$s</p></div>',
                $message->level === Message::LEVEL_WARNING ? 'warning' : 'info',
                esc_html(self::getTitle($message)),
                esc_html($message->body),
                self::getLink($message)
            );
        }
        echo '</section>';
    }

    /**
     * Dismiss a message on this site, and go back.
     */
    protected function dismiss(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(
                esc_html__('You can\'t dismiss wp-x402 messages.', 'wp-x402'),
                '',
                ['response' => WP_Http::FORBIDDEN]
            );
        }
        check_admin_referer(self::NONCE);

        Messages::dismiss(getRequest()->request->getInt(self::ARG_ID));
        $referer = wp_get_referer();
        wp_safe_redirect($referer === false ? admin_url() : $referer);
        exitOrThrow();
    }

    /**
     * The message's title as it shows, with its level in words, so a warning isn't told apart by colour alone.
     * @param Message $message
     * @return string
     */
    private static function getTitle(Message $message): string
    {
        return sprintf(
            $message->level === Message::LEVEL_WARNING ?
                /* translators: %s: The message's title. */
                __('wp-x402 warning: %s', 'wp-x402') :
                /* translators: %s: The message's title. */
                __('wp-x402: %s', 'wp-x402'),
            $message->title
        );
    }

    /**
     * The message's "Read more" link, or ''.
     * @param Message $message
     * @return string
     */
    private static function getLink(Message $message): string
    {
        return $message->url === '' ?
            '' :
            sprintf(
                ' <a href="%1$s">%2$s</a>',
                esc_url($message->url),
                esc_html(sprintf(
                    /* translators: %s: The message's title. */
                    __('Read more about %s', 'wp-x402'),
                    $message->title
                ))
            );
    }

    /**
     * Is this the plugin's settings page? Its notices are shown by renderOnSettings() there.
     * @return bool
     */
    private function isSettingsPage(): bool
    {
        return getRequest()->query->getString(self::ARG_PAGE) === $this->getPlugin()->getSlug();
    }

    /**
     * The messages to show as notices on this screen: none on the plugin's settings page (it shows them itself), for
     * someone who can't manage options, or when the site doesn't show them across wp-admin.
     * @return Message[]
     */
    private function getNoticeMessages(): array
    {
        if (!Setting::showMessages() || !current_user_can(self::CAPABILITY) || $this->isSettingsPage()) {
            return [];
        }

        return Messages::toShow();
    }
}
