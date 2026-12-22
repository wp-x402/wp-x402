<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use DateTimeImmutable;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Settings\Setting;
use function rawurlencode;
use function sprintf;

/**
 * A payment that settled on this site: what the payer and the site can both see on the blockchain.
 * @package WpX402\WpX402\Payments
 */
readonly class Payment
{

    /**
     * Payment constructor.
     * @param int $postId
     * @param int $amount In the asset's atomic units (USDC has 6 decimals).
     * @param string $network A CAIP-2 network, such as eip155:8453.
     * @param string $payer The wallet that paid, or ''.
     * @param string $transaction The transaction's hash, or ''.
     * @param DateTimeImmutable $created In UTC.
     * @param int $id
     */
    public function __construct(
        public int $postId,
        public int $amount,
        public string $network,
        public string $payer,
        public string $transaction,
        public DateTimeImmutable $created,
        public int $id = 0
    ) {
    }

    /**
     * Atomic units as USDC.
     * @param int $amount
     * @return float
     */
    public static function toUsdc(int $amount): float
    {
        return $amount / (10 ** Setting::USDC_DECIMALS);
    }

    /**
     * The transaction's page on the network's block explorer, or '' for a network without one here.
     * @return string
     */
    public function getExplorerUrl(): string
    {
        if ($this->transaction === '') {
            return '';
        }

        $format = match ($this->network) {
            Mainnet::BASE->value => 'https://basescan.org/tx/%s',
            Mainnet::SOLANA->value => 'https://solscan.io/tx/%s',
            Testnet::BASE->value => 'https://sepolia.basescan.org/tx/%s',
            Testnet::SOLANA->value => 'https://solscan.io/tx/%s?cluster=devnet',
            default => '',
        };

        return $format === '' ? '' : sprintf($format, rawurlencode($this->transaction));
    }
}
