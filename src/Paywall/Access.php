<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WpX402\WpX402\Settings\Setting;
use function explode;
use function hash_equals;
use function hash_hmac;
use function is_ssl;
use function is_string;
use function sprintf;
use function time;
use function wp_salt;
use const COOKIE_DOMAIN;
use const COOKIEPATH;
use const HOUR_IN_SECONDS;

/**
 * A reader's paid access to a post, kept in a signed cookie for the "Access Duration" setting.
 * The cookie holds its expiry and an HMAC of the post ID and expiry, so it can't be moved to another post,
 * extended, or forged without the site's salts.
 * @package WpX402\WpX402\Paywall
 */
class Access
{

    public const string ALGORITHM = 'sha256';
    public const string COOKIE = 'wp_x402_access_%d';
    public const string SEPARATOR = '.';

    /**
     * Add the access cookie for a post to a response, unless the access duration is 0.
     * @param int $post_id
     * @param Response $response
     */
    public static function grant(int $post_id, Response $response): void
    {
        $hours = Setting::getAccessHours();
        if ($hours === 0) {
            return;
        }

        $expires = time() + ($hours * HOUR_IN_SECONDS);
        $response->headers->setCookie(
            Cookie::create(
                self::getCookieName($post_id),
                self::getValue($post_id, $expires),
                $expires,
                COOKIEPATH,
                COOKIE_DOMAIN ?: null,
                is_ssl(),
                true,
                false,
                Cookie::SAMESITE_LAX
            )
        );
    }

    /**
     * Does the request carry unexpired access to the post?
     * @param int $post_id
     * @param Request|null $request
     * @return bool
     */
    public static function has(int $post_id, ?Request $request): bool
    {
        // Read the raw cookies: InputBag::get() throws on an array value, like `name[]=x`.
        $value = $request?->cookies->all()[self::getCookieName($post_id)] ?? null;
        if (!is_string($value) || $value === '') {
            return false;
        }

        [$expires] = explode(self::SEPARATOR, $value, 2);
        $expires = (int)$expires;

        return $expires > time() && hash_equals(self::getValue($post_id, $expires), $value);
    }

    /**
     * Return the access cookie's name for a post.
     * @param int $post_id
     * @return string
     */
    public static function getCookieName(int $post_id): string
    {
        return sprintf(self::COOKIE, $post_id);
    }

    /**
     * Return the signed cookie value: the expiry, and an HMAC of the post ID and expiry.
     * @param int $post_id
     * @param int $expires Unix timestamp.
     * @return string
     */
    public static function getValue(int $post_id, int $expires): string
    {
        $signature = hash_hmac(self::ALGORITHM, sprintf('%d|%d', $post_id, $expires), wp_salt('auth'));

        return $expires . self::SEPARATOR . $signature;
    }
}
