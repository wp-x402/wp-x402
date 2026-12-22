<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use TheFrosty\WpUtilities\Api\TransientsTrait;
use WP_Error;
use WP_Http;
use function delete_transient;
use function hash;
use function in_array;
use function is_wp_error;
use function wp_remote_retrieve_response_code;
use const DAY_IN_SECONDS;

/**
 * Payments that were sent to the blockchain and hadn't confirmed when the site stopped waiting. The payer may have
 * paid, so they send the same payment again to ask for its outcome, and never a new one. Verifying it again would
 * refuse it, since a payment can be used once, so a remembered one goes straight to settling: that checks the first
 * transfer.
 * @package WpX402\WpX402\Paywall
 */
class PendingPayments
{

    use TransientsTrait;

    public const string ALGORITHM = 'sha256';
    public const string KEY_PREFIX = 'wp_x402_pending_';

    /**
     * The facilitator's reason for a payment that was already used. For a remembered one, that isn't a failure.
     */
    public const string REASON_REPLAYED = 'invalid_payload';

    /**
     * The facilitator's reasons that mean it sent the transfer, and didn't see it confirm in time.
     */
    public const array REASONS_PENDING = [
        'settlement_pending',
        'settle_exact_evm_transaction_confirmation_timed_out',
        'settle_exact_node_failure',
        'settle_exact_svm_transaction_confirmation_timed_out',
    ];

    /**
     * Does a settlement's answer leave its outcome open? No answer, or a server error that isn't the API's JSON, does
     * too: the request may have arrived. A remembered payment stays open until the facilitator gives a reason.
     * @param array<mixed>|WP_Error $response A `wp_remote_*()` response.
     * @param array<mixed> $body The response's decoded JSON, or an empty array.
     * @param bool $remembered Is the payment a remembered one?
     * @return bool
     */
    public static function isPending(array|WP_Error $response, array $body, bool $remembered): bool
    {
        if (is_wp_error($response)) {
            return true;
        }
        if ($body === [] && (int)wp_remote_retrieve_response_code($response) >= WP_Http::INTERNAL_SERVER_ERROR) {
            return true;
        }

        $reason = $body['errorReason'] ?? null;
        if ($remembered && ($reason === null || $reason === self::REASON_REPLAYED)) {
            return true;
        }

        return in_array($reason, self::REASONS_PENDING, true);
    }

    /**
     * Remember a payment for a post.
     * @param string $signature
     * @param int $postId
     */
    public function add(string $signature, int $postId): void
    {
        $this->setTransient($this->getKey($signature), $postId, DAY_IN_SECONDS);
    }

    /**
     * Is a payment for a post remembered?
     * @param string $signature
     * @param int $postId
     * @return bool
     */
    public function has(string $signature, int $postId): bool
    {
        return (int)$this->getTransient($this->getKey($signature)) === $postId;
    }

    /**
     * Forget a payment, once its outcome is known.
     * @param string $signature
     */
    public function remove(string $signature): void
    {
        delete_transient($this->getKey($signature));
    }

    /**
     * The payment's transient. The payment itself isn't kept.
     * @param string $signature
     * @return string
     */
    private function getKey(string $signature): string
    {
        return self::KEY_PREFIX . hash(self::ALGORITHM, $signature);
    }
}
