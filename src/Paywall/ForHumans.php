<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use WP_Post;
use WpX402\WpX402\Settings\Setting;
use function __;
use function admin_url;
use function apply_filters;
use function base64_encode;
use function current_user_can;
use function define;
use function defined;
use function doing_filter;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function esc_url;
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
use function str_contains;
use function str_ends_with;
use function str_replace;
use function strpos;
use function substr;
use function wp_enqueue_script;
use function wp_enqueue_style;
use function wp_localize_script;
use function wp_style_add_data;
use function wp_trim_words;
use function wpautop;
use const JSON_THROW_ON_ERROR;
use const WpX402\WpX402\VERSION;

/**
 * Class ForHumans
 * Replaces a paywalled post's content with a teaser: with the paywall on the post's own page, and with a link to
 * it in archives. Keeps excerpts from showing a whole paywalled post.
 * @package WpX402\WpX402\Paywall
 */
class ForHumans extends AbstractPaywall
{

    /**
     * WordPress' default excerpt length, in words.
     */
    public const int EXCERPT_LENGTH = 55;

    /**
     * WordPress' default "more" string, appended to an excerpt trimmed from the content.
     */
    public const string EXCERPT_MORE = ' [&hellip;]';

    /**
     * Appended to a trimmed teaser.
     */
    public const string MORE = '&hellip;';

    /**
     * The editor notice's modifier class when the paywall is on for visitors.
     */
    public const string NOTICE_ACTIVE = 'active';

    /**
     * The browser payment script's handle.
     */
    public const string SCRIPT_HANDLE = 'wp-x402-paywall';

    /**
     * The capability that gets a link to the settings in the editor notice.
     */
    public const string SETTINGS_CAPABILITY = 'manage_options';

    /**
     * The settings page, relative to the admin URL, with the plugin's slug.
     */
    public const string SETTINGS_PATH = 'options-general.php?page=%s';

    /**
     * The paywall stylesheet's handle.
     */
    public const string STYLE_HANDLE = 'wp-x402-paywall';

    /**
     * The ID of the element before the part of a post the reader paid for.
     */
    public const string UNLOCKED_ID = 'wp-x402-unlocked';

