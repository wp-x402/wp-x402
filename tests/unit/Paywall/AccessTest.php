<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Paywall;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WpX402\WpX402\Paywall\Access;
use WpX402\WpX402\Paywall\PaywallInterface;
use WpX402\WpX402\Settings\General;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Tests\TestCase;
use function strstr;
use function time;
use const HOUR_IN_SECONDS;

/**
 * Class AccessTest
 * @package WpX402\WpX402\Tests\Paywall
 */
#[CoversClass(Access::class)]
#[UsesClass(Setting::class)]
class AccessTest extends TestCase
{

    private const int OTHER_POST_ID = 43;
    private const int POST_ID = 42;

    /**
     * Cookie value, has access.
     * @return array<string, array{mixed, bool}>
     */
    public static function hasProvider(): array
    {
        $expires = time() + HOUR_IN_SECONDS;
        $valid = Access::getValue(self::POST_ID, $expires);

        return [
            'valid' => [$valid, true],
            'expired' => [Access::getValue(self::POST_ID, time() - 1), false],
            'other post' => [Access::getValue(self::OTHER_POST_ID, $expires), false],
            'extended' => [($expires + HOUR_IN_SECONDS) . strstr($valid, Access::SEPARATOR), false],
            'forged' => [$expires . Access::SEPARATOR . 'not-a-signature', false],
            'empty' => ['', false],
            'array' => [['x'], false],
        ];
    }

    /**
     * Test has() accepts only an unexpired cookie signed for the post.
     */
    #[DataProvider('hasProvider')]
    public function testHas(mixed $value, bool $expected): void
    {
        $request = new Request(cookies: [Access::getCookieName(self::POST_ID) => $value]);
        $this->assertSame($expected, Access::has(self::POST_ID, $request));
    }

    /**
     * Test has() without a request or cookie.
     */
    public function testHasWithoutCookie(): void
    {
        $this->assertFalse(Access::has(self::POST_ID, null));
        $this->assertFalse(Access::has(self::POST_ID, new Request()));
    }

    /**
     * Test grant() sets an HttpOnly cookie for the access duration, which has() accepts.
     */
    public function testGrant(): void
    {
        $response = new Response();
        Access::grant(self::POST_ID, $response);

        $cookies = $response->headers->getCookies();
        $this->assertCount(1, $cookies);
        $cookie = $cookies[0];
        $this->assertSame(Access::getCookieName(self::POST_ID), $cookie->getName());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(time() + (PaywallInterface::DEFAULT_ACCESS_HOURS * HOUR_IN_SECONDS), $cookie->getExpiresTime(), 5);

        $request = new Request(cookies: [$cookie->getName() => $cookie->getValue()]);
        $this->assertTrue(Access::has(self::POST_ID, $request));
    }

    /**
     * Test grant() sets no cookie when every view is paid for.
     */
    public function testGrantWithoutAccessDuration(): void
    {
        $this->setGeneralSettings([General::ACCESS_HOURS => '0']);
        $response = new Response();
        Access::grant(self::POST_ID, $response);

        $this->assertCount(0, $response->headers->getCookies());
    }
}
