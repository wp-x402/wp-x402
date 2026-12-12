<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests;

use Dwnload\EddSoftwareLicenseManager\Edd\LicenseManager;
use Dwnload\EddSoftwareLicenseManager\Edd\PluginUpdater;
use PHPUnit\Framework\Attributes\CoversNothing;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use WpX402\WpX402\ServiceProvider;
use function get_file_data;

/**
 * Tests for what wp-x402.php registers on load.
 * @package WpX402\WpX402\Tests
 */
#[CoversNothing]
class PluginTest extends TestCase
{

    /**
     * Test the EDD license manager and plugin updater are registered.
     */
    public function testEddProvidersRegistered(): void
    {
        $init = $this->plugin->getInit();
        $this->assertInstanceOf(LicenseManager::class, $init->getWpHookObject(LicenseManager::class));
        $this->assertInstanceOf(PluginUpdater::class, $init->getWpHookObject(PluginUpdater::class));
        // It would strip the EDD update from the update transient (there's no GitHub Plugin URI header).
        $this->assertNull($init->getWpHookObject(DisablePluginUpdateCheck::class));
    }

    /**
     * Test the plugin header points updates at the store, not WordPress.org or GitHub.
     */
    public function testUpdateHeaders(): void
    {
        $headers = get_file_data(
            $this->plugin->getFile(),
            ['UpdateURI' => 'Update URI', 'GitHubPluginURI' => 'GitHub Plugin URI'],
            'plugin'
        );

        $this->assertSame(ServiceProvider::LICENSE_API_URL, $headers['UpdateURI']);
        $this->assertSame('', $headers['GitHubPluginURI']);
    }
}
