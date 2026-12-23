<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use DateTimeImmutable;
use DateTimeZone;
use wpdb;
use WpX402\WpX402\Telemetry\EventType;
use function array_fill;
use function array_map;
use function count;
use function implode;
use function max;
use function sprintf;
use function substr;
use const ARRAY_A;

/**
 * Reads and writes the payments log. A write that fails never stops a payment: it returns false.
 * @package WpX402\WpX402\Payments
 */
class Repository
{

    public const string DATE_FORMAT = 'Y-m-d H:i:s';
    public const string DAY_FORMAT = 'Y-m-d';
    public const string KEY_AMOUNT = 'amount';
    public const string KEY_COUNT = 'count';
    public const string KEY_LATEST = 'latest';
    public const string KEY_POST_ID = 'post_id';
    public const string TIMEZONE = 'UTC';
    private const int MAX_NETWORK = 64;
    private const int MAX_PAYER = 64;
    private const int MAX_TRANSACTION = 128;

    /**
     * Repository constructor.
     * @param wpdb $wpdb
     */
    public function __construct(private readonly wpdb $wpdb)
    {
    }

    /**
     * Log a settled payment.
     * @param Payment $payment
     * @return bool
     */
    public function add(Payment $payment): bool
    {
        return (bool)$this->wpdb->insert(
            Schema::getTable(Schema::TABLE_PAYMENTS),
            [
                'post_id' => $payment->postId,
                'amount' => $payment->amount,
                'network' => substr($payment->network, 0, self::MAX_NETWORK),
                'payer' => substr($payment->payer, 0, self::MAX_PAYER),
                'tx_hash' => substr($payment->transaction, 0, self::MAX_TRANSACTION),
                'created' => $payment->created->setTimezone(new DateTimeZone(self::TIMEZONE))->format(
                    self::DATE_FORMAT
                ),
            ],
            ['%d', '%d', '%s', '%s', '%s', '%s']
        );
    }

