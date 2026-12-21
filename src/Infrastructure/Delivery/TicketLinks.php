<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Delivery;

use Fluko\Tickets\Domain\Ticket\ScanInput;
use Fluko\Tickets\Domain\Ticket\Ticket;

defined('ABSPATH') || exit;

/**
 * Addresses of a ticket. The link works with any permalink setting and
 * never clashes with a page of the shop: it is the front page with the
 * ticket token in a query argument. The same link is the QR code, so a
 * plain phone camera opens the ticket.
 */
final class TicketLinks
{
    public const FORMAT = 'format';
    public const PNG = 'png';
    public const ICS = 'ics';
    public const PDF = 'pdf';

    public static function page(Ticket $ticket): string
    {
        return add_query_arg(ScanInput::QUERY_ARG, $ticket->token, home_url('/'));
    }

    public static function file(Ticket $ticket, string $format): string
    {
        return add_query_arg([ScanInput::QUERY_ARG => $ticket->token, self::FORMAT => $format], home_url('/'));
    }
}
