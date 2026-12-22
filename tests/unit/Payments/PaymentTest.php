<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Payments;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Payments\Payment;
use WpX402\WpX402\Tests\TestCase;

/**
 * Class PaymentTest
 * @package WpX402\WpX402\Tests\Payments
 */
#[CoversClass(Payment::class)]
class PaymentTest extends TestCase
{

    /**
     * Network, transaction, explorer URL.
     * @return array<string, array{string, string, string}>
     */
    public static function explorerProvider(): array
    {
        return [
            'Base' => [Mainnet::BASE->value, '0x12', 'https://basescan.org/tx/0x12'],
            'Solana' => [Mainnet::SOLANA->value, '5abc', 'https://solscan.io/tx/5abc'],
            'Base Sepolia' => [Testnet::BASE->value, '0x12', 'https://sepolia.basescan.org/tx/0x12'],
            'Solana Devnet' => [Testnet::SOLANA->value, '5abc', 'https://solscan.io/tx/5abc?cluster=devnet'],
            'not a hash' => [Mainnet::BASE->value, '"><script>', 'https://basescan.org/tx/%22%3E%3Cscript%3E'],
            'no transaction' => [Mainnet::BASE->value, '', ''],
            'another network' => ['eip155:1', '0x12', ''],
        ];
    }

    /**
     * Test getExplorerUrl().
     */
    #[DataProvider('explorerProvider')]
    public function testGetExplorerUrl(string $network, string $transaction, string $expected): void
    {
        $payment = new Payment(1, 10000, $network, '', $transaction, new DateTimeImmutable());
        $this->assertSame($expected, $payment->getExplorerUrl());
    }

    /**
     * Test toUsdc().
     */
    public function testToUsdc(): void
    {
        $this->assertSame(0.01, Payment::toUsdc(10000));
        $this->assertSame(1.5, Payment::toUsdc(1500000));
    }

    /**
     * Test format() shows cents, and smaller amounts in full.
     */
    public function testFormat(): void
    {
        $this->assertSame('0.00 USDC', Payment::format(0));
        $this->assertSame('0.01 USDC', Payment::format(10000));
        $this->assertSame('0.0025 USDC', Payment::format(2500));
        $this->assertSame('1,234.50 USDC', Payment::format(1234500000));
        $this->assertSame('0.000001 USDC', Payment::format(1));
    }
}
