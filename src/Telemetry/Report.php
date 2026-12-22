<?php

declare(strict_types=1);

namespace WpX402\WpX402\Telemetry;

use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Request;
use wpdb;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\Settings\Setting;
use function defined;
use function get_bloginfo;
use function is_multisite;
use function sprintf;
use function str_contains;
use function strtolower;
use const DB_ENGINE;
use const PHP_VERSION;
use const WpX402\WpX402\VERSION;

/**
 * What a site that allows telemetry tells wp-x402 once a day: its versions, and how many payments were asked for,
 * made and failed on each of the last days. Never the site's address, license key, wallet, prices or posts.
 * @package WpX402\WpX402\Telemetry
 */
readonly class Report
{

    /**
     * How many finished days a report counts, so a missed report is made up for by the next. wp-x402 adds a day once.
     */
    public const int DAYS = 7;

    private const string MARIADB = 'mariadb';
    private const string MYSQL = 'mysql';

    /**
     * The web servers, by what they call themselves.
     */
    private const array SERVERS = [
        'apache' => 'apache',
        'caddy' => 'caddy',
        'litespeed' => 'litespeed',
        'microsoft-iis' => 'iis',
        'nginx' => 'nginx',
    ];

    private const string SQLITE = 'sqlite';

    /**
     * Report constructor.
     * @param Repository $payments
     * @param wpdb $wpdb
     * @param Request|null $request
     */
    public function __construct(
        private Repository $payments,
        private wpdb $wpdb,
        private ?Request $request = null
    ) {
    }

    /**
     * The web server's name, without its version, or '' when it isn't one of the common ones.
     * @param string $software The SERVER_SOFTWARE value.
     * @return string
     */
    public static function getServer(string $software): string
    {
        $software = strtolower($software);
        foreach (self::SERVERS as $needle => $name) {
            if (str_contains($software, $needle)) {
                return $name;
            }
        }

        return '';
    }

    /**
     * The report.
     * @param DateTimeImmutable $today In UTC. Its counts aren't complete, so the report ends the day before.
     * @return array<string, mixed>
     */
    public function toArray(DateTimeImmutable $today): array
    {
        $days = $this->payments->getDaily($today->modify(sprintf('-%d days', self::DAYS)));
        unset($days[$today->format(Repository::DAY_FORMAT)]);

        return [
            'plugin' => VERSION,
            'wordpress' => get_bloginfo('version'),
            'php' => PHP_VERSION,
            'db_type' => $this->getDatabase(),
            'db_version' => (string)$this->wpdb->db_version(),
            'server' => self::getServer((string)$this->request?->server->get('SERVER_SOFTWARE', '')),
            'network' => Setting::getNetworkName(),
            'account' => Setting::getAccount(),
            'licensed' => License::getStatus() === Status::Valid,
            'multisite' => is_multisite(),
            'days' => $days,
        ];
    }

    /**
     * The database's name.
     * @return string
     */
    private function getDatabase(): string
    {
        return match (true) {
            defined('DB_ENGINE') && DB_ENGINE === self::SQLITE => self::SQLITE,
            str_contains(strtolower((string)$this->wpdb->db_server_info()), self::MARIADB) => self::MARIADB,
            default => self::MYSQL,
        };
    }
}
