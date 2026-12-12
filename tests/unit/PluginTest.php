<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests;

use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\EddSoftwareLicenseManager\Edd\PluginUpdater;
use PHPUnit\Framework\Attributes\CoversNothing;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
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
     * Test the license manager is registered, and updates don't come from the EDD store.
     */
    public function testProvidersRegistered(): void
    {
        $init = $this->plugin->getInit();
        $this->assertInstanceOf(LicenseManager::class, $init->getWpHookObject(LicenseManager::class));
        $this->assertInstanceOf(
            DisablePluginUpdateCheck::class,
            $init->getWpHookObject(DisablePluginUpdateCheck::class)
        );
        $this->assertNull($init->getWpHookObject(PluginUpdater::class));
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
