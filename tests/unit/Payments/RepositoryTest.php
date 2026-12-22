<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Payments;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Payments\Payment;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\Payments\Schema;
use WpX402\WpX402\Telemetry\EventType;
use WpX402\WpX402\Tests\TestCase;
use function array_column;
use function array_map;
use function delete_option;
use function get_option;

/**
 * Class RepositoryTest
 * @package WpX402\WpX402\Tests\Payments
 */
#[CoversClass(Payment::class)]
#[CoversClass(Repository::class)]
#[CoversClass(Schema::class)]
class RepositoryTest extends TestCase
{

    /**
     * Test the tables are installed when they're missing, once.
     */
    public function testMaybeInstall(): void
    {
        delete_option(Schema::OPTION);
        $this->invoke(new Schema(), 'maybeInstall');
        $this->assertSame(Schema::VERSION, get_option(Schema::OPTION));

        $this->invoke(new Schema(), 'maybeInstall');
        $this->assertSame(Schema::VERSION, get_option(Schema::OPTION));
    }

    /**
     * Test payments are logged and read back, newest first, a network at a time.
     */
    public function testFind(): void
    {
        $payments = $this->getPayments();
        $created = new DateTimeImmutable('2026-06-01 02:00:00', new DateTimeZone('Europe/Paris'));
        $this->assertTrue($payments->add($this->payment(1, 10000, Testnet::BASE->value, $created)));
        $this->assertTrue($payments->add($this->payment(2, 20000, Mainnet::BASE->value, $created)));
        $this->assertTrue($payments->add($this->payment(3, 30000, Mainnet::SOLANA->value, $created)));

        $mainnet = [Mainnet::BASE->value, Mainnet::SOLANA->value];
        $found = $payments->find($mainnet, 10);
        $this->assertSame([3, 2], array_column($found, 'postId'));
        $this->assertSame('2026-06-01 00:00:00', $found[1]->created->format(Repository::DATE_FORMAT), 'Kept in UTC.');
        $this->assertSame('0xpayer', $found[1]->payer);
        $this->assertSame('0xhash', $found[1]->transaction);
        $this->assertGreaterThan(0, $found[1]->id);
        $this->assertSame([2], array_map(
            static fn(Payment $payment): int => $payment->postId,
            $payments->find($mainnet, 1, 1)
        ));
        $this->assertSame([], $payments->find([], 10));
    }

    /**
     * Test the totals and the posts that earned the most.
     */
    public function testTotals(): void
    {
        $payments = $this->getPayments();
        $old = new DateTimeImmutable('2026-01-01');
        $new = new DateTimeImmutable('2026-06-01');
        $network = Testnet::BASE->value;
        $payments->add($this->payment(1, 10000, $network, $old));
        $payments->add($this->payment(1, 10000, $network, $new));
        $payments->add($this->payment(2, 50000, $network, $new));

        $this->assertSame(['count' => 3, 'amount' => 70000], $payments->getTotals([$network]));
        $this->assertSame(['count' => 2, 'amount' => 60000], $payments->getTotals([$network], $new));
        $this->assertSame(['count' => 0, 'amount' => 0], $payments->getTotals([Mainnet::BASE->value]));
        $this->assertSame(['count' => 0, 'amount' => 0], $payments->getTotals([]));
        $this->assertSame(
            [
                ['post_id' => 2, 'count' => 1, 'amount' => 50000],
                ['post_id' => 1, 'count' => 2, 'amount' => 20000],
            ],
            $payments->getTopPosts([$network], 5)
        );
        $this->assertCount(1, $payments->getTopPosts([$network], 1, $new));
        $this->assertSame([], $payments->getTopPosts([], 5));
    }

    /**
     * Test what came in after a payment, a network at a time.
     */
    public function testGetNewer(): void
    {
        $payments = $this->getPayments();
        $now = new DateTimeImmutable();
        $network = Testnet::BASE->value;
        $none = ['latest' => 0, 'count' => 0, 'amount' => 0];
        $this->assertSame($none, $payments->getNewer([$network], 0));
        $this->assertSame($none, $payments->getNewer([], 0));

        $payments->add($this->payment(1, 10000, $network, $now));
        $first = $payments->find([$network], 1)[0]->id;
        $this->assertSame(['latest' => $first, 'count' => 1, 'amount' => 10000], $payments->getNewer([$network], 0));

        $payments->add($this->payment(1, 20000, $network, $now));
        $payments->add($this->payment(2, 30000, $network, $now));
        $newest = $payments->find([$network], 1)[0]->id;
        $payments->add($this->payment(2, 40000, Mainnet::BASE->value, $now));
        $this->assertSame(
            ['latest' => $newest, 'count' => 2, 'amount' => 50000],
            $payments->getNewer([$network], $first)
        );
        $this->assertSame(
            ['latest' => $newest, 'count' => 0, 'amount' => 0],
            $payments->getNewer([$network], $newest)
        );
    }

    /**
     * Test events are counted by day.
     */
    public function testCount(): void
    {
        $payments = $this->getPayments();
        $first = new DateTimeImmutable('2026-06-01', new DateTimeZone('UTC'));
        $second = $first->modify('+1 day');
        $payments->count(EventType::REQUIRED, $first);
        $payments->count(EventType::REQUIRED, $second);
        $payments->count(EventType::REQUIRED, $second);
        $payments->count(EventType::SUCCESS, $second);

        $this->assertSame(
            ['2026-06-02' => ['payment_required' => 2, 'payment_success' => 1]],
            $payments->getDaily($second)
        );
        $this->assertCount(2, $payments->getDaily($first));
    }

    /**
     * A payment.
     * @param int $postId
     * @param int $amount
     * @param string $network
     * @param DateTimeImmutable $created
     * @return Payment
     */
    private function payment(int $postId, int $amount, string $network, DateTimeImmutable $created): Payment
    {
        return new Payment($postId, $amount, $network, '0xpayer', '0xhash', $created);
    }
}
