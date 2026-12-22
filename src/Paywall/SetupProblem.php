<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

use Multicoin\AddressValidator\WalletAddressValidator;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\License\License;
use WpX402\WpX402\Settings\Setting;

/**
 * What keeps the paywall off for every post: the wallet address isn't valid, or the site is on Mainnet without
 * a valid license.
 * @package WpX402\WpX402\Paywall
 */
enum SetupProblem: string
{

    case License = 'license';
    case Wallet = 'wallet';

    /**
     * What's wrong with the settings, if anything.
     * @param mixed $validator The container's WalletAddressValidator.
     * @return self|null
     */
    public static function find(mixed $validator): ?self
    {
        if (!$validator instanceof WalletAddressValidator || !Api::isValidWallet($validator, Setting::getWallet())) {
            return self::Wallet;
        }

        return License::allowsPayments() ? null : self::License;
    }
}
