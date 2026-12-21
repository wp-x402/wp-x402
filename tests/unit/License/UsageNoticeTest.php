<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\License;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\PaidRequests;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\License\UsageNotice;
use WpX402\WpX402\Tests\TestCase;
use function has_action;
use function ob_get_clean;
use function ob_start;
use function wp_set_current_user;

/**
 * Class UsageNoticeTest
 * @package WpX402\WpX402\Tests\License
 */
#[CoversClass(UsageNotice::class)]
#[CoversClass(PaidRequests::class)]
#[UsesClass(Answer::class)]
#[UsesClass(License::class)]
class UsageNoticeTest extends TestCase
{

    private const string KEY = '0123456789abcdef0123456789abcdef';
    private const string RESETS = '2027-01-01T00:00:00+00:00';

    /**
     * Setup: an administrator.
     */
    public function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        License::clear();
        wp_set_current_user(0);
        parent::tearDown();
    }

    /**
     * Test the month's usage, with and without a limit.
     */
    public function testDescribe(): void
    {
        $this->assertStringStartsWith(
            '1,240 of 3,300 paid requests this month (37%). The count resets on',
            UsageNotice::describe(new PaidRequests(1240, 3300, 3960, false, 66, self::RESETS))
        );
        $this->assertSame(
            '12 paid requests this month, with no limit.',
            UsageNotice::describe(new PaidRequests(12))
        );
        $this->assertNull(new PaidRequests(12)->getPercent());
        $this->assertSame(PaidRequests::PERCENT, new PaidRequests(0, 0)->getPercent());
        $paused = new PaidRequests(3700, 3000, 3600, true, null, self::RESETS);
        $this->assertTrue($paused->isBlocked(new DateTimeImmutable('2026-12-31')));
        $this->assertFalse($paused->isBlocked(new DateTimeImmutable('2027-01-02')));
        $this->assertNull(new PaidRequests(12, 10, null, false, null, 'not a date')->getResets());
    }

    /**
     * Test nothing shows below the limit, a note from the limit, and a warning once payments pause.
     */
    public function testRender(): void
    {
        $notice = new UsageNotice();
        $notice->addHooks();
        $this->assertNotFalse(has_action('admin_notices'));

        $this->assertSame('', $this->render($notice));

        License::save(self::KEY, new Answer(Status::Valid, null, 1, 1, new PaidRequests(100, 3000, 3600)));
        $this->assertSame('', $this->render($notice));

        License::save(self::KEY, new Answer(Status::Valid, null, 1, 1, new PaidRequests(3100, 3000, 3600)));
        $html = $this->render($notice);
        $this->assertStringContainsString('notice-info', $html);
        $this->assertStringContainsString('up to 3,600', $html);
        $this->assertStringContainsString(UsageNotice::ACCOUNT_URL, $html);

        License::savePaused('2099-01-01T00:00:00+00:00');
        $html = $this->render($notice);
        $this->assertStringContainsString('notice-warning', $html);
        $this->assertStringContainsString('payments are paused on this site', $html);

        wp_set_current_user(0);
        $this->assertSame('', $this->render($notice));
    }

    /**
     * Render the notice.
     * @param UsageNotice $notice
     * @return string
     */
    private function render(UsageNotice $notice): string
    {
        ob_start();
        $this->invoke($notice, 'render');

        return (string)ob_get_clean();
    }
}
