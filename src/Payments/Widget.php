<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Setting;
use function _n;
use function current_user_can;
use function esc_html;
use function esc_html__;
use function esc_url;
use function number_format_i18n;
use function printf;
use function sprintf;
use function wp_add_dashboard_widget;

/**
 * The dashboard's "x402 Payments" box: what the paywall earned in the last 7 and 30 days.
 * @package WpX402\WpX402\Payments
 */
class Widget extends AbstractContainerProvider
{

    public const string ID = 'wp_x402_payments';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('wp_dashboard_setup', [$this, 'addDashboardWidget']);
    }

    /**
     * Render the box.
     */
    public function render(): void
    {
        $payments = $this->getContainer()?->get(ServiceProvider::PAYMENTS);
        if (!$payments instanceof Repository) {
            return;
        }

        $report = new Report($payments, Setting::getNetworkName());
        echo '<ul>';
        foreach ([Report::WEEK, Report::DAYS] as $days) {
            $totals = $report->getTotals($days);
            printf(
                '<li><strong>%1$s</strong> %2$s</li>',
                esc_html(Payment::format($totals[Repository::KEY_AMOUNT])),
                esc_html(
                    sprintf(
                        /* translators: 1: Number of payments. 2: Number of days. */
                        _n(
                            'from %1$s payment in the last %2$d days',
                            'from %1$s payments in the last %2$d days',
                            $totals[Repository::KEY_COUNT],
                            'wp-x402'
                        ),
                        number_format_i18n($totals[Repository::KEY_COUNT]),
                        $days
                    )
                )
            );
        }
        echo '</ul>';
        printf(
            '<p><a href="%1$s">%2$s</a></p>',
            esc_url(Page::getUrl()),
            esc_html__('See all x402 payments', 'wp-x402')
        );
    }

    /**
     * Add the box, for users who can see the payments.
     */
    protected function addDashboardWidget(): void
    {
        if (!current_user_can(Page::CAPABILITY)) {
            return;
        }

        wp_add_dashboard_widget(
            self::ID,
            sprintf(
                /* translators: %s: Mainnet or Testnet. */
                esc_html__('x402 Payments (%s)', 'wp-x402'),
                Page::getNetworkLabel(Setting::getNetworkName())
            ),
            [$this, 'render']
        );
    }
}
