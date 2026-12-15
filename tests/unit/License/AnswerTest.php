<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\License;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Error;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Tests\TestCase;
use function wp_json_encode;

/**
 * Class AnswerTest
 * @package WpX402\WpX402\Tests\License
 */
#[CoversClass(Answer::class)]
class AnswerTest extends TestCase
{

    private const string EXPIRES = '2027-12-14T12:00:00+00:00';

    /**
     * Test a full answer.
     */
    public function testFromResponse(): void
    {
        $answer = Answer::fromResponse($this->response(200, [
            Answer::KEY_STATUS => Status::Valid->value,
            Answer::KEY_EXPIRES => self::EXPIRES,
            Answer::KEY_SITE_LIMIT => 1,
            Answer::KEY_SITE_COUNT => 1,
        ]));

        $this->assertEquals(new Answer(Status::Valid, self::EXPIRES, 1, 1), $answer);
    }

    /**
     * Test a 4xx answer is still read: the store answers an unknown key with a 401 and `invalid`.
     */
    public function testClientErrorIsRead(): void
    {
        $answer = Answer::fromResponse($this->response(401, [Answer::KEY_STATUS => Status::Invalid->value]));

        $this->assertSame(Status::Invalid, $answer?->status);
        $this->assertNull($answer?->expires);
    }

    /**
     * Responses the store didn't answer.
     * @return array<string, array{array<string, mixed>|WP_Error}>
     */
    public static function unansweredProvider(): array
    {
        return [
            'network error' => [new WP_Error('http_request_failed', 'cURL error 28')],
            'server error' => [self::response(500, [Answer::KEY_STATUS => Status::Valid->value])],
            'not json' => [['response' => ['code' => 200], 'body' => '<html>maintenance</html>']],
            'unknown status' => [self::response(200, [Answer::KEY_STATUS => 'maybe'])],
            'no status' => [self::response(200, [])],
        ];
    }

    /**
     * Test responses the store didn't answer come back null.
     * @param array<string, mixed>|WP_Error $response
     */
    #[DataProvider('unansweredProvider')]
    public function testUnanswered(array|WP_Error $response): void
    {
        $this->assertNull(Answer::fromResponse($response));
    }

    /**
     * Build a `wp_remote_*()` response.
     * @param int $code
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private static function response(int $code, array $body): array
    {
        return ['response' => ['code' => $code], 'body' => (string)wp_json_encode($body)];
    }
}
