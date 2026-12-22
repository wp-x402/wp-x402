<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function dbDelta;
use function get_option;
use function sprintf;
use function update_option;
use function wp_installing;
use const ABSPATH;

/**
 * The payments log's tables: each settled payment, and a count per day of payment offers, payments and failures.
 * Installed or upgraded on the first request after an update.
 * @package WpX402\WpX402\Payments
 */
class Schema extends AbstractHookProvider
{

    public const string OPTION = 'wp_x402_db_version';
    public const string TABLE_DAILY = 'wp_x402_daily';
    public const string TABLE_PAYMENTS = 'wp_x402_payments';
    public const string VERSION = '1';

    /**
     * A table's name, with the site's prefix.
     * @param string $table One of the TABLE_ constants.
     * @return string
     */
    public static function getTable(string $table): string
    {
        global $wpdb;

        return $wpdb->prefix . $table;
    }

    /**
     * Create or upgrade the tables.
     */
    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta(
            sprintf(
                'CREATE TABLE %1$s (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
post_id bigint(20) unsigned NOT NULL DEFAULT 0,
amount bigint(20) unsigned NOT NULL DEFAULT 0,
network varchar(64) NOT NULL DEFAULT \'\',
payer varchar(64) NOT NULL DEFAULT \'\',
tx_hash varchar(128) NOT NULL DEFAULT \'\',
created datetime NOT NULL,
PRIMARY KEY  (id),
KEY network_created (network,created),
KEY post_id (post_id)
) %2$s;',
                self::getTable(self::TABLE_PAYMENTS),
                $wpdb->get_charset_collate()
            )
        );
        dbDelta(
            sprintf(
                'CREATE TABLE %1$s (
day date NOT NULL,
event varchar(20) NOT NULL,
total bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (day,event)
) %2$s;',
                self::getTable(self::TABLE_DAILY),
                $wpdb->get_charset_collate()
            )
        );

        update_option(self::OPTION, self::VERSION);
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'maybeInstall'], 1);
    }

    /**
     * Install the tables when they're missing or older than this version.
     */
    protected function maybeInstall(): void
    {
        if (wp_installing() || get_option(self::OPTION) === self::VERSION) {
            return;
        }

        self::install();
    }
}
