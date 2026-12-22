<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\Utils\Viewable;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Setting;
use function __;
use function add_management_page;
use function add_query_arg;
use function admin_url;
use function get_edit_post_link;
use function get_the_title;
use function in_array;
use function max;
use function sprintf;
use function wp_add_inline_style;

/**
 * Tools → x402 Payments: what the paywall earned, the posts that earned the most, and every payment.
 * @package WpX402\WpX402\Payments
 */
class Page extends AbstractContainerProvider implements HttpFoundationRequestInterface
{

    use HttpFoundationRequestTrait, Viewable;

    public const string ARG_NETWORK = 'network';
    public const string ARG_PAGE = 'paged';
    public const string CAPABILITY = 'manage_options';
    public const string HOOK_SUFFIX = 'tools_page_' . self::SLUG;
    public const array NETWORKS = [Api::NETWORK_MAINNET, Api::NETWORK_TESTNET];
    public const int PER_PAGE = 20;
    public const string SLUG = 'wp-x402-payments';
    public const string STYLE_HANDLE = 'common';
    public const string STYLES = '.wp-x402-cards{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,' .
        'minmax(min(12rem,100%),1fr));list-style:none;margin:1rem 0;padding:0}' .
        '.wp-x402-cards li{background:#fff;border:1px solid #c3c4c7;border-radius:4px;margin:0;padding:1rem}' .
        '.wp-x402-cards strong{display:block;font-size:1.6em;line-height:1.3}' .
        '.wp-x402-live{align-items:center;display:flex;flex-wrap:wrap;gap:.25rem 1.5rem;margin:1rem 0 0}' .
        '.wp-x402-live[hidden]{display:none}.wp-x402-live legend{font-weight:600;padding:0}' .
        '.wp-x402-live label{align-items:center;display:inline-flex;min-height:24px}' .
        '.wp-x402-live label input{margin:0 .375rem 0 0}' .
        '.wp-x402-live p{flex-basis:100%;margin:0}' .
        '.wp-x402-live-status{font-weight:600;margin:.5rem 0 0;min-height:1.5em}' .
        '.wp-x402-scroll{overflow-x:auto}.wp-x402-scroll:focus-visible{outline:2px solid #2271b1;outline-offset:2px}' .
        '.wp-x402-scroll code{background:none;overflow-wrap:anywhere;padding:0}' .
        '.wp-x402-scroll table{min-width:50rem}';
    public const string VIEW = 'payments/page.php';

    /**
     * The page's URL.
     * @param string|null $network One of the NETWORKS, or null for the one in the settings.
     * @param int $page
     * @return string
     */
    public static function getUrl(?string $network = null, int $page = 1): string
    {
        $args = ['page' => self::SLUG];
        if ($network !== null) {
            $args[self::ARG_NETWORK] = $network;
        }
        if ($page > 1) {
            $args[self::ARG_PAGE] = $page;
        }

        return add_query_arg($args, admin_url('tools.php'));
    }

    /**
     * The name of one of the NETWORKS.
     * @param string $network
     * @return string
     */
    public static function getNetworkLabel(string $network): string
    {
        return $network === Api::NETWORK_MAINNET ? __('Mainnet', 'wp-x402') : __('Testnet', 'wp-x402');
    }

    /**
     * A post's title, for a list of payments: posts can be untitled, or deleted since.
     * @param int $postId
     * @return string
     */
    public static function getPostTitle(int $postId): string
    {
        $title = get_the_title($postId);

        /* translators: %d: The post's ID. */
        return $title === '' ? sprintf(__('Post %d', 'wp-x402'), $postId) : $title;
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_menu', [$this, 'addManagementPage']);
        $this->addAction('admin_enqueue_scripts', [$this, 'addInlineStyles']);
    }

    /**
     * Render the page.
     */
    public function render(): void
    {
        $payments = $this->getContainer()?->get(ServiceProvider::PAYMENTS);
        if (!$payments instanceof Repository) {
            return;
        }

        $query = $this->getRequest()?->query;
        $network = $query?->getString(self::ARG_NETWORK) ?? '';
        $page = max(1, $query?->getInt(self::ARG_PAGE) ?? 1);
        $this->getView(ServiceProvider::VIEW)?->render(self::VIEW, [
            'editLink' => static fn(int $postId): string => (string)get_edit_post_link($postId),
            'page' => $page,
            'report' => new Report(
                $payments,
                in_array($network, self::NETWORKS, true) ? $network : Setting::getNetworkName()
            ),
        ]);
    }

    /**
     * Add the page under Tools.
     */
    protected function addManagementPage(): void
    {
        add_management_page(
            __('x402 Payments', 'wp-x402'),
            __('x402 Payments', 'wp-x402'),
            self::CAPABILITY,
            self::SLUG,
            [$this, 'render']
        );
    }

    /**
     * Add the page's styles to core's admin stylesheet, on this page only.
     * @param string $hook The admin page's hook suffix.
     */
    protected function addInlineStyles(string $hook): void
    {
        if ($hook !== self::HOOK_SUFFIX) {
            return;
        }

        wp_add_inline_style(self::STYLE_HANDLE, self::STYLES);
    }
}
