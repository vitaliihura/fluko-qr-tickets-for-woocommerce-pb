<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

enum Status: string
{
    case Valid = 'valid';
    /** Every entry of the ticket has been used. */
    case Used = 'used';
    /** Cancelled: refund, order status, replaced by a reissue or by hand. */
    case Void = 'void';
}
