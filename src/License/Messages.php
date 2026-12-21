<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use DateTimeImmutable;
use function array_filter;
use function array_map;
use function array_slice;
use function array_values;
use function delete_option;
use function get_option;
use function in_array;
use function is_array;
use function is_int;
use function max;
use function update_option;
use function usort;

/**
 * The messages from wp-x402.com this site has, and which an administrator dismissed. The newest ID goes with the
 * next license check, so the store sends only newer ones.
 * @package WpX402\WpX402\License
 */
class Messages
{

    public const string KEY_DISMISSED = 'dismissed';
    public const string KEY_LAST = 'last';
    public const string KEY_MESSAGES = 'messages';
    public const int MAX = 20;
    public const string OPTION = 'wp_x402_messages';

    /**
     * The ID of the newest message the site has had, or 0.
     * @return int
     */
    public static function getLastId(): int
    {
        $last = self::get()[self::KEY_LAST] ?? 0;

        return is_int($last) ? $last : 0;
    }

    /**
     * Add the messages a check brought, keeping the newest MAX, and drop those wp-x402.com ended.
     * @param Message[] $messages
     * @param int[] $ended IDs of ended messages.
     */
    public static function add(array $messages, array $ended = []): void
    {
        if ($messages === [] && $ended === []) {
            return;
        }

        $option = self::get();
        $known = [];
        foreach ([...self::all(), ...$messages] as $message) {
            $known[$message->id] = $message;
        }
        foreach ($ended as $id) {
            unset($known[$id]);
        }
        usort($known, static fn(Message $a, Message $b): int => $b->id <=> $a->id);
        $kept = array_slice($known, 0, self::MAX);
        $ids = array_map(static fn(Message $message): int => $message->id, $kept);

        $option[self::KEY_MESSAGES] = array_map(static fn(Message $message): array => $message->toArray(), $kept);
        $option[self::KEY_LAST] = max([
            self::getLastId(),
            ...$ids,
            ...array_map(static fn(Message $message): int => $message->id, $messages),
        ]);
        $option[self::KEY_DISMISSED] = array_values(
            array_filter(self::getDismissed(), static fn(int $id): bool => in_array($id, $ids, true))
        );
        update_option(self::OPTION, $option, false);
    }

    /**
     * The messages to show: not dismissed and not expired, newest first.
     * @param DateTimeImmutable|null $now
     * @return Message[]
     */
    public static function toShow(?DateTimeImmutable $now = null): array
    {
        $dismissed = self::getDismissed();

        return array_values(array_filter(
            self::all(),
            static fn(Message $message): bool => !in_array($message->id, $dismissed, true) &&
                !$message->isExpired($now)
        ));
    }

    /**
     * The messages that haven't expired, dismissed or not, newest first: the plugin's settings page always shows them.
     * @param DateTimeImmutable|null $now
     * @return Message[]
     */
    public static function current(?DateTimeImmutable $now = null): array
    {
        return array_values(array_filter(self::all(), static fn(Message $message): bool => !$message->isExpired($now)));
    }

    /**
     * Dismiss a message on this site.
     * @param int $id
     * @return bool Whether it was a message the site has.
     */
    public static function dismiss(int $id): bool
    {
        $ids = array_map(static fn(Message $message): int => $message->id, self::all());
        if (!in_array($id, $ids, true)) {
            return false;
        }

        $option = self::get();
        $option[self::KEY_DISMISSED] = array_values([...self::getDismissed(), $id]);
        update_option(self::OPTION, $option, false);

        return true;
    }

    /**
     * Forget the messages (when the owner stops showing them).
     */
    public static function clear(): void
    {
        delete_option(self::OPTION);
    }

    /**
     * Every saved message, newest first.
     * @return Message[]
     */
    private static function all(): array
    {
        $saved = self::get()[self::KEY_MESSAGES] ?? [];

        return is_array($saved) ? array_values(array_filter(array_map(Message::fromArray(...), $saved))) : [];
    }

    /**
     * The dismissed IDs.
     * @return int[]
     */
    private static function getDismissed(): array
    {
        $dismissed = self::get()[self::KEY_DISMISSED] ?? [];

        return is_array($dismissed) ? array_values(array_filter($dismissed, is_int(...))) : [];
    }

    /**
     * The saved option.
     * @return array<string, mixed>
     */
    private static function get(): array
    {
        $option = get_option(self::OPTION, []);

        return is_array($option) ? $option : [];
    }
}
