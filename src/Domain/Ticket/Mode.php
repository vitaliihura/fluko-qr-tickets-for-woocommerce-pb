<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

/**
 * How a ticket is used. The validity window and the number of entries are
 * worked out from the mode when the ticket is issued, so check-in only
 * compares stored values.
 */
enum Mode: string
{
    /** One entry to a dated event. */
    case Event = 'event';
    /** One entry at any time inside a window, such as a museum or a tour. */
    case Window = 'window';
    /** A set number of entries, such as a pass of ten visits. */
    case Passes = 'passes';
}