    /**
     * The "more" tag in a post's raw content.
     */
    private const string MORE_TAG = '<!--more';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('template_redirect', [$this, 'templateRedirect']);
        $this->addAction('wp_enqueue_scripts', [$this, 'enqueueScripts']);
        $this->addAction('wp_enqueue_scripts', [$this, 'enqueueStyle']);
        $this->addFilter('the_content', [$this, 'theContent']);
        $this->addFilter('get_the_excerpt', [$this, 'getTheExcerpt'], 20, 2);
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
            'check' => esc_html__('Check my payment', 'wp-x402'),
            'confirming' => esc_html__('Payment sent. Waiting for the blockchain to confirm it…', 'wp-x402'),
            'failed' => esc_html__('The payment didn\'t go through. Please try again.', 'wp-x402'),
            'noWallet' => esc_html__('Install a browser wallet, like Coinbase Wallet or MetaMask, to pay.', 'wp-x402'),
            'paying' => esc_html__('Confirm the payment in your wallet…', 'wp-x402'),
            'unconfirmed' => esc_html__(
                'Your payment isn\'t confirmed yet. You won\'t be charged again: keep this page open, and check it in a minute.', // phpcs:ignore Generic.Files.LineLength.TooLong
                'wp-x402'
            ),
            'unlocked' => self::UNLOCKED_ID,
            'unsupported' => esc_html__('This network can\'t be paid from the browser yet.', 'wp-x402'),
            'verifying' => esc_html__('Verifying your payment…', 'wp-x402'),
        ]);
    }

    /**
     * Load the paywall's stylesheet on a post that shows the paywall, or the editor notice in its place. WordPress puts
     * a stylesheet this small in the page itself, so it isn't another request.
     */
    protected function enqueueStyle(): void
    {
        $post = get_post();
        if (
            !is_singular() ||
            !$post instanceof WP_Post ||
            !apply_filters('wp_x402_paywall_styles', Setting::stylesPaywall(), $post) ||
            !($this->showsEditorNotice($post) || $this->isPaywallActive($post))
        ) {
            return;
        }

        $path = 'assets/css/paywall.css';
        wp_enqueue_style(self::STYLE_HANDLE, $this->getPlugin()->getUrl($path), [], VERSION);
        wp_style_add_data(self::STYLE_HANDLE, 'path', $this->getPlugin()->getPath($path));
    }

    /**
     * Replace a paywalled post's content with a teaser: with the paywall on the post's own page, or with a link
     * to it in archives (the blog, categories, tags, search), so they don't show the whole post.
     * The REST API and feeds are handled by ForRestAndFeeds.
     * @param string $content
     * @return string
     * @throws \JsonException
     */
    protected function theContent(string $content): string
    {
        if (!is_singular()) {
            return $this->getArchiveContent($content);
        }

        $post = get_post();
        if (!in_the_loop() || !is_main_query() || !$post instanceof WP_Post) {
            return $content;
        }

        if ($this->showsEditorNotice($post)) {
            return $this->getEditorNotice($post) . $content;
        }

        if (Access::has($post->ID, $this->getRequest()) && Paywall::isPaywalled($post->ID)) {
            return $this->getUnlocked() . $content;
        }

        if (!$this->isPaywallActive($post)) {
            return $content;
        }

        return $this->getTeaser($post, $content) . $this->getPaywallHtml($post);
    }

    /**
     * Keep an excerpt made from a paywalled post's content from giving the whole post away.
     * WordPress trims an excerpt to `excerpt_length` words and appends `excerpt_more`; an excerpt without it is the
     * whole post (or all of it before the "more" tag, which is free). A manual excerpt is left alone.
     * @param string $excerpt
     * @param WP_Post|null $post
     * @return string
     */
    protected function getTheExcerpt(string $excerpt, ?WP_Post $post = null): string
    {
        if (
            !$post instanceof WP_Post ||
            has_excerpt($post) ||
            str_contains($post->post_content, self::MORE_TAG) ||
            str_ends_with($excerpt, (string)apply_filters('excerpt_more', self::EXCERPT_MORE)) ||
            !$this->isPaywallActive($post)
        ) {
            return $excerpt;
        }

        return '';
    }

    /**
     * Return a paywalled post's content for an archive: its teaser and a link to the post, where it can be paid
     * for. WordPress already stops the content at a "more" tag in archives and links to the rest, so that is kept.
     * @param string $content
     * @return string
     */
    protected function getArchiveContent(string $content): string
    {
        $post = get_post();
        if (
            // wp_trim_excerpt() runs the_content: getTheExcerpt() handles excerpts.
            doing_filter('get_the_excerpt') ||
            !$post instanceof WP_Post ||
            str_contains($post->post_content, self::MORE_TAG) ||
            !$this->isPaywallActive($post)
        ) {
            return $content;
        }

        $html = sprintf(
            '%1$s<p class="wp-x402-paywall__more"><a href="%2$s">%3$s</a></p>',
            $this->getTeaser($post, $content),
            esc_url((string)get_permalink($post)),
            esc_html(
                sprintf(
                    /* translators: %s: The post's price, e.g. $0.01. */
                    __('Continue reading for %s', 'wp-x402'),
                    Setting::getPrice()
                )
            )
        );

        return (string)apply_filters('wp_x402_archive_html', $html, $post);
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
     * Should the current user see the editor notice on the post? They do when the post is paywalled and they can
     * edit it, so they see the whole post where visitors get the paywall. Filter with
     * `wp_x402_show_editor_notice`, e.g. to show it only to users with a higher capability.
     * @param WP_Post $post
     * @return bool
     */
    protected function showsEditorNotice(WP_Post $post): bool
    {
        $show = current_user_can('edit_post', $post->ID) && Paywall::isPaywalled($post->ID);

        return (bool)apply_filters('wp_x402_show_editor_notice', $show, $post);
    }

    /**
     * Return the notice for users who can edit a paywalled post: what visitors see, or why the paywall is off for
     * everyone. Users who can manage options get a link to the settings. Filter with `wp_x402_editor_notice_html`.
     * @param WP_Post $post
     * @return string
     */
    protected function getEditorNotice(WP_Post $post): string
    {
        $problem = $this->getSetupProblem();
        $message = match ($problem) {
            SetupProblem::License => __(
                'The paywall is off for everyone: Mainnet needs an active license. Add one in the x402 settings, or switch to Testnet.',
                'wp-x402'
            ),
            SetupProblem::Wallet => __(
                'The paywall is off for everyone: the wallet address in the x402 settings isn\'t valid.',
                'wp-x402'
            ),
            null => sprintf(
                /* translators: 1: The post's price, e.g. $0.01. 2: The network, "Testnet" or "Mainnet". */
                __(
                    'Visitors see the part above the paywall and pay %1$s in USDC on %2$s to read the rest. You see all of it because you can edit this post.',
                    'wp-x402'
                ),
                Setting::getPrice(),
                Setting::isMainnet() ? __('Mainnet', 'wp-x402') : __('Testnet', 'wp-x402')
            ),
        };

        $link = '';
        if (current_user_can(self::SETTINGS_CAPABILITY)) {
            $link = sprintf(
                ' <a href="%1$s">%2$s</a>',
                esc_url(admin_url(sprintf(self::SETTINGS_PATH, $this->getPlugin()->getSlug()))),
                esc_html__('x402 settings', 'wp-x402')
            );
        }

        $html = sprintf(
            '<aside class="wp-x402-notice wp-x402-notice--%1$s" role="note">' .
            '<p><strong>%2$s</strong> %3$s%4$s</p></aside>',
            esc_attr($problem?->value ?? self::NOTICE_ACTIVE),
            esc_html__('Paywalled post.', 'wp-x402'),
            esc_html($message),
            $link
        );

        return (string)apply_filters('wp_x402_editor_notice_html', $html, $post, $problem);
    }

    /**
     * Return the element the page moves to once a payment unlocks the post: a sentence for screen readers, which says
     * it worked, just before the content.
     * @return string
     */
    protected function getUnlocked(): string
    {
        return sprintf(
            '<p id="%1$s" class="screen-reader-text" tabindex="-1">%2$s</p>',
            esc_attr(self::UNLOCKED_ID),
            esc_html__('You have access to this post.', 'wp-x402')
        );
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
            '<p><button type="button" class="wp-x402-paywall__pay wp-element-button" hidden>%4$s</button></p>' .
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
