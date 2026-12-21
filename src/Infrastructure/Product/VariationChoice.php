<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Product;

defined('ABSPATH') || exit;

/**
 * What a variation of a ticket product does.
 */
enum VariationChoice: string
{
    /** Tickets with the settings of the product. */
    case Inherit = 'inherit';
    /** Tickets with settings of its own, such as another date. */
    case Own = 'own';
    /** No ticket, such as a printed programme sold as a variation. */
    case None = 'none';
}
