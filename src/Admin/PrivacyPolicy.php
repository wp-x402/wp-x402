<?php

declare(strict_types=1);

namespace WpX402\WpX402\Admin;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WpX402\WpX402\Settings\Setting;
use function __;
use function _n;
use function esc_html;
use function sprintf;
use function wp_add_privacy_policy_content;

/**
 * Suggests what a site's privacy policy could say about paying for posts, in Settings → Privacy → Policy Guide.
 * @package WpX402\WpX402\Admin
 */
class PrivacyPolicy extends AbstractHookProvider
{

    public const string NAME = 'x402';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_init', [$this, 'addPrivacyPolicyContent']);
    }

    /**
     * The suggested text.
     * @return string
     */
    public function getContent(): string
    {
        $paragraphs = [
            __(
                'When you pay to read a post, we keep your wallet address, the post, the amount, the transaction and the time, as a record of the payment.', // phpcs:ignore Generic.Files.LineLength.TooLong
                'wp-x402'
            ),
            __(
                'Your payment is checked and sent by wp-x402 (wp-x402.com) and a payment facilitator (Coinbase, or x402.org for test payments). It is recorded on a public blockchain, where nobody can change or delete it.', // phpcs:ignore Generic.Files.LineLength.TooLong
                'wp-x402'
            ),
        ];
        $hours = Setting::getAccessHours();
        if ($hours > 0) {
            $paragraphs[] = sprintf(
                /* translators: %d: Number of hours. */
                _n(
                    'A cookie named wp_x402_access_ and the post\'s number remembers that you paid, for %d hour. It does nothing else.', // phpcs:ignore Generic.Files.LineLength.TooLong
                    'A cookie named wp_x402_access_ and the post\'s number remembers that you paid, for %d hours. It does nothing else.', // phpcs:ignore Generic.Files.LineLength.TooLong
                    $hours,
                    'wp-x402'
                ),
                $hours
            );
        }

        $html = '';
        foreach ($paragraphs as $paragraph) {
            $html .= sprintf('<p>%s</p>', esc_html($paragraph));
        }

        return $html;
    }

    /**
     * Add the text to the policy guide.
     */
    protected function addPrivacyPolicyContent(): void
    {
        wp_add_privacy_policy_content(self::NAME, $this->getContent());
    }
}
