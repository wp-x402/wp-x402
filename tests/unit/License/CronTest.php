<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\License;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\Client;
use WpX402\WpX402\License\Cron;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Tests\TestCase;
use function wp_next_scheduled;

/**
 * Class CronTest
 * @package WpX402\WpX402\Tests\License
 */
#[CoversClass(Cron::class)]
#[UsesClass(Answer::class)]
#[UsesClass(Client::class)]
#[UsesClass(License::class)]
class CronTest extends TestCase
{

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        Cron::unschedule();
        License::clear();
        parent::tearDown();
    }

    /**
     * Test schedule() adds the daily check once, and unschedule() removes it.
     */
    public function testSchedule(): void
    {
        Cron::unschedule();
        $cron = new Cron();
        $this->invoke($cron, 'schedule');
        $next = wp_next_scheduled(Cron::HOOK);
        $this->invoke($cron, 'schedule');

        $this->assertIsInt($next);
        $this->assertSame($next, wp_next_scheduled(Cron::HOOK));

        Cron::unschedule();
        $this->assertFalse(wp_next_scheduled(Cron::HOOK));
    }

    /**
     * Test check() saves the store's answer.
     */
    public function testCheckSavesAnswer(): void
    {
        $this->setLicenseStatus(Status::Valid);
        $this->fakeHttp([Answer::KEY_STATUS => Status::Expired->value]);
        $this->invoke(new Cron(), 'check');

        $this->assertCount(1, $this->requests);
        $this->assertSame(Status::Expired, License::getStatus());
    }

    /**
     * Test check() keeps the license when the store can't answer.
     */
    public function testCheckKeepsLicenseOnFailure(): void
    {
        $this->setLicenseStatus(Status::Valid);
        $this->fakeHttp([], 503);
        $this->invoke(new Cron(), 'check');

        $this->assertSame(Status::Valid, License::getStatus());
    }

    /**
     * Test check() sends nothing without a key.
     */
    public function testCheckWithoutKey(): void
    {
        $this->fakeHttp([Answer::KEY_STATUS => Status::Valid->value]);
        $this->invoke(new Cron(), 'check');

        $this->assertCount(0, $this->requests);
    }
}
