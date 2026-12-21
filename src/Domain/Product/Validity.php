<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Product;

defined('ABSPATH') || exit;

/**
 * When a visit or pass ticket can be used.
 */
enum Validity: string
{
    /** Until it is used: the safe default. */
    case Unlimited = 'unlimited';
    /** Between two calendar dates of the store, both included. */
    case Dates = 'dates';
    /** A number of days, counting the day of purchase as the first. */
    case Days = 'days';
}
