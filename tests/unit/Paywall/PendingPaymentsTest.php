<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Paywall;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Exceptions\TerminationException;
use WP_Error;
use WP_Http;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Paywall\AbstractPaywall;
use WpX402\WpX402\Paywall\ForBots;
use WpX402\WpX402\Paywall\PendingPayments;
use WpX402\WpX402\Settings\General;
use WpX402\WpX402\Tests\TestCase;
use function add_filter;
use function array_column;
use function array_map;
use function array_shift;
use function base64_encode;
use function basename;
use function json_decode;
use function ob_get_clean;
use function ob_start;
use function query_posts;
use function sprintf;
use function the_post;
use function wp_delete_post;
use function wp_insert_post;
use function wp_json_encode;
use function wp_reset_query;

/**
 * Tests for payments that are slow to confirm.
 * @package WpX402\WpX402\Tests\Paywall
 */
#[CoversClass(ForBots::class)]
#[CoversClass(PendingPayments::class)]
class PendingPaymentsTest extends TestCase
{

    private const array PENDING = [
        'success' => false,
        'errorReason' => 'settlement_pending',
        'transaction' => '0x1234',
    ];
    private const string WALLET = '0x209693Bc6afc0C5328bA36FaF03C514EF312287C';

    /**
     * Response, decoded body, remembered, is pending.
     * @return array<string, array{array<mixed>|WP_Error, array<mixed>, bool, bool}>
     */
    public static function pendingProvider(): array
    {
        $refused = ['success' => false, 'errorReason' => 'insufficient_funds'];
        $used = ['success' => false, 'errorReason' => 'invalid_payload'];
        $response = static fn(int $code): array => ['response' => ['code' => $code]];

        return [
            'pending' => [$response(500), self::PENDING, false, true],
            'no answer' => [new WP_Error('http_request_failed', 'Timed out'), [], false, true],
            'not the API' => [$response(504), [], false, true],
            'never reached the facilitator' => [$response(502), ['error' => 'Facilitator unavailable'], false, false],
            'refused' => [$response(200), $refused, false, false],
            'used' => [$response(400), $used, false, false],
            'remembered, used' => [$response(400), $used, true, true],
            'remembered, API error' => [$response(503), ['error' => 'License check unavailable'], true, true],
            'remembered, refused' => [$response(200), $refused, true, false],
        ];
    }

    /**
     * Test isPending().
     * @param array<mixed>|WP_Error $response
     * @param array<mixed> $body
     */
    #[DataProvider('pendingProvider')]
    public function testIsPending(array|WP_Error $response, array $body, bool $remembered, bool $expected): void
    {
        $this->assertSame($expected, PendingPayments::isPending($response, $body, $remembered));
    }

    /**
     * Test a payment is remembered for its own post only.
     */
    public function testRemember(): void
    {
        $pending = new PendingPayments();
        $pending->add('c2ln', 42);
        $this->assertTrue($pending->has('c2ln', 42));
        $this->assertFalse($pending->has('c2ln', 43));
        $this->assertFalse($pending->has('b3RoZXI=', 42));

        $pending->remove('c2ln');
        $this->assertFalse($pending->has('c2ln', 42));
    }

    /**
     * Test a payment that isn't confirmed gets a 202, and the same payment gets the post without being verified again.
     */
    public function testPayment(): void
    {
        $this->setGeneralSettings([
            General::ACCOUNT => 'base',
            General::PRICE => '0.01',
            sprintf(General::WALLET, 'base') => self::WALLET,
        ]);
        $payments = $this->getPayments();
        $post = (int)wp_insert_post([
            'post_content' => 'The whole post.',
            'post_status' => 'publish',
            'post_title' => __METHOD__,
        ]);
        $signature = base64_encode('{"x402Version":2}');
        $this->queueHttp(
            [WP_Http::OK, ['isValid' => true]],
            [WP_Http::INTERNAL_SERVER_ERROR, self::PENDING],
            [WP_Http::OK, ['success' => true, 'payer' => '0xabc', 'transaction' => '0x1234']]
        );

        $first = $this->pay($post, $signature);
        $this->assertSame('pending', $first['status']);
        $this->assertSame('0x1234', $first['transaction']);
        $this->assertArrayNotHasKey('content', $first);
        $this->assertSame([], $payments->getDaily(new DateTimeImmutable('-1 day')), 'Nothing is counted yet.');

        $second = $this->pay($post, $signature);
        $this->assertSame('paid', $second['status']);
        $this->assertSame('The whole post.', $second['content']);
        $this->assertFalse(new PendingPayments()->has($signature, $post));
        wp_delete_post($post, true);
        $this->assertCount(1, $payments->find([Testnet::BASE->value], 10), 'The payment is logged once.');

        $this->assertSame(
            [Api::ACTION_VERIFY, Api::ACTION_SETTLE, Api::ACTION_SETTLE],
            array_map(basename(...), array_column($this->requests, 'url'))
        );
        $this->assertSame(Api::TIMEOUT_SETTLE, $this->requests[1]['args']['timeout']);
        $this->assertSame($this->requests[1]['args']['body'], $this->requests[2]['args']['body']);
    }

    /**
     * Ask for a post with a payment, and return the JSON answer.
     * @param int $post
     * @param string $signature
     * @return array<string, mixed>
     */
    private function pay(int $post, string $signature): array
    {
        $request = new Request();
        $request->headers->set(Api::HEADER_PAYMENT_SIGNATURE, $signature);
        $this->setStaticRequest(AbstractPaywall::class, $request);
        query_posts(['p' => $post]);
        the_post();
        $paywall = new ForBots();
        $paywall->setContainer($this->getContainer());

        ob_start();
        try {
            $this->invoke($paywall, 'templateRedirect');
            $this->fail('The payment got no answer.');
        } catch (TerminationException) {
            return (array)json_decode((string)ob_get_clean(), true);
        } finally {
            wp_reset_query();
            $this->setStaticRequest(AbstractPaywall::class, null);
        }
    }

    /**
     * Answer HTTP requests with these, in order.
     * @param array{int, array<string, mixed>} ...$answers Status and JSON body.
     */
    private function queueHttp(array ...$answers): void
    {
        add_filter('pre_http_request', function ($preempt, array $args, string $url) use (&$answers): array {
            $this->requests[] = ['url' => $url, 'args' => $args];
            [$code, $body] = array_shift($answers);

            return ['headers' => [], 'body' => wp_json_encode($body), 'response' => ['code' => $code]];
        }, 10, 3);
    }
}
