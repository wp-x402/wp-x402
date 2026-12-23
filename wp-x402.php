<?php
/**
 * Plugin Name: x402
 * Description: A payments middleware for WordPress.
 * Author: Austin Passy
 * Author URI: https://austin.passy.co/
 * Version: 0.5.0
 * Requires at least: 6.7
 * Tested up to: 6.9.0
 * Requires PHP: 8.4
 * Plugin URI: https://github.com/wp-x402/wp-x402
 * GitHub Plugin URI: https://github.com/wp-x402/wp-x402
 * Update URI: https://github.com/wp-x402/wp-x402
 * Primary Branch: main
 * Release Asset: true
 */

namespace WpX402\WpX402;

defined('ABSPATH') || exit;

use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use TheFrosty\WpUtilities\WpAdmin\GitHubUpdateChecker;
use TheFrosty\WpUtilities\WpAdmin\RestrictManagePosts;
use WpX402\WpX402\Settings\Factory;
use function defined;
use function is_admin;
use function is_readable;
use function wp_doing_cron;

if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    include_once __DIR__ . '/vendor/autoload.php';
}

const GITHUB_REPOSITORY = 'wp-x402/wp-x402';
const PLUGIN_SLUG = 'wp-x402';
const VERSION = '0.5.0';

$plugin = PluginFactory::create(PLUGIN_SLUG, __FILE__);
$plugin->addServiceProvider(new ServiceProvider());
$container = $plugin->getContainer();

$plugin
    // Site Health also runs its tests from WP-Cron and the REST API, so this isn't only for the admin.
    ->add(new Admin\SiteHealth($container))
    ->add(new DisablePluginUpdateCheck())
    ->add(new License\Cron())
    ->add(new Payments\Schema())
    ->add(new Paywall\Meta\Category($container))
    ->add(new Paywall\Meta\Post($container))
    ->add(new Paywall\ForBots($container))
    ->add(new Paywall\ForHumans($container))
    ->add(new Paywall\ForRestAndFeeds($container))
    ->add(new Telemetry\Reporter($container))
    ->addOnHook(Middleware\Middleware::class, 'rest_api_init')
    // Updates come from this repo's GitHub releases (the release zip asset), checked in the admin and on cron.
    ->addOnCondition(
        GitHubUpdateChecker::class,
        static fn(): bool => is_admin() || wp_doing_cron(),
        tag: 'plugins_loaded',
        args: [GITHUB_REPOSITORY]
    );

if (is_admin()) {
    $plugin
        ->add(new Admin\PrivacyPolicy())
        ->add(new License\MessageNotices())
        ->add(new License\UsageNotice())
        ->add(new Payments\Export($container))
        ->add(new Payments\Live($container))
        ->add(new Payments\Page($container))
        ->add(new Payments\Widget($container))
        ->add(new Settings\Agents($container))
        ->add(new Settings\Factory($container))
        ->add(new Settings\General($container))
        ->add(new Settings\License($container))
        ->add(new Settings\Misc($container))
        ->addOnHook(RestrictManagePosts::class, 'load-edit.php');
}

add_action('init', static function () use ($plugin): void {
    $plugin->addOnHook(WpSettingsApi::class, admin_only: true, args: [Factory::getPluginSettings($plugin)]);
}, 2);

$plugin->initialize();

register_deactivation_hook(__FILE__, [License\Cron::class, 'unschedule']);
register_deactivation_hook(__FILE__, [Telemetry\Reporter::class, 'unschedule']);
