<?php

declare(strict_types=1);

namespace WpX402\WpX402\Paywall;

/**
 * What keeps the paywall off for every post: the wallet address isn't valid, or the site is on Mainnet without
 * a valid license.
 * @package WpX402\WpX402\Paywall
 */
enum SetupProblem: string
{

    case License = 'license';
    case Wallet = 'wallet';
}
