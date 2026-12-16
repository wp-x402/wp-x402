<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Settings;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\Client;
use WpX402\WpX402\License\License as LicenseState;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\License;
use WpX402\WpX402\Tests\TestCase;
use function get_settings_errors;
use function json_decode;
use const ABSPATH;

/**
 * Class LicenseTest
 * @package WpX402\WpX402\Tests\Settings
 */
#[CoversClass(License::class)]
#[UsesClass(Answer::class)]
#[UsesClass(Client::class)]
#[UsesClass(LicenseState::class)]
#[UsesClass(ServiceProvider::class)]
class LicenseTest extends TestCase
{

    private const string NEW_KEY = 'fedcba9876543210fedcba9876543210';

    private License $settings;

    /**
     * Load the settings errors API, which only the admin loads.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once ABSPATH . 'wp-admin/includes/template.php';
    }

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->settings = new License($this->getContainer());
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        global $wp_settings_errors;

        $wp_settings_errors = [];
        LicenseState::clear();
        parent::tearDown();
    }

    /**
     * Test a new key is activated and saved.
     */
    public function testActivatesNewKey(): void
    {
        $this->fakeHttp([Answer::KEY_STATUS => Status::Valid->value]);

        $this->assertSame(self::NEW_KEY, $this->settings->sanitizeKey(' ' . self::NEW_KEY . ' '));
        $this->assertSame(Client::ACTION_ACTIVATE, $this->getAction(0));
        $this->assertSame(self::NEW_KEY, LicenseState::getKey());
        $this->assertTrue(LicenseState::isValid());
        $this->assertSame([], get_settings_errors(License::SECTION_ID));
    }

    /**
     * Test saving the same active key sends nothing.
     */
    public function testKeepsActiveKey(): void
    {
        $this->setLicenseStatus(Status::Valid);
        $this->fakeHttp([Answer::KEY_STATUS => Status::Valid->value]);

        $this->assertSame(self::LICENSE_KEY, $this->settings->sanitizeKey(self::LICENSE_KEY));
        $this->assertCount(0, $this->requests);
    }

    /**
     * Test a replaced key is activated first, then the old one deactivated.
     */
    public function testReplacesKey(): void
    {
        $this->setLicenseStatus(Status::Valid);
        $this->fakeHttp([Answer::KEY_STATUS => Status::Valid->value]);

        $this->assertSame(self::NEW_KEY, $this->settings->sanitizeKey(self::NEW_KEY));
        $this->assertSame(Client::ACTION_ACTIVATE, $this->getAction(0));
        $this->assertSame(Client::ACTION_DEACTIVATE, $this->getAction(1));
        $this->assertSame('Bearer ' . self::LICENSE_KEY, $this->requests[1]['args']['headers']['Authorization']);
        $this->assertSame(self::NEW_KEY, LicenseState::getKey());
    }

    /**
     * Test clearing the key deactivates the old one and forgets the license.
     */
    public function testClearsKey(): void
    {
        $this->setLicenseStatus(Status::Valid);
        $this->fakeHttp([Answer::KEY_STATUS => Status::Deactivated->value]);

        $this->assertSame('', $this->settings->sanitizeKey(''));
        $this->assertSame(Client::ACTION_DEACTIVATE, $this->getAction(0));
        $this->assertSame('', LicenseState::getKey());
    }

    /**
     * Test the old key stays when the store can't be reached.
     */
    public function testKeepsOldKeyWhenUnreachable(): void
    {
        $this->setLicenseStatus(Status::Valid);
        $this->fakeHttp([], 503);

        $this->assertSame(self::LICENSE_KEY, $this->settings->sanitizeKey(self::NEW_KEY));
        $this->assertCount(1, $this->requests);
        $this->assertSame(self::LICENSE_KEY, LicenseState::getKey());
        $this->assertSame(License::ERROR_UNREACHABLE, get_settings_errors(License::SECTION_ID)[0]['code']);
    }

    /**
     * Statuses the store refuses an activation with.
     * @return array<string, array{Status}>
     */
    public static function refusedProvider(): array
    {
        return [
            'expired' => [Status::Expired],
            'disabled' => [Status::Disabled],
            'no activations left' => [Status::NoActivationsLeft],
            'invalid' => [Status::Invalid],
        ];
    }

    /**
     * Test a refused activation saves the status and shows its message.
     */
    #[DataProvider('refusedProvider')]
    public function testRefusedActivation(Status $status): void
    {
        $this->fakeHttp([Answer::KEY_STATUS => $status->value], 403);

        $this->assertSame(self::NEW_KEY, $this->settings->sanitizeKey(self::NEW_KEY));
        $this->assertSame($status, LicenseState::getStatus());
        $this->assertFalse(LicenseState::isValid());
        $errors = get_settings_errors(License::SECTION_ID);
        $this->assertSame($status->value, $errors[0]['code']);
        $this->assertSame(License::getMessage($status), $errors[0]['message']);
    }

    /**
     * Return the action a captured request sent.
     * @param int $index
     * @return string
     */
    private function getAction(int $index): string
    {
        return json_decode($this->requests[$index]['args']['body'], true)[Client::FIELD_ACTION];
    }
}
