<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\License;

use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\PaidRequests;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Settings\General;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Tests\TestCase;
use function update_option;

/**
 * Class LicenseTest
 * @package WpX402\WpX402\Tests\License
 */
#[CoversClass(License::class)]
#[UsesClass(Answer::class)]
#[UsesClass(PaidRequests::class)]
#[UsesClass(Setting::class)]
class LicenseTest extends TestCase
{

    private const string KEY = '0123456789abcdef0123456789abcdef';

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        License::clear();
        parent::tearDown();
    }

    /**
     * Test save() and the getters.
     */
    public function testSave(): void
    {
        $expires = (new DateTimeImmutable('+1 year'))->format(DateTimeInterface::ATOM);
        License::save(self::KEY, new Answer(Status::Valid, $expires, 1, 1));

        $this->assertSame(self::KEY, License::getKey());
        $this->assertSame(Status::Valid, License::getStatus());
        $this->assertSame($expires, License::getExpires()?->format(DateTimeInterface::ATOM));
        $this->assertTrue(License::isValid());
    }

    /**
     * Test the paid requests are saved with the answer, and a pause from the API is kept until the next check.
     */
    public function testPaidRequests(): void
    {
        License::savePaused('2027-01-01T00:00:00+00:00');
        $this->assertNull(License::getPaidRequests());

        License::save(self::KEY, new Answer(Status::Valid, null, 1, 1, new PaidRequests(3700, 3000, 3600)));
        $this->assertSame(3700, License::getPaidRequests()?->used);
        $this->assertFalse(License::getPaidRequests()?->blocked);

        License::savePaused('2027-01-01T00:00:00+00:00');
        $paused = License::getPaidRequests();
        $this->assertTrue($paused?->blocked);
        $this->assertSame(3700, $paused?->used);
        $this->assertSame('2027-01-01', $paused?->getResets()?->format('Y-m-d'));
        $this->assertSame(Status::Valid, License::getStatus());

        License::save(self::KEY, new Answer(Status::Valid));
        $this->assertNull(License::getPaidRequests());
    }

    /**
     * Status, expiry, is valid.
     * @return array<string, array{Status, string|null, bool}>
     */
    public static function validProvider(): array
    {
        return [
            'valid, never expires' => [Status::Valid, null, true],
            'valid, future' => [Status::Valid, '+1 day', true],
            'valid, past' => [Status::Valid, '-1 day', false],
            'expired' => [Status::Expired, '-1 day', false],
            'site inactive' => [Status::SiteInactive, '+1 day', false],
            'disabled' => [Status::Disabled, '+1 day', false],
        ];
    }

    /**
     * Test isValid() needs a valid status and an expiry that hasn't passed.
     */
    #[DataProvider('validProvider')]
    public function testIsValid(Status $status, ?string $expires, bool $expected): void
    {
        $date = $expires === null ? null : (new DateTimeImmutable($expires))->format(DateTimeInterface::ATOM);
        License::save(self::KEY, new Answer($status, $date));

        $this->assertSame($expected, License::isValid());
    }

    /**
     * Test an empty or broken option.
     */
    public function testEmpty(): void
    {
        $this->assertSame('', License::getKey());
        $this->assertNull(License::getStatus());
        $this->assertFalse(License::isValid());

        update_option(License::OPTION, 'junk');
        $this->assertSame('', License::getKey());

        update_option(License::OPTION, [License::KEY_EXPIRES => 'not a date']);
        $this->assertNull(License::getExpires());
    }

    /**
     * Test a valid status without a key isn't valid.
     */
    public function testValidWithoutKey(): void
    {
        License::save('', new Answer(Status::Valid));

        $this->assertFalse(License::isValid());
    }

    /**
     * Test allowsPayments(): any site on Testnet, only a valid license on Mainnet.
     */
    public function testAllowsPayments(): void
    {
        $this->assertTrue(License::allowsPayments());

        $this->setGeneralSettings([General::NETWORK => Mainnet::class]);
        $this->assertFalse(License::allowsPayments());

        License::save(self::KEY, new Answer(Status::Valid));
        $this->assertTrue(License::allowsPayments());
    }
}
