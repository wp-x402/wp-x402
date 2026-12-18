<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use function esc_html__;

/**
 * A post's paywall setting: follow its categories (the default), or always or never paywall it, whatever its
 * categories say.
 * @package WpX402\WpX402\Paywall
 */
enum PaywallMode: string
{

    case Always = 'always';
    case Follow = 'follow';
    case Never = 'never';

    /**
     * The options for the post's Paywall select, in the order shown.
     * @return array<string, string> Value => label.
     */
    public static function options(): array
    {
        return [
            self::Follow->value => self::Follow->label(),
            self::Always->value => self::Always->label(),
            self::Never->value => self::Never->label(),
        ];
    }

    public function label(): string
    {
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
        return match ($this) {
            self::Always => esc_html__('Always paywall', 'wp-x402'),
            self::Follow => esc_html__('Follow its categories', 'wp-x402'),
            self::Never => esc_html__('Never paywall', 'wp-x402'),
        };
    }
}
