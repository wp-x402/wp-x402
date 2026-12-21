<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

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
use function wp_die;
use function wp_get_referer;
use function wp_nonce_field;
use function wp_safe_redirect;

/**
 * Shows administrators the messages from wp-x402.com, as wp-admin notices, when the site chose to show them. Each
 * has a Dismiss button, a plain form, so it works without JavaScript.
 * @package WpX402\WpX402\License
 */
class MessageNotices extends AbstractHookProvider
{

    public const string ACTION = 'wp_x402_dismiss_message';
    public const string ARG_ID = 'message';
    public const string CAPABILITY = 'manage_options';
    public const string NONCE = 'wp_x402_dismiss_message';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_notices', [$this, 'render']);
        $this->addAction('admin_post_' . self::ACTION, [$this, 'dismiss']);
    }

    /**
     * Show each message.
     */
    protected function render(): void
    {
        if (!Setting::showMessages() || !current_user_can(self::CAPABILITY)) {
            return;
        }

        foreach (Messages::toShow() as $message) {
            printf(
                '<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s%4$s</p>' .
                '<form method="post" action="%5$s"><input type="hidden" name="action" value="%6$s">' .
                '<input type="hidden" name="%7$s" value="%8$d">%9$s<p><button type="submit" class="button" ' .
                'aria-label="%10$s">%11$s</button></p></form></div>',
                $message->level === Message::LEVEL_WARNING ? 'warning' : 'info',
                esc_html(sprintf(
                    /* translators: %s: The message's title. */
                    __('wp-x402: %s', 'wp-x402'),
                    $message->title
                )),
                esc_html($message->body),
                $message->url === '' ?
                    '' :
                    sprintf(
                        ' <a href="%1$s">%2$s</a>',
                        esc_url($message->url),
                        esc_html(sprintf(
                            /* translators: %s: The message's title. */
                            __('Read more about %s', 'wp-x402'),
                            $message->title
                        ))
                    ),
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
                esc_html__('Dismiss', 'wp-x402')
            );
        }
    }

    /**
     * Dismiss a message on this site, and go back.
     */
    protected function dismiss(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You can\'t dismiss wp-x402 messages.', 'wp-x402'), '', ['response' => WP_Http::FORBIDDEN]);
        }
        check_admin_referer(self::NONCE);

        Messages::dismiss(getRequest()->request->getInt(self::ARG_ID));
        $referer = wp_get_referer();
        wp_safe_redirect($referer === false ? admin_url() : $referer);
        exitOrThrow();
    }
}
