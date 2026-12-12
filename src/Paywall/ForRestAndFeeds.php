<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use WP_Post;
use WP_REST_Response;
use function esc_html;
use function esc_html__;
use function esc_url;
use function get_permalink;
use function get_post;
use function get_the_excerpt;
use function is_array;
use function sprintf;

/**
 * Keep paywalled content out of the REST API and feeds, which bypass the paywalls on the post's page.
 * The excerpt is still shown, as a teaser.
 * @package WpX402\WpX402\Paywall
 */
class ForRestAndFeeds extends AbstractPaywall
{

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addFilter('rest_prepare_post', [$this, 'restPreparePost'], 10, 2);
        $this->addFilter('the_content_feed', [$this, 'theContentFeed']);
    }

    /**
     * Empty a paywalled post's rendered content in REST responses, and mark it protected.
     * @param WP_REST_Response $response
     * @param WP_Post $post
     * @return WP_REST_Response
     */
    protected function restPreparePost(WP_REST_Response $response, WP_Post $post): WP_REST_Response
    {
        $data = $response->get_data();
        if (!is_array($data) || !is_array($data['content'] ?? null) || !$this->isPaywallActive($post)) {
            return $response;
        }

        $data['content']['rendered'] = '';
        $data['content']['protected'] = true;
        $response->set_data($data);

        return $response;
    }

    /**
     * Replace a paywalled post's feed content with its excerpt and a link to the post.
     * @param string $content
     * @return string
     */
    protected function theContentFeed(string $content): string
    {
        $post = get_post();
        if (!$post instanceof WP_Post || !$this->isPaywallActive($post)) {
            return $content;
        }

        return sprintf(
            '<p>%1$s</p><p><a href="%2$s">%3$s</a></p>',
            esc_html(get_the_excerpt($post)),
            esc_url((string)get_permalink($post)),
            esc_html__('Read the full post', 'wp-x402')
        );
    }
}
