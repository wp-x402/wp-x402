<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use DateMalformedStringException;
use DateTimeImmutable;
use function intdiv;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;

/**
 * The license's paid requests this month, as the store last reported them: how many were made (every site of the
 * license together), the limit, where payments pause (120% of it), and when the count resets.
 * @package WpX402\WpX402\License
 */
readonly class PaidRequests
{

    public const string KEY_BLOCKED = 'blocked';
    public const string KEY_BLOCKED_AT = 'blocked_at';
    public const string KEY_BURST_LIMIT = 'burst_limit';
    public const string KEY_LIMIT = 'limit';
    public const string KEY_RESETS = 'resets';
    public const string KEY_USED = 'used';
    public const int PERCENT = 100;

    /**
     * PaidRequests constructor.
     * @param int $used
     * @param int|null $limit Null for no limit.
     * @param int|null $blockedAt
     * @param bool $blocked Whether payments are paused until the count resets.
     * @param int|null $burstLimit API calls a minute.
     * @param string|null $resets ISO 8601.
     */
    public function __construct(
        public int $used,
        public ?int $limit = null,
        public ?int $blockedAt = null,
        public bool $blocked = false,
        public ?int $burstLimit = null,
        public ?string $resets = null
    ) {
    }

    /**
     * Read the store's `paid_requests`, or null when it isn't there or has no count.
     * @param mixed $value
     * @return self|null
     */
    public static function fromArray(mixed $value): ?self
    {
        if (!is_array($value) || !is_int($value[self::KEY_USED] ?? null)) {
            return null;
        }

        return new self(
            $value[self::KEY_USED],
            is_int($value[self::KEY_LIMIT] ?? null) ? $value[self::KEY_LIMIT] : null,
            is_int($value[self::KEY_BLOCKED_AT] ?? null) ? $value[self::KEY_BLOCKED_AT] : null,
            is_bool($value[self::KEY_BLOCKED] ?? null) && $value[self::KEY_BLOCKED],
            is_int($value[self::KEY_BURST_LIMIT] ?? null) ? $value[self::KEY_BURST_LIMIT] : null,
            is_string($value[self::KEY_RESETS] ?? null) ? $value[self::KEY_RESETS] : null
        );
    }

    /**
     * The same count, with payments paused until a date (from the API's 429).
     * @param string|null $resets ISO 8601, or null to keep the known date.
     * @return self
     */
    public function withBlocked(?string $resets): self
    {
        return new self($this->used, $this->limit, $this->blockedAt, true, $this->burstLimit, $resets ?? $this->resets);
    }

    /**
     * The share of the limit used, rounded down, or null without a limit. A limit of 0 is all used.
     * @return int|null
     */
    public function getPercent(): ?int
    {
        return match (true) {
            $this->limit === null => null,
            $this->limit <= 0 => self::PERCENT,
            default => intdiv($this->used * self::PERCENT, $this->limit),
        };
    }

    /**
     * Are payments paused now? A pause ends when the count resets, even before the next check says so.
     * @param DateTimeImmutable|null $now
     * @return bool
     */
    public function isBlocked(?DateTimeImmutable $now = null): bool
    {
        $resets = $this->getResets();

        return $this->blocked && ($resets === null || $resets > ($now ?? new DateTimeImmutable()));
    }

    /**
     * Whether the limit is reached (payments keep working up to blocked_at).
     * @return bool
     */
    public function isAtLimit(): bool
    {
        return $this->limit !== null && $this->used >= $this->limit;
    }

    /**
     * When the count resets, or null when it isn't known.
     * @return DateTimeImmutable|null
     */
    public function getResets(): ?DateTimeImmutable
    {
        if ($this->resets === null || $this->resets === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($this->resets);
        } catch (DateMalformedStringException) {
            return null;
        }
    }

    /**
     * The count as the site saves it, in the store's keys.
     * @return array<string, int|bool|string|null>
     */
    public function toArray(): array
    {
        return [
            self::KEY_USED => $this->used,
            self::KEY_LIMIT => $this->limit,
            self::KEY_BLOCKED_AT => $this->blockedAt,
            self::KEY_BLOCKED => $this->blocked,
            self::KEY_BURST_LIMIT => $this->burstLimit,
            self::KEY_RESETS => $this->resets,
        ];
    }
}
