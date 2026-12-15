<?php

declare(strict_types=1);

namespace WpX402\WpX402\License;

/**
 * The `status` the store answers a license request with.
 * @package WpX402\WpX402\License
 */
enum Status: string
{

    case Deactivated = 'deactivated';
    case Disabled = 'disabled';
    case Expired = 'expired';
    case Invalid = 'invalid';
    case NoActivationsLeft = 'no_activations_left';
    case SiteInactive = 'site_inactive';
    case Valid = 'valid';
}
