<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use WP_Error;
use WP_Http;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\Api\Bots;
use WpX402\WpX402\License\License;
use WpX402\WpX402\Models\PaymentRequired;
use WpX402\WpX402\Payments\Payment;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Telemetry\EventType;
use function array_keys;
use function base64_encode;
use function esc_html__;
use function get_permalink;
use function get_post;
use function get_the_date;
use function get_the_ID;
use function get_the_title;
use function ignore_user_abort;
use function is_array;
use function is_attachment;
use function is_singular;
use function is_string;
use function is_wp_error;
use function json_decode;
use function json_encode;
use function max;
use function sanitize_text_field;
use function sprintf;
use function status_header;
use function strip_tags;
use function stripos;
use function strtotime;
use function TheFrosty\WpUtilities\exitOrThrow;
use function time;
use function wp_remote_retrieve_body;
use function wp_remote_retrieve_response_code;
use function WpX402\WpX402\setHeader;
use const JSON_THROW_ON_ERROR;

/**
 * Class ForBots
 * @package WpX402\WpX402\Paywall
 */
class ForBots extends AbstractPaywall
{

    public const string HEADER_RETRY_AFTER = 'Retry-After';
    public const string KEY_RESETS = 'resets';
    public const string KEY_RETRY_AFTER = 'retry_after';

