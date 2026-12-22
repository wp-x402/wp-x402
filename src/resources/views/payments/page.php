<?php

declare(strict_types=1);
/**
 * The Tools → x402 Payments page (rendered by Payments\Page).
 * @package WpX402\WpX402
 * @var Closure(int): string $editLink
 * @var int $page
 * @var \WpX402\WpX402\Payments\Report $report
 */

use WpX402\WpX402\Payments\Export;
use WpX402\WpX402\Payments\Page;
use WpX402\WpX402\Payments\Payment;
use WpX402\WpX402\Payments\Report;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\Telemetry\EventType;

defined('ABSPATH') || exit;

// Read before the rest: a payment that comes in while this page is made is then news to it, and never missed.
$latest = $report->getPayments(1)[0]->id ?? 0;
$all = $report->getTotals();
$pages = (int)ceil($all[Repository::KEY_COUNT] / Page::PER_PAGE);
$cards = [
    /* translators: %d: Number of days. */
    sprintf(__('Last %d days', 'wp-x402'), Report::WEEK) => $report->getTotals(Report::WEEK),
    /* translators: %d: Number of days. */
    sprintf(__('Last %d days', 'wp-x402'), Report::DAYS) => $report->getTotals(Report::DAYS),
    __('All time', 'wp-x402') => $all,
];
$events = $report->getEvents();
$topPosts = $report->getTopPosts();
$labels = [
    EventType::REQUIRED->value => __('Payments asked for', 'wp-x402'),
    EventType::SUCCESS->value => __('Payments made', 'wp-x402'),
    EventType::FAILED->value => __('Payments that failed', 'wp-x402'),
];
$dateFormat = sprintf('%s %s', get_option('date_format'), get_option('time_format'));
?>
<div class="wrap">
    <h1><?php esc_html_e('x402 Payments', 'wp-x402'); ?></h1>
    <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Network', 'wp-x402'); ?>">
        <?php foreach (Page::NETWORKS as $network) : ?>
            <a href="<?php echo esc_url(Page::getUrl($network)); ?>"
               class="nav-tab<?php echo $network === $report->network ? ' nav-tab-active' : ''; ?>"
               <?php echo $network === $report->network ? 'aria-current="page"' : ''; ?>
            ><?php echo esc_html(Page::getNetworkLabel($network)); ?></a>
        <?php endforeach; ?>
    </nav>

    <?php // assets/js/payments.js shows these, and replaces what's in each data-wp-x402-live element. ?>
    <fieldset class="wp-x402-live" id="wp-x402-live" data-latest="<?php echo esc_attr((string)$latest); ?>"
              data-network="<?php echo esc_attr($report->network); ?>" hidden>
        <legend><?php esc_html_e('Live updates', 'wp-x402'); ?></legend>
        <label>
            <input type="checkbox" id="wp-x402-live-on" checked>
            <?php esc_html_e('Show new payments as they come in', 'wp-x402'); ?>
        </label>
        <label>
            <input type="checkbox" id="wp-x402-live-sound" aria-describedby="wp-x402-live-hint">
            <?php esc_html_e('Play a sound', 'wp-x402'); ?>
        </label>
        <p class="description" id="wp-x402-live-hint" hidden>
            <?php
            esc_html_e('Your browser keeps the sound off until you click or press a key on this page.', 'wp-x402');
            ?>
        </p>
    </fieldset>
    <p class="wp-x402-live-status" id="wp-x402-live-status" role="status"></p>

    <h2><?php esc_html_e('Earnings', 'wp-x402'); ?></h2>
    <ul class="wp-x402-cards" data-wp-x402-live="earnings">
        <?php foreach ($cards as $label => $totals) : ?>
            <li>
                <?php echo esc_html($label); ?>
                <strong><?php echo esc_html(Payment::format($totals[Repository::KEY_AMOUNT])); ?></strong>
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %s: Number of payments. */
                        _n('%s payment', '%s payments', $totals[Repository::KEY_COUNT], 'wp-x402'),
                        number_format_i18n($totals[Repository::KEY_COUNT])
                    )
                );
                ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <h2>
        <?php
        /* translators: %d: Number of days. */
        echo esc_html(sprintf(__('Top posts, last %d days', 'wp-x402'), Report::DAYS));
        ?>
    </h2>
    <div data-wp-x402-live="top-posts">
    <?php if ($topPosts === []) : ?>
        <p><?php esc_html_e('No payments in this time.', 'wp-x402'); ?></p>
    <?php else : ?>
        <table class="widefat striped">
            <thead>
            <tr>
                <th scope="col"><?php esc_html_e('Post', 'wp-x402'); ?></th>
                <th scope="col"><?php esc_html_e('Payments', 'wp-x402'); ?></th>
                <th scope="col"><?php esc_html_e('Earned', 'wp-x402'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($topPosts as $top) : ?>
                <tr>
                    <th scope="row"><?php echo esc_html(Page::getPostTitle($top[Repository::KEY_POST_ID])); ?></th>
                    <td><?php echo esc_html(number_format_i18n($top[Repository::KEY_COUNT])); ?></td>
                    <td><?php echo esc_html(Payment::format($top[Repository::KEY_AMOUNT])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    </div>

    <h2>
        <?php
        /* translators: %d: Number of days. */
        echo esc_html(sprintf(__('Requests, last %d days (all networks)', 'wp-x402'), Report::DAYS));
        ?>
    </h2>
    <table class="widefat striped" data-wp-x402-live="requests">
        <tbody>
        <?php foreach ($labels as $event => $label) : ?>
            <tr>
                <th scope="row"><?php echo esc_html($label); ?></th>
                <td><?php echo esc_html(number_format_i18n($events[$event])); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <h2 id="wp-x402-payments"><?php esc_html_e('Payments', 'wp-x402'); ?></h2>
    <?php // Older pages stay as they are, so payments don't move from under someone reading them. ?>
    <div<?php echo $page === 1 ? ' data-wp-x402-live="payments"' : ''; ?>>
    <?php if ($all[Repository::KEY_COUNT] === 0) : ?>
        <p><?php esc_html_e('No payments yet. Each one shows here as soon as it settles.', 'wp-x402'); ?></p>
    <?php else : ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="<?php echo esc_attr(Export::ACTION); ?>">
            <input type="hidden" name="<?php echo esc_attr(Page::ARG_NETWORK); ?>"
                   value="<?php echo esc_attr($report->network); ?>">
            <?php wp_nonce_field(Export::ACTION); ?>
            <?php submit_button(__('Download all payments (CSV)', 'wp-x402'), 'secondary', 'wp-x402-export'); ?>
        </form>
        <div class="wp-x402-scroll" role="region" aria-labelledby="wp-x402-payments" tabindex="0">
            <table class="widefat striped">
                <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Date', 'wp-x402'); ?></th>
                    <th scope="col"><?php esc_html_e('Post', 'wp-x402'); ?></th>
                    <th scope="col"><?php esc_html_e('Amount', 'wp-x402'); ?></th>
                    <th scope="col"><?php esc_html_e('Payer', 'wp-x402'); ?></th>
                    <th scope="col"><?php esc_html_e('Transaction', 'wp-x402'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($report->getPayments(Page::PER_PAGE, $page) as $payment) : ?>
                    <?php
                    $link = $editLink($payment->postId);
                    $title = Page::getPostTitle($payment->postId);
                    $explorer = $payment->getExplorerUrl();
                    $transaction = $payment->transaction === '' ? '-' : $payment->transaction;
                    $date = (string)wp_date($dateFormat, $payment->created->getTimestamp());
                    ?>
                    <tr>
                        <td><?php echo esc_html($date); ?></td>
                        <td>
                            <?php if ($link === '') : ?>
                                <?php echo esc_html($title); ?>
                            <?php else : ?>
                                <a href="<?php echo esc_url($link); ?>"><?php echo esc_html($title); ?></a>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html(Payment::format($payment->amount)); ?></td>
                        <td><code><?php echo esc_html($payment->payer === '' ? '-' : $payment->payer); ?></code></td>
                        <td>
                            <?php if ($explorer === '') : ?>
                                <code><?php echo esc_html($transaction); ?></code>
                            <?php else : ?>
                                <a href="<?php echo esc_url($explorer); ?>">
                                    <code><?php echo esc_html($transaction); ?></code>
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pages > 1) : ?>
            <nav aria-label="<?php esc_attr_e('Payments pages', 'wp-x402'); ?>">
                <p>
                    <?php if ($page > 1) : ?>
                        <a class="button" href="<?php echo esc_url(Page::getUrl($report->network, $page - 1)); ?>"
                        ><?php esc_html_e('Newer payments', 'wp-x402'); ?></a>
                    <?php endif; ?>
                    <?php
                    /* translators: 1: The page. 2: The number of pages. */
                    echo esc_html(sprintf(__('Page %1$d of %2$d', 'wp-x402'), $page, $pages));
                    ?>
                    <?php if ($page < $pages) : ?>
                        <a class="button" href="<?php echo esc_url(Page::getUrl($report->network, $page + 1)); ?>"
                        ><?php esc_html_e('Older payments', 'wp-x402'); ?></a>
                    <?php endif; ?>
                </p>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</div>
