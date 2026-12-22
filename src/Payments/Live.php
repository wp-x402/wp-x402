<?php

declare(strict_types=1);

namespace WpX402\WpX402\Payments;

use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use WpX402\WpX402\ServiceProvider;
use function __;
use function _n;
use function current_user_can;
use function get_option;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function max;
use function number_format_i18n;
use function sprintf;
use function wp_add_inline_script;
use function wp_date;
use function wp_enqueue_script;
use function wp_json_encode;
use const JSON_HEX_TAG;
use const JSON_THROW_ON_ERROR;
use const WpX402\WpX402\VERSION;

/**
 * Keeps Tools → x402 Payments up to date while it's open. The page's script (assets/js/payments.js) adds the newest
 * payment it shows to WordPress' heartbeat, and the answer says what came in since.
 * @package WpX402\WpX402\Payments
 */
class Live extends AbstractContainerProvider
{

    /**
     * The script's handle, and its key in the heartbeat's data.
     */
    public const string HANDLE = 'wp-x402-payments';
    public const string KEY_LATEST = 'latest';
    public const string KEY_MESSAGE = 'message';
    public const string KEY_NETWORK = 'network';

    /**
     * The global the script reads these from.
     */
    public const string SCRIPT_OBJECT = 'wpX402Payments';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_enqueue_scripts', [$this, 'enqueueScripts']);
        $this->addFilter('heartbeat_received', [$this, 'heartbeatReceived'], 10, 2);
    }

    /**
     * Load the script on the payments page only.
     * @param string $hook The admin page's hook suffix.
     */
    protected function enqueueScripts(string $hook): void
    {
        if ($hook !== Page::HOOK_SUFFIX) {
            return;
        }

        wp_enqueue_script(
            self::HANDLE,
            $this->getPlugin()->getUrl('assets/js/payments.js'),
            ['heartbeat'],
            VERSION,
            ['in_footer' => true]
        );
        wp_add_inline_script(
            self::HANDLE,
            sprintf('window.%s = %s;', self::SCRIPT_OBJECT, wp_json_encode([
                'handle' => self::HANDLE,
                'keyLatest' => self::KEY_LATEST,
                'keyMessage' => self::KEY_MESSAGE,
                'keyNetwork' => self::KEY_NETWORK,
                'sound' => $this->getPlugin()->getUrl('assets/audio/payment.mp3'),
            ], JSON_HEX_TAG | JSON_THROW_ON_ERROR)),
            'before'
        );
    }

    /**
     * Answer the payments page with what came in since the newest payment it shows, if anything did.
     * @param array<string, mixed> $response
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function heartbeatReceived(array $response, array $data): array
    {
        $asked = $data[self::HANDLE] ?? null;
        if (!is_array($asked) || !current_user_can(Page::CAPABILITY)) {
            return $response;
        }

        $network = $asked[self::KEY_NETWORK] ?? null;
        $latest = $asked[self::KEY_LATEST] ?? null;
        $payments = $this->getContainer()?->get(ServiceProvider::PAYMENTS);
        if (
            !is_string($network) ||
            !in_array($network, Page::NETWORKS, true) ||
            !is_numeric($latest) ||
            !$payments instanceof Repository
        ) {
            return $response;
        }

        $latest = max(0, (int)$latest);
        $newer = new Report($payments, $network)->getNewer($latest);
        if ($newer[Repository::KEY_COUNT] === 0) {
            return $response;
        }

        $response[self::HANDLE] = [
            self::KEY_LATEST => $newer[Repository::KEY_LATEST],
            self::KEY_MESSAGE => self::getMessage(
                $network,
                $newer[Repository::KEY_COUNT],
                $newer[Repository::KEY_AMOUNT],
                $latest === 0
            ),
        ];

        return $response;
    }

    /**
     * What came in, in words.
     * @param string $network One of Page::NETWORKS.
     * @param int $count
     * @param int $amount In atomic units.
     * @param bool $first Whether there were no payments on the network before.
     * @return string
     */
    private static function getMessage(string $network, int $count, int $amount, bool $first): string
    {
        if ($first && $count === 1) {
            return sprintf(
                /* translators: 1: Mainnet or Testnet. 2: An amount, such as "0.01 USDC". */
                __('Your first %1$s payment came in: %2$s', 'wp-x402'),
                Page::getNetworkLabel($network),
                Payment::format($amount)
            );
        }

        return sprintf(
            /* translators: 1: Number of payments. 2: The time. 3: An amount, such as "0.01 USDC". */
            _n('%1$s new payment at %2$s: %3$s', '%1$s new payments at %2$s: %3$s', $count, 'wp-x402'),
            number_format_i18n($count),
            (string)wp_date((string)get_option('time_format')),
            Payment::format($amount)
        );
    }
}
