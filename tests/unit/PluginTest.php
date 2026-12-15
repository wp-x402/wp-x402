<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use WpX402\WpX402\License\Cron;
use function get_file_data;
use function sprintf;
use const WpX402\WpX402\GITHUB_REPOSITORY;

/**
 * Tests for what wp-x402.php registers on load.
 * @package WpX402\WpX402\Tests
 */
#[CoversNothing]
class PluginTest extends TestCase
{

    /**
     * Test the daily license check and the update check are registered.
     */
    public function testProvidersRegistered(): void
    {
        $init = $this->plugin->getInit();
        $this->assertInstanceOf(Cron::class, $init->getWpHookObject(Cron::class));
        $this->assertInstanceOf(
            DisablePluginUpdateCheck::class,
            $init->getWpHookObject(DisablePluginUpdateCheck::class)
        );
    }

    /**
     * Test the plugin header points updates at the GitHub repository.
     * DisablePluginUpdateCheck keeps the GitHub update in the transient only when `GitHub Plugin URI` is set.
     */
    public function testUpdateHeaders(): void
    {
        $headers = get_file_data(
            $this->plugin->getFile(),
            ['UpdateURI' => 'Update URI', 'GitHubPluginURI' => 'GitHub Plugin URI', 'ReleaseAsset' => 'Release Asset'],
            'plugin'
        );
        $url = sprintf('https://github.com/%s', GITHUB_REPOSITORY);

        $this->assertSame($url, $headers['GitHubPluginURI']);
        $this->assertSame($url, $headers['UpdateURI']);
        $this->assertSame('true', $headers['ReleaseAsset']);
    }
}
