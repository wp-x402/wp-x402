<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use WpX402\WpX402\Api\Api;
use function apply_filters;
use function esc_url;
use function get_bloginfo;
use function home_url;
use function sprintf;
use function wp_json_encode;
use function wp_remote_post;
use const WpX402\WpX402\VERSION;

/**
 * Sends license requests to the store's `/api/x402` endpoint, with the key as the bearer token.
 * @package WpX402\WpX402\License
 */
class Client
{

    public const string ACTION_ACTIVATE = 'license_activate';
    public const string ACTION_CHECK = 'license_check';
    public const string ACTION_DEACTIVATE = 'license_deactivate';
    public const string API_URL = 'https://wp-x402.com/api/x402';
    public const string FIELD_ACTION = 'wp_x402';
    public const string FIELD_MESSAGES_AFTER = 'messages_after';
    public const string FIELD_URL = 'url';
    public const string FILTER_API_URL = 'wp_x402_license_api_url';
    public const int TIMEOUT = 10;

    /**
     * Activate this site on a license.
     * @param string $key
     * @return Answer|null Null when the store couldn't answer.
     */
    public function activate(string $key): ?Answer
    {
        return $this->request(self::ACTION_ACTIVATE, $key);
    }

    /**
     * Check a license for this site.
     * @param string $key
     * @param int|null $messagesAfter The newest message ID the site has, to get newer messages; null for none.
     * @return Answer|null Null when the store couldn't answer.
     */
    public function check(string $key, ?int $messagesAfter = null): ?Answer
    {
        return $this->request(
            self::ACTION_CHECK,
            $key,
            $messagesAfter === null ? [] : [self::FIELD_MESSAGES_AFTER => $messagesAfter]
        );
    }

    /**
     * Deactivate this site on a license.
     * @param string $key
     * @return Answer|null Null when the store couldn't answer.
     */
    public function deactivate(string $key): ?Answer
    {
        return $this->request(self::ACTION_DEACTIVATE, $key);
    }

    /**
     * Send a license request for this site.
     * @param string $action
     * @param string $key
     * @param array<string, int|string> $fields More fields for the request's body.
     * @return Answer|null
     */
    private function request(string $action, string $key, array $fields = []): ?Answer
    {
        $url = (string)apply_filters(self::FILTER_API_URL, self::API_URL);
        $response = wp_remote_post($url, [
            'body' => (string)wp_json_encode(
                [self::FIELD_ACTION => $action, self::FIELD_URL => home_url()] + $fields
            ),
            'headers' => [
                'Authorization' => sprintf('Bearer %s', $key),
                'Content-Type' => 'application/json',
            ],
            'timeout' => self::TIMEOUT,
            'user-agent' => sprintf('%s/%s; %s', Api::USER_AGENT, VERSION, esc_url(get_bloginfo('url'))),
        ]);

        return Answer::fromResponse($response);
    }
}
