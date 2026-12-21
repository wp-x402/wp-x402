<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use DateMalformedStringException;
use DateTimeImmutable;
use WpX402\WpX402\Settings\Setting;
use function delete_option;
use function get_option;
use function is_array;
use function is_string;
use function time;
use function update_option;

/**
 * The site's license state: the key, and the store's last answer about it.
 * @package WpX402\WpX402\License
 */
class License
{

    public const string KEY_CHECKED = 'checked';
    public const string KEY_EXPIRES = 'expires';
    public const string KEY_KEY = 'key';
    public const string KEY_PAID_REQUESTS = 'paid_requests';
    public const string KEY_STATUS = 'status';
    public const string OPTION = 'wp_x402_license';

    /**
     * Return the saved license key.
     * @return string
     */
    public static function getKey(): string
    {
        $key = self::get()[self::KEY_KEY] ?? '';

        return is_string($key) ? $key : '';
    }

    /**
     * Return the store's last status for the license, if any.
     * @return Status|null
     */
    public static function getStatus(): ?Status
    {
        $status = self::get()[self::KEY_STATUS] ?? null;

        return is_string($status) ? Status::tryFrom($status) : null;
    }

    /**
     * Return the license's expiry, or null when it never expires or isn't known.
     * @return DateTimeImmutable|null
     */
    public static function getExpires(): ?DateTimeImmutable
    {
        $expires = self::get()[self::KEY_EXPIRES] ?? null;
        if (!is_string($expires) || $expires === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($expires);
        } catch (DateMalformedStringException) {
            return null;
        }
    }

    /**
     * Return the license's paid requests this month, as the store last reported them, if known.
     * @return PaidRequests|null
     */
    public static function getPaidRequests(): ?PaidRequests
    {
        return PaidRequests::fromArray(self::get()[self::KEY_PAID_REQUESTS] ?? null);
    }

    /**
     * Save that payments are paused until a date, as the API answered a payment, until the next check says otherwise.
     * @param string|null $resets ISO 8601.
     */
    public static function savePaused(?string $resets): void
    {
        $option = self::get();
        if ($option === []) {
            return;
        }

        $paidRequests = self::getPaidRequests() ?? new PaidRequests(0);
        $option[self::KEY_PAID_REQUESTS] = $paidRequests->withBlocked($resets)->toArray();
        update_option(self::OPTION, $option);
    }

    /**
     * Is the license valid for this site and not past its expiry?
     * @return bool
     */
    public static function isValid(): bool
    {
        if (self::getKey() === '' || self::getStatus() !== Status::Valid) {
            return false;
        }

        $expires = self::getExpires();

        return $expires === null || $expires->getTimestamp() > time();
    }

    /**
     * Can the site take payments? Testnet is free to try without a license; Mainnet needs a valid one.
     * @return bool
     */
    public static function allowsPayments(): bool
    {
        return !Setting::isMainnet() || self::isValid();
    }

    /**
     * Save a key and the store's answer about it.
     * @param string $key
     * @param Answer $answer
     */
    public static function save(string $key, Answer $answer): void
    {
        update_option(self::OPTION, [
            self::KEY_KEY => $key,
            self::KEY_STATUS => $answer->status->value,
            self::KEY_EXPIRES => $answer->expires,
            self::KEY_PAID_REQUESTS => $answer->paidRequests?->toArray(),
            self::KEY_CHECKED => time(),
        ]);
    }

    /**
     * Forget the license.
     */
    public static function clear(): void
    {
        delete_option(self::OPTION);
    }

    /**
     * Return the saved license state.
     * @return array<string, mixed>
     */
    private static function get(): array
    {
        $option = get_option(self::OPTION, []);

        return is_array($option) ? $option : [];
    }
}
