<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use DateTimeInterface;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use WP_Http;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Setting;
use function __;
use function array_map;
use function check_admin_referer;
use function count;
use function current_user_can;
use function esc_html__;
use function fopen;
use function fputcsv;
use function get_permalink;
use function gmdate;
use function header;
use function headers_sent;
use function html_entity_decode;
use function in_array;
use function nocache_headers;
use function number_format;
use function preg_match;
use function sprintf;
use function TheFrosty\WpUtilities\exitOrThrow;
use function wp_die;
use const ENT_HTML5;
use const ENT_QUOTES;

/**
 * Downloads every payment on a network as a CSV file, for bookkeeping.
 * @package WpX402\WpX402\Payments
 */
class Export extends AbstractContainerProvider implements HttpFoundationRequestInterface
{

    use HttpFoundationRequestTrait;

    public const string ACTION = 'wp_x402_export_payments';
    public const int CHUNK = 500;
    private const string DATE_FORMAT = 'Y-m-d';

    /**
     * A cell that a spreadsheet won't run as a formula: titles come from the site's authors.
     * @param string $value
     * @return string
     */
    public static function escapeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_post_' . self::ACTION, [$this, 'download']);
    }

    /**
     * Write a report's payments, a chunk at a time so a long log doesn't fill the memory.
     * @param Report $report
     * @param resource $stream
     */
    public function write(Report $report, $stream): void
    {
        $this->writeRow($stream, [
            __('Date (UTC)', 'wp-x402'),
            __('Amount (USDC)', 'wp-x402'),
            __('Post', 'wp-x402'),
            __('Post URL', 'wp-x402'),
            __('Network', 'wp-x402'),
            __('Payer', 'wp-x402'),
            __('Transaction', 'wp-x402'),
        ]);

        $page = 1;
        do {
            $payments = $report->getPayments(self::CHUNK, $page++);
            foreach ($payments as $payment) {
                $this->writeRow($stream, [
                    $payment->created->format(DateTimeInterface::ATOM),
                    number_format(Payment::toUsdc($payment->amount), Setting::USDC_DECIMALS, '.', ''),
                    html_entity_decode(Page::getPostTitle($payment->postId), ENT_QUOTES | ENT_HTML5),
                    (string)get_permalink($payment->postId),
                    $payment->network,
                    $payment->payer,
                    $payment->transaction,
                ]);
            }
        } while (count($payments) === self::CHUNK);
    }

    /**
     * Send the file.
     * @throws \TheFrosty\WpUtilities\Exceptions\TerminationException
     */
    protected function download(): void
    {
        check_admin_referer(self::ACTION);
        $payments = $this->getContainer()?->get(ServiceProvider::PAYMENTS);
        if (!current_user_can(Page::CAPABILITY) || !$payments instanceof Repository) {
            wp_die(
                esc_html__('Sorry, you are not allowed to export payments.', 'wp-x402'),
                '',
                ['response' => WP_Http::FORBIDDEN]
            );
        }

        $network = $this->getRequest()?->request->getString(Page::ARG_NETWORK) ?? '';
        $network = in_array($network, Page::NETWORKS, true) ? $network : Api::NETWORK_MAINNET;
        if (!headers_sent()) {
            nocache_headers();
            header('Content-Type: text/csv; charset=utf-8');
            header(
                sprintf(
                    'Content-Disposition: attachment; filename="x402-payments-%s-%s.csv"',
                    $network,
                    gmdate(self::DATE_FORMAT)
                )
            );
        }
        $this->write(new Report($payments, $network), fopen('php://output', 'w'));
        exitOrThrow();
    }

    /**
     * Write a row.
     * @param resource $stream
     * @param string[] $cells
     */
    private function writeRow($stream, array $cells): void
    {
        fputcsv($stream, array_map(self::escapeCell(...), $cells), escape: '');
    }
}
