<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use DateMalformedStringException;
use DateTimeImmutable;
use function is_array;
use function is_int;
use function is_string;
use function str_starts_with;

/**
 * A message from wp-x402.com to the sites using its licenses (news, a heads-up), as the daily license check brings it
 * to sites whose owner chose to show them.
 * @package WpX402\WpX402\License
 */
readonly class Message
{

    public const string KEY_BODY = 'body';
    public const string KEY_EXPIRES = 'expires';
    public const string KEY_ID = 'id';
    public const string KEY_LEVEL = 'level';
    public const string KEY_TITLE = 'title';
    public const string KEY_URL = 'url';
    public const string LEVEL_INFO = 'info';
    public const string LEVEL_WARNING = 'warning';
    private const string HTTPS = 'https://';

    /**
     * Message constructor.
     * @param int $id
     * @param string $title
     * @param string $body Plain text.
     * @param string $level LEVEL_INFO or LEVEL_WARNING.
     * @param string $url A https:// link to read more, or ''.
     * @param string|null $expires ISO 8601, or null for until it's dismissed.
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $body,
        public string $level = self::LEVEL_INFO,
        public string $url = '',
        public ?string $expires = null
    ) {
    }

    /**
     * Read one message from the store's answer, or null when it isn't one.
     * @param mixed $value
     * @return self|null
     */
    public static function fromArray(mixed $value): ?self
    {
        if (
            !is_array($value) ||
            !is_int($value[self::KEY_ID] ?? null) ||
            !is_string($value[self::KEY_TITLE] ?? null) ||
            !is_string($value[self::KEY_BODY] ?? null)
        ) {
            return null;
        }

        $url = is_string($value[self::KEY_URL] ?? null) ? $value[self::KEY_URL] : '';

        return new self(
            $value[self::KEY_ID],
            $value[self::KEY_TITLE],
            $value[self::KEY_BODY],
            ($value[self::KEY_LEVEL] ?? null) === self::LEVEL_WARNING ? self::LEVEL_WARNING : self::LEVEL_INFO,
            str_starts_with($url, self::HTTPS) ? $url : '',
            is_string($value[self::KEY_EXPIRES] ?? null) ? $value[self::KEY_EXPIRES] : null
        );
    }

    /**
     * Has it expired?
     * @param DateTimeImmutable|null $now
     * @return bool
     */
    public function isExpired(?DateTimeImmutable $now = null): bool
    {
        if ($this->expires === null) {
            return false;
        }

        try {
            return new DateTimeImmutable($this->expires) <= ($now ?? new DateTimeImmutable());
        } catch (DateMalformedStringException) {
            return false;
        }
    }

    /**
     * The message as the site saves it, in the store's keys.
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            self::KEY_ID => $this->id,
            self::KEY_TITLE => $this->title,
            self::KEY_BODY => $this->body,
            self::KEY_LEVEL => $this->level,
            self::KEY_URL => $this->url,
            self::KEY_EXPIRES => $this->expires,
        ];
    }
}
