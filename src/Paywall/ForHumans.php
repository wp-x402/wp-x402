<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use WP_Post;
use WpX402\WpX402\Settings\Setting;
use function __;
use function apply_filters;
use function base64_encode;
use function define;
use function defined;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function force_balance_tags;
use function get_permalink;
use function get_post;
use function has_excerpt;
use function in_the_loop;
use function is_main_query;
use function is_singular;
use function json_encode;
use function nocache_headers;
use function sprintf;
use function str_ends_with;
use function str_replace;
use function strpos;
use function substr;
use function wp_enqueue_script;
use function wp_localize_script;
use function wp_trim_words;
use function wpautop;
use const JSON_THROW_ON_ERROR;
use const WpX402\WpX402\VERSION;

/**
 * Class ForHumans
 * Replaces a paywalled post's content with a teaser and the paywall, on the post's own page.
 * @package WpX402\WpX402\Paywall
 */
class ForHumans extends AbstractPaywall
{

    /**
     * WordPress' default excerpt length, in words.
     */
    public const int EXCERPT_LENGTH = 55;

    /**
     * Appended to a trimmed teaser.
     */
    public const string MORE = '&hellip;';

    /**
     * The browser payment script's handle.
     */
    public const string SCRIPT_HANDLE = 'wp-x402-paywall';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('template_redirect', [$this, 'templateRedirect']);
        $this->addAction('wp_enqueue_scripts', [$this, 'enqueueScripts']);
        $this->addFilter('the_content', [$this, 'theContent']);
    }

    /**
     * Keep page caches from storing a post shown to a reader who paid for it, and serving it to others.
     */
    protected function templateRedirect(): void
    {
        $post = get_post();
        if (!is_singular() || !$post instanceof WP_Post || !Access::has($post->ID, $this->getRequest())) {
            return;
        }

        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
    }

    /**
     * Load the browser payment script on a paywalled post's page.
     * It pays with the reader's browser wallet (EVM networks), which gets them the access cookie, then reloads.
     */
    protected function enqueueScripts(): void
    {
        $post = get_post();
        if (!is_singular() || !$post instanceof WP_Post || !$this->isPaywallActive($post)) {
            return;
        }

        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            $this->getPlugin()->getUrl('assets/js/paywall.js'),
            [],
            VERSION,
            ['in_footer' => true, 'strategy' => 'defer']
        );
        wp_localize_script(self::SCRIPT_HANDLE, 'wpX402Paywall', [
            'failed' => esc_html__('The payment didn\'t go through. Please try again.', 'wp-x402'),
            'noWallet' => esc_html__('Install a browser wallet, like Coinbase Wallet or MetaMask, to pay.', 'wp-x402'),
            'paying' => esc_html__('Confirm the payment in your wallet…', 'wp-x402'),
            'unsupported' => esc_html__('This network can\'t be paid from the browser yet.', 'wp-x402'),
            'verifying' => esc_html__('Verifying your payment…', 'wp-x402'),
        ]);
    }

    /**
     * Replace the main post's content with a teaser and the paywall.
     * Only the main query's singular post is paywalled here; archives, widgets and excerpts are left alone.
     * The REST API and feeds are handled by ForRestAndFeeds.
     * @param string $content
     * @return string
     * @throws \JsonException
     */
    protected function theContent(string $content): string
    {
        $post = get_post();
        if (
            !is_singular() ||
            !in_the_loop() ||
            !is_main_query() ||
            !$post instanceof WP_Post ||
            !$this->isPaywallActive($post)
        ) {
            return $content;
        }

        return $this->getTeaser($post, $content) . $this->getPaywallHtml($post);
    }

    /**
     * Return the free part of the post: the content before the "more" tag, else the manual excerpt,
     * else the first words of the content (`excerpt_length`, 55 by default) when the post is longer than that.
     * @param WP_Post $post
     * @param string $content The rendered content.
     * @return string
     */
    protected function getTeaser(WP_Post $post, string $content): string
    {
        $position = strpos($content, sprintf('<span id="more-%d"></span>', $post->ID));
        if ($position !== false) {
            return force_balance_tags(substr($content, 0, $position));
        }

        if (has_excerpt($post)) {
            return wpautop(esc_html($post->post_excerpt));
        }

        // Space out the tags, so words in neighbouring blocks don't run together once they're stripped.
        $length = (int)apply_filters('excerpt_length', self::EXCERPT_LENGTH);
        $teaser = wp_trim_words(str_replace('<', ' <', $content), $length, self::MORE);

        // A post no longer than the teaser would be given away whole, so it gets no teaser.
        if (!str_ends_with($teaser, self::MORE)) {
            return '';
        }

        return wpautop(esc_html($teaser));
    }

    /**
     * Return the paywall HTML. It carries the base64 encoded x402 PaymentRequired object, for the browser
     * payment script. Filter with `wp_x402_paywall_html`.
     * @param WP_Post $post
     * @return string
     * @throws \JsonException
     */
    protected function getPaywallHtml(WP_Post $post): string
    {
        $payment_required = $this->getPaymentRequired((string)get_permalink($post));
        $html = sprintf(
            '<div class="wp-x402-paywall" data-payment-required="%1$s"><p><strong>%2$s</strong></p><p>%3$s</p>' .
            '<p><button type="button" class="wp-x402-paywall__pay" hidden>%4$s</button></p>' .
            '<p class="wp-x402-paywall__status" role="status" aria-live="polite"></p></div>',
            esc_attr(base64_encode(json_encode($payment_required->toArray(), JSON_THROW_ON_ERROR))),
            esc_html__('Keep reading', 'wp-x402'),
            esc_html(
                sprintf(
                    /* translators: %s: The post's price, e.g. $0.01. */
                    __('Pay %s in USDC to read the rest of this post.', 'wp-x402'),
                    Setting::getPrice()
                )
            ),
            esc_html__('Pay with your wallet', 'wp-x402')
        );

        return (string)apply_filters('wp_x402_paywall_html', $html, $post, $payment_required);
    }
}
