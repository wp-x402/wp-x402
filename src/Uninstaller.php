<?php

declare(strict_types=1);

namespace WpX402\WpX402;

use WpX402\WpX402\License\Client;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\Messages;
use WpX402\WpX402\Payments\Schema;
use WpX402\WpX402\Paywall\Meta\Category;
use WpX402\WpX402\Paywall\Meta\Post;
use WpX402\WpX402\Settings\Agents;
use WpX402\WpX402\Settings\General;
use WpX402\WpX402\Settings\License as LicenseSettings;
use WpX402\WpX402\Settings\Misc;
use WpX402\WpX402\Settings\Setting;
use function delete_metadata;
use function delete_option;
use function get_sites;
use function is_multisite;
use function restore_current_blog;
use function switch_to_blog;

/**
 * Deletes what the plugin keeps when it's deleted, on each site that asked for that in its settings. Without that,
 * everything stays, so deleting the plugin to install it another way loses nothing.
 * @package WpX402\WpX402
 */
class Uninstaller
{

    private const array OPTIONS = [
        Agents::SECTION_ID,
        General::SECTION_ID,
        License::OPTION,
        LicenseSettings::SECTION_ID,
        Messages::OPTION,
        Misc::SECTION_ID,
        Schema::OPTION,
    ];

    /**
     * Clean up every site.
     */
    public static function run(): void
    {
        if (!is_multisite()) {
            self::cleanUp();
            return;
        }

        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site) {
            switch_to_blog((int)$site);
            self::cleanUp();
            restore_current_blog();
        }
    }

    /**
     * Take the current site off its license, and delete its settings, choices for posts and categories, and payments
     * log, if its settings say so.
     */
    private static function cleanUp(): void
    {
        global $wpdb;

        if (!Setting::deletesData()) {
            return;
        }

        $key = License::getKey();
        if ($key !== '') {
            new Client()->deactivate($key);
        }
        delete_metadata('post', 0, Post::META_KEY, '', true);
        delete_metadata('term', 0, Category::META_KEY, '', true);
        foreach ([Schema::TABLE_DAILY, Schema::TABLE_PAYMENTS] as $table) {
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', Schema::getTable($table)));
        }
        foreach (self::OPTIONS as $option) {
            delete_option($option);
        }
    }
}
