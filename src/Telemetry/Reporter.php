<?php

declare(strict_types=1);

namespace WpX402\WpX402\Telemetry;

use DateTimeImmutable;
use DateTimeZone;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\License\Client;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Setting;
use function apply_filters;
use function random_int;
use function sprintf;
use function time;
use function wp_clear_scheduled_hook;
use function wp_json_encode;
use function wp_next_scheduled;
use function wp_remote_post;
use function wp_schedule_event;
use function WpX402\WpX402\anonymizer;
use const DAY_IN_SECONDS;
use const WpX402\WpX402\VERSION;

/**
 * Sends the site's Report to wp-x402.com once a day, in the background, while its owner allows telemetry.
 * @package WpX402\WpX402\Telemetry
 */
class Reporter extends AbstractContainerProvider implements HttpFoundationRequestInterface
{

    use HttpFoundationRequestTrait;

    public const string ACTION = 'telemetry';
    public const string HOOK = 'wp_x402_telemetry';
    public const string RECURRENCE = 'daily';

    /**
     * Stop the daily report (when telemetry is turned off, and on plugin deactivation).
     */
    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'schedule']);
        $this->addAction(self::HOOK, [$this, 'send']);
    }

    /**
     * Schedule the daily report while telemetry is allowed, at a random time so sites don't all report at once.
     */
    protected function schedule(): void
    {
        $scheduled = wp_next_scheduled(self::HOOK) !== false;
        if (!Setting::allowTelemetry()) {
            if ($scheduled) {
                self::unschedule();
            }

            return;
        }

        if (!$scheduled) {
            wp_schedule_event(time() + random_int(0, DAY_IN_SECONDS), self::RECURRENCE, self::HOOK);
        }
    }

    /**
     * Send the report. The site's random ID is the bearer token, so nobody else can replace the report; the user
     * agent leaves out the site's address, which WordPress adds by default.
     */
    protected function send(): void
    {
        global $wpdb;

        $payments = $this->getContainer()?->get(ServiceProvider::PAYMENTS);
        if (!Setting::allowTelemetry() || !$payments instanceof Repository) {
            return;
        }

        $report = new Report($payments, $wpdb, $this->getRequest());
        $today = new DateTimeImmutable('now', new DateTimeZone(Repository::TIMEZONE));
        wp_remote_post((string)apply_filters(Client::FILTER_API_URL, Client::API_URL), [
            'blocking' => false,
            'body' => (string)wp_json_encode([Client::FIELD_ACTION => self::ACTION] + $report->toArray($today)),
            'headers' => [
                'Authorization' => sprintf('Bearer %s', anonymizer()->uuid()),
                'Content-Type' => 'application/json',
            ],
            'timeout' => Client::TIMEOUT,
            'user-agent' => sprintf('%s/%s', Api::USER_AGENT, VERSION),
        ]);
    }
}