    /**
     * Add one to today's count of an event. One statement, so requests at the same time all count.
     * @param EventType $event
     * @param DateTimeImmutable|null $now
     * @return bool
     */
    public function count(EventType $event, ?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));

        return (bool)$this->wpdb->query(
            $this->wpdb->prepare(
                'INSERT INTO %i (day, event, total) VALUES (%s, %s, 1) ON DUPLICATE KEY UPDATE total = total + 1',
                Schema::getTable(Schema::TABLE_DAILY),
                $now->format(self::DAY_FORMAT),
                $event->value
            )
        );
    }

    /**
     * The counts from a day on, by day and event.
     * @param DateTimeImmutable $since
     * @return array<string, array<string, int>> Day => event => count.
     */
    public function getDaily(DateTimeImmutable $since): array
    {
        /** @var list<array<string, string>> $rows */
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                'SELECT day, event, total FROM %i WHERE day >= %s ORDER BY day ASC, event ASC',
                Schema::getTable(Schema::TABLE_DAILY),
                $since->format(self::DAY_FORMAT)
            ),
            ARRAY_A
        );

        $daily = [];
        foreach ($rows as $row) {
            $daily[$row['day']][$row['event']] = (int)$row['total'];
        }

        return $daily;
    }

    /**
     * The payments on some networks, newest first.
     * @param string[] $networks
     * @param int $limit
     * @param int $offset
     * @return Payment[]
     */
    public function find(array $networks, int $limit, int $offset = 0): array
    {
        if ($networks === []) {
            return [];
        }

        /** @var list<array<string, string>> $rows */
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                sprintf(
                    'SELECT * FROM %%i WHERE network IN (%s) ORDER BY id DESC LIMIT %%d OFFSET %%d',
                    self::getPlaceholders($networks)
                ),
                Schema::getTable(Schema::TABLE_PAYMENTS),
                ...[...$networks, max(1, $limit), max(0, $offset)]
            ),
            ARRAY_A
        );

        return array_map(self::fromRow(...), $rows);
    }

    /**
     * How many payments there are on some networks and what they add up to, from a date on, or ever.
     * @param string[] $networks
     * @param DateTimeImmutable|null $since
     * @return array{count: int, amount: int}
     */
    public function getTotals(array $networks, ?DateTimeImmutable $since = null): array
    {
        if ($networks === []) {
            return [self::KEY_COUNT => 0, self::KEY_AMOUNT => 0];
        }

        /** @var array<string, string|null>|null $row */
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                sprintf(
                    'SELECT COUNT(*) AS `count`, SUM(amount) AS amount FROM %%i WHERE network IN (%s) ' .
                    'AND created >= %%s',
                    self::getPlaceholders($networks)
                ),
                Schema::getTable(Schema::TABLE_PAYMENTS),
                ...[...$networks, self::getSince($since)]
            ),
            ARRAY_A
        );

        return [
            self::KEY_COUNT => (int)($row[self::KEY_COUNT] ?? 0),
            self::KEY_AMOUNT => (int)($row[self::KEY_AMOUNT] ?? 0),
        ];
    }

    /**
     * How many payments came in on some networks after one, by its ID, what they add up to, and the newest one's ID.
     * @param string[] $networks
     * @param int $latest The ID, or 0 for every payment.
     * @return array{latest: int, count: int, amount: int}
     */
    public function getNewer(array $networks, int $latest): array
    {
        if ($networks === []) {
            return [self::KEY_LATEST => $latest, self::KEY_COUNT => 0, self::KEY_AMOUNT => 0];
        }

        /** @var array<string, string|null>|null $row */
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                sprintf(
                    'SELECT MAX(id) AS latest, COUNT(*) AS `count`, SUM(amount) AS amount FROM %%i ' .
                    'WHERE id > %%d AND network IN (%s)',
                    self::getPlaceholders($networks)
                ),
                Schema::getTable(Schema::TABLE_PAYMENTS),
                ...[$latest, ...$networks]
            ),
            ARRAY_A
        );

        return [
            self::KEY_LATEST => (int)($row[self::KEY_LATEST] ?? $latest),
            self::KEY_COUNT => (int)($row[self::KEY_COUNT] ?? 0),
            self::KEY_AMOUNT => (int)($row[self::KEY_AMOUNT] ?? 0),
        ];
    }

    /**
     * The posts that earned the most on some networks, from a date on, or ever.
     * @param string[] $networks
     * @param int $limit
     * @param DateTimeImmutable|null $since
     * @return list<array{post_id: int, count: int, amount: int}>
     */
    public function getTopPosts(array $networks, int $limit, ?DateTimeImmutable $since = null): array
    {
        if ($networks === []) {
            return [];
        }

        /** @var list<array<string, string>> $rows */
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                sprintf(
                    'SELECT post_id, COUNT(*) AS `count`, SUM(amount) AS amount FROM %%i WHERE network IN (%s) ' .
                    'AND created >= %%s GROUP BY post_id ORDER BY amount DESC, post_id ASC LIMIT %%d',
                    self::getPlaceholders($networks)
                ),
                Schema::getTable(Schema::TABLE_PAYMENTS),
                ...[...$networks, self::getSince($since), max(1, $limit)]
            ),
            ARRAY_A
        );

        return array_map(static fn(array $row): array => [
            self::KEY_POST_ID => (int)$row[self::KEY_POST_ID],
            self::KEY_COUNT => (int)$row[self::KEY_COUNT],
            self::KEY_AMOUNT => (int)$row[self::KEY_AMOUNT],
        ], $rows);
    }

    /**
     * A `%s` for each value.
     * @param string[] $values
     * @return string
     */
    private static function getPlaceholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '%s'));
    }

    /**
     * A date as the table stores it, or one before every payment.
     * @param DateTimeImmutable|null $since
     * @return string
     */
    private static function getSince(?DateTimeImmutable $since): string
    {
        return ($since ?? new DateTimeImmutable('@0'))
            ->setTimezone(new DateTimeZone(self::TIMEZONE))
            ->format(self::DATE_FORMAT);
    }

    /**
     * Build a payment from a row.
     * @param array<string, string> $row
     * @return Payment
     */
    private static function fromRow(array $row): Payment
    {
        return new Payment(
            (int)$row['post_id'],
            (int)$row['amount'],
            $row['network'],
            $row['payer'],
            $row['tx_hash'],
            new DateTimeImmutable($row['created'], new DateTimeZone(self::TIMEZONE)),
            (int)$row['id']
        );
    }
}
