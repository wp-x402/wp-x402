<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WpX402\WpX402\Settings\Setting;
use function time;
use function wp_clear_scheduled_hook;
use function wp_next_scheduled;
use function wp_schedule_event;

/**
 * Re-checks the license with the store once a day, so a renewal, cancellation or expiry shows up on its own.
 * @package WpX402\WpX402\License
 */
class Cron extends AbstractHookProvider
{

    public const string HOOK = 'wp_x402_license_check';
    public const string RECURRENCE = 'daily';

    /**
     * Stop the daily check (on plugin deactivation).
     */
    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'schedule']);
        $this->addAction(self::HOOK, [$this, 'check']);
    }

    /**
     * Schedule the daily check.
     */
    protected function schedule(): void
    {
        if (wp_next_scheduled(self::HOOK) !== false) {
            return;
        }

        wp_schedule_event(time(), self::RECURRENCE, self::HOOK);
    }

    /**
     * Ask the store about the saved key and save its answer, with any new messages from wp-x402.com when the site
     * shows them. A failed request leaves the license as it was.
     */
    protected function check(): void
    {
        $key = License::getKey();
        if ($key === '') {
            return;
        }

        $showMessages = Setting::showMessages();
        if (!$showMessages) {
            Messages::clear();
        }
        $answer = new Client()->check($key, $showMessages ? Messages::getLastId() : null);
        if ($answer === null) {
            return;
        }

        License::save($key, $answer);
        if ($showMessages) {
            Messages::add($answer->messages, $answer->messagesEnded);
        }
    }
}
