<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function __;
use function current_user_can;
use function esc_html;
use function esc_html__;
use function esc_url;
use function get_option;
use function number_format_i18n;
use function printf;
use function sprintf;
use function wp_date;

/**
 * Tells administrators, on every wp-admin screen, when the license has used this month's paid requests: a warning
 * once payments are paused (until the count resets), and a note from the limit until then.
 * @package WpX402\WpX402\License
 */
class UsageNotice extends AbstractHookProvider
{

    public const string ACCOUNT_URL = 'https://wp-x402.com/account/';
    public const string CAPABILITY = 'manage_options';

    /**
     * Describe the paid requests this month, for the License settings: "1,240 of 3,300 paid requests this month
     * (37%). The count resets on January 1, 2027."
     * @param PaidRequests $paidRequests
     * @return string
     */
    public static function describe(PaidRequests $paidRequests): string
    {
        $used = number_format_i18n($paidRequests->used);
        $usage = $paidRequests->limit === null ?
            sprintf(
                /* translators: %s: Paid requests made this month. */
                __('%s paid requests this month, with no limit.', 'wp-x402'),
                $used
            ) :
            sprintf(
                /* translators: 1: Paid requests made this month. 2: The month's limit. 3: The share used. */
                __('%1$s of %2$s paid requests this month (%3$d%%).', 'wp-x402'),
                $used,
                number_format_i18n($paidRequests->limit),
                (int)$paidRequests->getPercent()
            );
        $resets = self::getResets($paidRequests);

        return $resets === '' ?
            $usage :
            sprintf(
                /* translators: 1: The month's usage. 2: The date the count resets. */
                __('%1$s The count resets on %2$s.', 'wp-x402'),
                $usage,
                $resets
            );
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_notices', [$this, 'render']);
    }

    /**
     * Show the notice, when there's one to show.
     */
    protected function render(): void
    {
        $paidRequests = License::getPaidRequests();
        if (
            $paidRequests === null ||
            !current_user_can(self::CAPABILITY) ||
            !License::isValid() ||
            (!$paidRequests->blocked && !$paidRequests->isAtLimit())
        ) {
            return;
        }

        $resets = self::getResets($paidRequests);
        $message = $paidRequests->blocked ?
            sprintf(
                /* translators: %s: The date the count resets. */
                __(
                    'wp-x402: payments are paused on this site. The license has used its paid requests for the ' .
                    'month, so the paywall shows but can\'t take payments until the count resets on %s.',
                    'wp-x402'
                ),
                $resets
            ) :
            sprintf(
                /* translators: 1: Where payments pause. 2: The date the count resets. */
                __(
                    'wp-x402: the license has used this month\'s paid requests. Payments keep working up to %1$s, ' .
                    'then pause until the count resets on %2$s.',
                    'wp-x402'
                ),
                number_format_i18n((int)$paidRequests->blockedAt),
                $resets
            );

        printf(
            '<div class="notice notice-%1$s"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
            $paidRequests->blocked ? 'warning' : 'info',
            esc_html($message),
            esc_url(self::ACCOUNT_URL),
            esc_html__('Upgrade your plan on your wp-x402.com account', 'wp-x402')
        );
    }

    /**
     * The date the count resets, in the site's date format, or ''.
     * @param PaidRequests $paidRequests
     * @return string
     */
    private static function getResets(PaidRequests $paidRequests): string
    {
        $resets = $paidRequests->getResets();

        return $resets === null ? '' : (string)wp_date((string)get_option('date_format'), $resets->getTimestamp());
    }
}
