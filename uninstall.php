<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: see src/Uninstaller.php.
 */

namespace WpX402\WpX402;

use function class_exists;
use function define;
use function defined;
use function get_file_data;
use function is_readable;

defined('WP_UNINSTALL_PLUGIN') || exit;

if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    include_once __DIR__ . '/vendor/autoload.php';
}

// The main plugin file isn't loaded here, and the license client sends its version.
if (!defined(__NAMESPACE__ . '\VERSION')) {
    define(
        __NAMESPACE__ . '\VERSION',
        get_file_data(__DIR__ . '/wp-x402.php', ['Version' => 'Version'], 'plugin')['Version']
    );
}

if (class_exists(Uninstaller::class)) {
    Uninstaller::run();
}
