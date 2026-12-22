<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Telemetry;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesFunction;
use Symfony\Component\HttpFoundation\Request;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\Payments\Schema;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Misc;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Telemetry\EventType;
use WpX402\WpX402\Telemetry\Report;
use WpX402\WpX402\Telemetry\Reporter;
use WpX402\WpX402\Tests\TestCase;
use function array_keys;
use function home_url;
use function json_decode;
use function wp_next_scheduled;
use function wp_parse_url;
use const JSON_THROW_ON_ERROR;
use const PHP_URL_HOST;
use const PHP_VERSION;

/**
 * Tests for the daily telemetry report.
 * @package WpX402\WpX402\Tests\Telemetry
 */
#[CoversClass(Report::class)]
#[CoversClass(Reporter::class)]
#[UsesClass(Answer::class)]
#[UsesClass(License::class)]
#[UsesClass(Repository::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ServiceProvider::class)]
#[UsesClass(Setting::class)]
#[UsesFunction('WpX402\WpX402\anonymizer')]
class ReporterTest extends TestCase
{

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        Reporter::unschedule();
        License::clear();
        $this->setStaticRequest(Reporter::class, null);
        parent::tearDown();
    }

    /**
     * Test the report is scheduled only while telemetry is allowed.
     */
    public function testSchedule(): void
    {
        $reporter = new Reporter();
        $this->invoke($reporter, 'schedule');
        $this->assertFalse(wp_next_scheduled(Reporter::HOOK), 'Off by default.');

        $this->setMiscSettings([Misc::TELEMETRY => 'on']);
        $this->invoke($reporter, 'schedule');
        $next = wp_next_scheduled(Reporter::HOOK);
        $this->invoke($reporter, 'schedule');
        $this->assertIsInt($next);
        $this->assertSame($next, wp_next_scheduled(Reporter::HOOK));

        $this->setMiscSettings([Misc::TELEMETRY => 'off']);
        $this->invoke($reporter, 'schedule');
        $this->assertFalse(wp_next_scheduled(Reporter::HOOK));
    }

    /**
     * Test nothing is sent while telemetry is off, even if a report was still scheduled.
     */
    public function testSendNotAllowed(): void
    {
        $this->fakeHttp([]);
        $this->invoke(new Reporter($this->getContainer()), 'send');
        $this->assertCount(0, $this->requests);
    }

    /**
     * Test what's sent, and that nothing in it says which site it's from.
     */
    public function testSend(): void
    {
        $this->setMiscSettings([Misc::TELEMETRY => 'on']);
        $this->setLicenseStatus(Status::Valid);
        $this->setStaticRequest(Reporter::class, new Request(server: ['SERVER_SOFTWARE' => 'nginx/1.27.0']));
        $payments = $this->getPayments();
        $today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $yesterday = $today->modify('-1 day');
        $payments->count(EventType::REQUIRED, $today);
        $payments->count(EventType::REQUIRED, $yesterday);
        $payments->count(EventType::REQUIRED, $today->modify('-30 days'));
        $this->fakeHttp([]);
        $this->invoke(new Reporter($this->getContainer()), 'send');

        $this->assertCount(1, $this->requests);
        ['url' => $url, 'args' => $args] = $this->requests[0];
        $this->assertSame('https://wp-x402.com/api/x402', $url);
        $this->assertFalse($args['blocking']);
        $this->assertMatchesRegularExpression('/^Bearer [0-9a-f-]{32,36}$/', $args['headers']['Authorization']);

        $body = json_decode($args['body'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(
            [
                'wp_x402',
                'plugin',
                'wordpress',
                'php',
                'db_type',
                'db_version',
                'server',
                'network',
                'account',
                'licensed',
                'multisite',
                'days',
            ],
            array_keys($body)
        );
        $this->assertSame(PHP_VERSION, $body['php']);
        $this->assertSame('nginx', $body['server']);
        $this->assertTrue($body['licensed']);
        $this->assertSame([$yesterday->format('Y-m-d') => ['payment_required' => 1]], $body['days']);

        $sent = $args['body'] . $args['user-agent'] . $args['headers']['Authorization'];
        $this->assertStringNotContainsString((string)wp_parse_url(home_url(), PHP_URL_HOST), $sent);
        $this->assertStringNotContainsString(self::LICENSE_KEY, $sent);
    }

    /**
     * SERVER_SOFTWARE, name.
     * @return array<string, array{string, string}>
     */
    public static function serverProvider(): array
    {
        return [
            'Apache' => ['Apache/2.4.62 (Debian)', 'apache'],
            'LiteSpeed' => ['LiteSpeed', 'litespeed'],
            'IIS' => ['Microsoft-IIS/10.0', 'iis'],
            'unknown' => ['PHP 8.4.1 Development Server', ''],
            'none' => ['', ''],
        ];
    }

    /**
     * Test getServer().
     */
    #[DataProvider('serverProvider')]
    public function testGetServer(string $software, string $expected): void
    {
        $this->assertSame($expected, Report::getServer($software));
    }
}
