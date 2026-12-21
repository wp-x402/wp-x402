<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use JsonException;
use WP_Error;
use WP_Http;
use function array_filter;
use function array_map;
use function array_values;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function wp_remote_retrieve_body;
use function wp_remote_retrieve_response_code;
use const JSON_THROW_ON_ERROR;

/**
 * The store's answer to a license request.
 * @package WpX402\WpX402\License
 */
readonly class Answer
{

    public const string KEY_EXPIRES = 'expires';
    public const string KEY_MESSAGES = 'messages';
    public const string KEY_MESSAGES_ENDED = 'messages_ended';
    public const string KEY_PAID_REQUESTS = 'paid_requests';
    public const string KEY_SITE_COUNT = 'site_count';
    public const string KEY_SITE_LIMIT = 'site_limit';
    public const string KEY_STATUS = 'status';

    /**
     * Answer constructor.
     * @param Status $status
     * @param string|null $expires ISO 8601, or null for a license that never expires.
     * @param int|null $siteLimit
     * @param int|null $siteCount
     * @param PaidRequests|null $paidRequests The month's paid requests, on a valid check.
     * @param Message[] $messages Messages from wp-x402.com, on a valid check that asked for them.
     * @param int[] $messagesEnded IDs of messages the site may have that wp-x402.com ended.
     */
    public function __construct(
        public Status $status,
        public ?string $expires = null,
        public ?int $siteLimit = null,
        public ?int $siteCount = null,
        public ?PaidRequests $paidRequests = null,
        public array $messages = [],
        public array $messagesEnded = [],
    ) {
    }

    /**
     * Read a `wp_remote_*()` response. Returns null when the store couldn't answer (a network error, a server
     * error, or a body without a known status), so a failed request never changes the saved license.
     * @param array<string, mixed>|WP_Error $response
     * @return self|null
     */
    public static function fromResponse(array|WP_Error $response): ?self
    {
        if (
            $response instanceof WP_Error ||
            wp_remote_retrieve_response_code($response) >= WP_Http::INTERNAL_SERVER_ERROR
        ) {
            return null;
        }

        try {
            $body = json_decode(wp_remote_retrieve_body($response), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        $status = is_array($body) && is_string($body[self::KEY_STATUS] ?? null) ?
            Status::tryFrom($body[self::KEY_STATUS]) :
            null;
        if ($status === null) {
            return null;
        }

        return new self(
            $status,
            is_string($body[self::KEY_EXPIRES] ?? null) ? $body[self::KEY_EXPIRES] : null,
            is_int($body[self::KEY_SITE_LIMIT] ?? null) ? $body[self::KEY_SITE_LIMIT] : null,
            is_int($body[self::KEY_SITE_COUNT] ?? null) ? $body[self::KEY_SITE_COUNT] : null,
            PaidRequests::fromArray($body[self::KEY_PAID_REQUESTS] ?? null),
            is_array($body[self::KEY_MESSAGES] ?? null) ?
                array_values(array_filter(array_map(Message::fromArray(...), $body[self::KEY_MESSAGES]))) :
                [],
            is_array($body[self::KEY_MESSAGES_ENDED] ?? null) ?
                array_values(array_filter($body[self::KEY_MESSAGES_ENDED], is_int(...))) :
                []
        );
    }
}
