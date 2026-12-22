<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use DateTimeImmutable;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Settings\Setting;
use function __;
use function max;
use function number_format_i18n;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function strlen;

/**
 * A payment that settled on this site: what the payer and the site can both see on the blockchain.
 * @package WpX402\WpX402\Payments
 */
readonly class Payment
{

    private const int MIN_DECIMALS = 2;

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
     * Atomic units as people read them, such as "1,234.50 USDC": cents, and more decimals only when they're used.
     * @param int $amount
     * @return string
     */
    public static function format(int $amount): string
    {
        $decimals = max(
            self::MIN_DECIMALS,
            strlen(rtrim(sprintf('%06d', $amount % (10 ** Setting::USDC_DECIMALS)), '0'))
        );

        /* translators: %s: An amount of USDC. */
        return sprintf(__('%s USDC', 'wp-x402'), number_format_i18n(self::toUsdc($amount), $decimals));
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
