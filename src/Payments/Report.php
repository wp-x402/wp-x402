<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use DateTimeImmutable;
use DateTimeZone;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Telemetry\EventType;
use function sprintf;

/**
 * What the paywall earned on Mainnet or on Testnet, read from the payments log.
 * @package WpX402\WpX402\Payments
 */
readonly class Report
{

    public const int DAYS = 30;
    public const int WEEK = 7;
    private const int TOP_POSTS = 10;

    /**
     * Report constructor.
     * @param Repository $payments
     * @param string $network Api::NETWORK_MAINNET, or Testnet for anything else.
     * @param DateTimeImmutable $now
     */
    public function __construct(
        private Repository $payments,
        public string $network,
        private DateTimeImmutable $now = new DateTimeImmutable('now', new DateTimeZone(Repository::TIMEZONE))
    ) {
    }

    /**
     * The report's networks, by their CAIP-2 names.
     * @return string[]
     */
    public function getNetworks(): array
    {
        return $this->network === Api::NETWORK_MAINNET ?
            [Mainnet::BASE->value, Mainnet::SOLANA->value] :
            [Testnet::BASE->value, Testnet::SOLANA->value];
    }

    /**
     * The payments and what they add up to in the last days, or ever.
     * @param int|null $days
     * @return array{count: int, amount: int}
     */
    public function getTotals(?int $days = null): array
    {
        return $this->payments->getTotals($this->getNetworks(), $days === null ? null : $this->since($days));
    }

    /**
     * The posts that earned the most in the last 30 days.
     * @return list<array{post_id: int, count: int, amount: int}>
     */
    public function getTopPosts(): array
    {
        return $this->payments->getTopPosts($this->getNetworks(), self::TOP_POSTS, $this->since(self::DAYS));
    }

    /**
     * A page of payments, newest first.
     * @param int $perPage
     * @param int $page From 1.
     * @return Payment[]
     */
    public function getPayments(int $perPage, int $page = 1): array
    {
        return $this->payments->find($this->getNetworks(), $perPage, ($page - 1) * $perPage);
    }

    /**
     * The payments after one, by its ID, and what they add up to.
     * @param int $latest The ID, or 0 for every payment.
     * @return array{latest: int, count: int, amount: int}
     */
    public function getNewer(int $latest): array
    {
        return $this->payments->getNewer($this->getNetworks(), $latest);
    }

    /**
     * How often each event happened in the last 30 days, on every network.
     * @return array<string, int> By EventType value.
     */
    public function getEvents(): array
    {
        $events = [
            EventType::REQUIRED->value => 0,
            EventType::SUCCESS->value => 0,
            EventType::FAILED->value => 0,
        ];
        foreach ($this->payments->getDaily($this->since(self::DAYS)) as $day) {
            foreach ($day as $event => $count) {
                $events[$event] = ($events[$event] ?? 0) + $count;
            }
        }

        return $events;
    }

    /**
     * The start of a period of days that ends now.
     * @param int $days
     * @return DateTimeImmutable
     */
    private function since(int $days): DateTimeImmutable
    {
        return $this->now->modify(sprintf('-%d days', $days));
    }
}