    /**
     * Seconds until a payer should ask about a payment that hasn't confirmed.
     */
    public const int PENDING_RETRY = 5;

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('template_redirect', [$this, 'templateRedirect']);
    }

    /**
     * Did the facilitator say the payment is valid? Only a 200 with `isValid: true` counts.
     * @param array<mixed> $response A `wp_remote_*()` response.
     * @return bool
     */
    protected static function isPaymentValid(array $response): bool
    {
        return wp_remote_retrieve_response_code($response) === WP_Http::OK &&
            (self::getJsonBody($response)['isValid'] ?? false) === true;
    }

    /**
     * Did the facilitator settle the payment? Only a 200 with `success: true` counts.
     * @param array<mixed> $response A `wp_remote_*()` response.
     * @return bool
     */
    protected static function isSettled(array $response): bool
    {
        return wp_remote_retrieve_response_code($response) === WP_Http::OK &&
            (self::getJsonBody($response)['success'] ?? false) === true;
    }

    /**
     * Decode a `wp_remote_*()` response's JSON body.
     * @param array<mixed> $response
     * @return array<mixed> The decoded object, or an empty array when the body isn't a JSON object.
     */
    protected static function getJsonBody(array $response): array
    {
        try {
            $body = json_decode(wp_remote_retrieve_body($response), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($body) ? $body : [];
    }

    /**
     * Redirect based on current template conditions.
     * @throws \JsonException
     * @throws \TheFrosty\WpUtilities\Exceptions\TerminationException
     * @throws \Exception
     */
    protected function templateRedirect(): void
    {
        if (is_admin() || (!is_singular() || is_attachment())) {
            return;
        }

        if (!$this->isX402Client()) {
            return;
        }

        // 1. Validate the wallet.
        $wallet = Setting::getWallet();
        $validator = $this->getContainer()?->get(ServiceProvider::WALLET_ADDRESS_VALIDATOR);
        if (!Api::isValidWallet($validator, $wallet)) {
            setHeader(__('Error: Invalid Wallet Address', 'wp-x402'));
            return; // @TODO we should look into doing something if a wallet is invalid
        }

        // 2. Validate paywall enabled for object or category.
        if (!Paywall::isPaywalled(get_the_ID())) {
            setHeader(__('Notice: Paywall Disabled for Object or Excluded by Category', 'wp-x402'));
            return;
        }

        // 3. Validate the license: Testnet needs none, Mainnet a valid one.
        if (!License::allowsPayments()) {
            // @TODO: Add logging or temp transient storage for admin notice.
            setHeader(__('Error: Invalid or Expired License', 'wp-x402'));
            return;
        }

        $payment_required = $this->getPaymentRequired((string)get_permalink());

        // 4. Check for Payment Header.
        $paymentSignature = $this->getPaymentSignature();

        // Scenario A: No Payment Hash -> Return 402 Offer.
        if (!$paymentSignature) {
            status_header(WP_Http::PAYMENT_REQUIRED);

            $this->sendJsonResponse(
                [PaymentRequired::ERROR => Entitlement::PAYMENT_REQUIRED->label()],
                WP_Http::PAYMENT_REQUIRED,
                [
                    Api::HEADER_PAYMENT_REQUIRED => base64_encode(
                        json_encode($payment_required->toArray(), JSON_THROW_ON_ERROR)
                    ),
                ]
            );
            $this->getPayments()?->count(EventType::REQUIRED);
            exitOrThrow();
        }

        // Scenario B: Verify Payment Hash, unless it's one that was verified and is still settling.
        $post_id = (int)get_the_ID();
        $pending = new PendingPayments();
        $remembered = $pending->has($paymentSignature, $post_id);
        $response = $remembered ?
            [] :
            $this->facilitate(Api::ACTION_VERIFY, $payment_required, $paymentSignature);

        if (is_wp_error($response)) {
            status_header(WP_Http::BAD_REQUEST);
            $data = [
                PaymentRequired::ERROR => sprintf('Bad request: %s', $response->get_error_message()),
            ];
            $this->sendJsonResponse($data, WP_Http::BAD_REQUEST);
            exitOrThrow();
        }

        $this->maybeSendTooManyRequests($response);
        $response_code = wp_remote_retrieve_response_code($response);
        $verification = self::getJsonBody($response);

        if ($remembered || self::isPaymentValid($response)) {
            $post = get_post();
            $data = [
                'status' => 'paid',
                'access' => 'granted',
                'title' => get_the_title($post),
                'content' => strip_tags($post->post_content), // Cleaned content.
                'id' => $post->ID,
                'date' => get_the_date('c', $post),
            ];
            $data = apply_filters('wp_x402_response_data', $data, $post);

            // Settle once the resource is ready and before responding (x402's "verify, serve, settle"):
            // verifying alone doesn't move any funds. From here the payer may have paid, so the request finishes, and
            // the payment is logged, even if they close the page.
            ignore_user_abort(true);
            $settlement = $this->facilitate(Api::ACTION_SETTLE, $payment_required, $paymentSignature);
            if (!is_wp_error($settlement)) {
                $this->maybeSendTooManyRequests($settlement);
            }
            if (!is_wp_error($settlement) && self::isSettled($settlement)) {
                $settled = self::getJsonBody($settlement);
                $response = $this->buildJsonResponse($data, WP_Http::OK, [
                    Api::HEADER_PAYMENT_RESPONSE => base64_encode(json_encode($settled, JSON_THROW_ON_ERROR)),
                ]);
                // Keep the payer's access, so a reader isn't charged again when the page reloads.
                Access::grant($post->ID, $response);
                $response->send();
                $pending->remove($paymentSignature);

                // The payment has settled and the payer has the post: log it.
                $this->logPayment($post->ID, $payment_required, $settled);
                exitOrThrow();
            }

            $body = is_wp_error($settlement) ? [] : self::getJsonBody($settlement);
            if (PendingPayments::isPending($settlement, $body, $remembered)) {
                $pending->add($paymentSignature, $post_id);
                $this->sendPending($body['transaction'] ?? null);
            }
            $pending->remove($paymentSignature);

            // Settlement failed: report its reason below.
            $response_code = wp_remote_retrieve_response_code($settlement);
            $verification = $body;
        }

        // Payment Invalid (likely): offer the requirements again, with the facilitator's reason.
        status_header(WP_Http::PAYMENT_REQUIRED);
        $reason = $verification['invalidReason'] ?? $verification['errorReason'] ?? $verification['error'] ?? null;
        $payment_required->setError(
            is_string($reason) && $reason !== '' ?
                sprintf(esc_html__('Payment invalid: %s', 'wp-x402'), $reason) :
                esc_html__('Payment Invalid or Expired.', 'wp-x402')
        );

        $data = [PaymentRequired::ERROR => $payment_required->getError()];
        if ($this->isDebug()) {
            $data['extra'] = ['code' => $response_code, 'message' => $verification];
        }
        $this->sendJsonResponse(
            $data,
            WP_Http::PAYMENT_REQUIRED,
            [
                Api::HEADER_PAYMENT_REQUIRED => base64_encode(
                    json_encode($payment_required->toArray(), JSON_THROW_ON_ERROR)
                ),
            ]
        );

        $this->getPayments()?->count(EventType::FAILED);
        exitOrThrow();
    }

    /**
     * Log a settled payment, and count it. The amount is what the site asked for: x402's `exact` scheme settles
     * exactly that.
     * @param int $postId
     * @param PaymentRequired $paymentRequired
     * @param array<mixed> $settled The facilitator's settlement.
     */
    protected function logPayment(int $postId, PaymentRequired $paymentRequired, array $settled): void
    {
        $accepts = $paymentRequired->getAccepts()[0];
        $payments = $this->getPayments();
        $payments?->count(EventType::SUCCESS);
        $payments?->add(
            new Payment(
                $postId,
                (int)$accepts->getAmount(),
                $accepts->getNetwork(),
                sanitize_text_field(is_string($settled['payer'] ?? null) ? $settled['payer'] : ''),
                sanitize_text_field(is_string($settled['transaction'] ?? null) ? $settled['transaction'] : ''),
                new DateTimeImmutable('now', new DateTimeZone(Repository::TIMEZONE))
            )
        );
    }

    /**
     * When the API answered 429, pass it on to the client and stop: no payment was taken. Past the license's paid
     * requests for the month, the API says when payments resume (`resets`); the site saves that, so administrators see
     * it, and the client gets a Retry-After until then. Over a burst or trial limit, it says how long to wait
     * (`retry_after`).
     * @param array<mixed> $response A `wp_remote_*()` response.
     * @param int|null $now
     * @throws \TheFrosty\WpUtilities\Exceptions\TerminationException
     */
    protected function maybeSendTooManyRequests(array $response, ?int $now = null): void
    {
        if (wp_remote_retrieve_response_code($response) !== WP_Http::TOO_MANY_REQUESTS) {
            return;
        }

        $body = self::getJsonBody($response);
        $resets = is_string($body[self::KEY_RESETS] ?? null) ? $body[self::KEY_RESETS] : null;
        $resetsAt = $resets === null ? false : strtotime($resets);
        $retry = is_int($body[self::KEY_RETRY_AFTER] ?? null) ? $body[self::KEY_RETRY_AFTER] : null;
        if ($resetsAt !== false) {
            License::savePaused($resets);
            $retry = max(1, $resetsAt - ($now ?? time()));
        }

        status_header(WP_Http::TOO_MANY_REQUESTS);
        $this->sendJsonResponse(
            [
                PaymentRequired::ERROR => $resetsAt === false ?
                    esc_html__('Too many requests: try again shortly.', 'wp-x402') :
                    esc_html__('Payments are paused on this site until its paid requests reset.', 'wp-x402'),
            ],
            WP_Http::TOO_MANY_REQUESTS,
            $retry === null ? [] : [self::HEADER_RETRY_AFTER => (string)$retry]
        );
        exitOrThrow();
    }

    /**
     * Say that a payment was sent and hasn't confirmed yet, and stop. It's a 202 and not a 402, which would ask for
     * another payment: the payer sends the same one again, after Retry-After, to get the post.
     * @param mixed $transaction The transaction, when the facilitator said.
     * @throws \TheFrosty\WpUtilities\Exceptions\TerminationException
     */
    protected function sendPending(mixed $transaction): void
    {
        status_header(WP_Http::ACCEPTED);
        $this->sendJsonResponse(
            [
                'status' => 'pending',
                'access' => 'pending',
                'message' => esc_html__(
                    'The payment isn\'t confirmed yet. Don\'t pay again: send the same payment to check it.',
                    'wp-x402'
                ),
                'transaction' => is_string($transaction) ? sanitize_text_field($transaction) : '',
            ],
            WP_Http::ACCEPTED,
            [self::HEADER_RETRY_AFTER => (string)self::PENDING_RETRY]
        );
        exitOrThrow();
    }

    /**
     * Should this request get the x402 flow? Any client sending a payment does, whatever its user agent, as do
     * known AI agents (ai.robots.txt), and `?fakeBot` when debugging.
     * @return bool
     */
    protected function isX402Client(): bool
    {
        if ($this->getPaymentSignature() !== null) {
            return true;
        }

        if ($this->isDebug() && $this->getRequest()?->query->has('fakeBot')) {
            return true;
        }

        $user_agent = (string)$this->getRequest()?->headers->get('User-Agent', '');
        if ($user_agent === '') {
            return false;
        }

        foreach (array_keys(Bots::getAgents()) as $agent) {
            if (stripos($user_agent, (string)$agent) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Send the payment to our API, which forwards it to the facilitator's `verify` or `settle` endpoint.
     * @param string $action Api::ACTION_VERIFY or Api::ACTION_SETTLE.
     * @param PaymentRequired $payment_required
     * @param string $signature The PAYMENT-SIGNATURE header value.
     * @return array<mixed>|WP_Error
     * @throws \JsonException
     */
    protected function facilitate(
        string $action,
        PaymentRequired $payment_required,
        string $signature
    ): array|WP_Error {
        return Api::wpRemote(
            Api::getApiUrl($action),
            $this->getFacilitatorData($action, $payment_required, $signature),
            ['timeout' => $action === Api::ACTION_SETTLE ? Api::TIMEOUT_SETTLE : Api::TIMEOUT]
        );
    }

    /**
     * Build the API request data. The facilitator wants the single requirements entry the client paid
     * against (not the whole PaymentRequired object), and the client's PaymentPayload, which is the
     * PAYMENT-SIGNATURE value.
     * @param string $action
     * @param PaymentRequired $payment_required
     * @param string $signature
     * @return array<string, string>
     * @throws \JsonException
     */
    protected function getFacilitatorData(string $action, PaymentRequired $payment_required, string $signature): array
    {
        return [
            Api::ACTION => $action,
            Api::NETWORK => Setting::getNetworkName(),
            Api::PAYMENT_REQUIREMENTS => base64_encode(
                json_encode($payment_required->getAccepts()[0]->toArray(), JSON_THROW_ON_ERROR)
            ),
            Api::PAYMENT_SIGNATURE => $signature,
        ];
    }

    /**
     * The payments log.
     * @return Repository|null
     */
    private function getPayments(): ?Repository
    {
        $payments = $this->getContainer()?->get(ServiceProvider::PAYMENTS);

        return $payments instanceof Repository ? $payments : null;
    }
}
