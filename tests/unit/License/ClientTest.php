<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\License;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\Client;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Tests\TestCase;
use function add_filter;
use function home_url;
use function json_decode;
use function remove_all_filters;

/**
 * Class ClientTest
 * @package WpX402\WpX402\Tests\License
 */
#[CoversClass(Client::class)]
#[UsesClass(Answer::class)]
class ClientTest extends TestCase
{

    private const string KEY = '0123456789abcdef0123456789abcdef';

    /**
     * Client method, action it sends.
     * @return array<string, array{string, string}>
     */
    public static function actionProvider(): array
    {
        return [
            'activate' => ['activate', Client::ACTION_ACTIVATE],
            'check' => ['check', Client::ACTION_CHECK],
            'deactivate' => ['deactivate', Client::ACTION_DEACTIVATE],
        ];
    }

    /**
     * Test each request posts its action and this site's URL, with the key as the bearer token.
     */
    #[DataProvider('actionProvider')]
    public function testRequest(string $method, string $action): void
    {
        $this->fakeHttp([Answer::KEY_STATUS => Status::Valid->value]);
        $answer = (new Client())->$method(self::KEY);

        $this->assertSame(Status::Valid, $answer?->status);
        $this->assertCount(1, $this->requests);
        $request = $this->requests[0];
        $this->assertSame(Client::API_URL, $request['url']);
        $this->assertSame('Bearer ' . self::KEY, $request['args']['headers']['Authorization']);
        $this->assertSame(
            [Client::FIELD_ACTION => $action, Client::FIELD_URL => home_url()],
            json_decode($request['args']['body'], true)
        );
    }

    /**
     * Test the store's URL can be filtered, for testing against a local store.
     */
    public function testFilterApiUrl(): void
    {
        $url = 'https://store.test/api/x402';
        add_filter(Client::FILTER_API_URL, static fn(): string => $url);
        $this->fakeHttp([Answer::KEY_STATUS => Status::Valid->value]);
        (new Client())->check(self::KEY);
        remove_all_filters(Client::FILTER_API_URL);

        $this->assertSame($url, $this->requests[0]['url']);
    }
}
