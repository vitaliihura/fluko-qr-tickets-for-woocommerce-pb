<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

/**
 * Why a ticket was voided. Tickets voided by the order status or by a
 * lowered quantity come back when the order allows them again. A refund of
 * units and a reissue are final; a manual void keeps its unit taken, so the
 * order is not topped up with a new ticket behind the back of the manager.
 */
enum VoidReason: string
{
    case Refund = 'refund';
    case OrderStatus = 'order_status';
    case Manual = 'manual';
    case Reissued = 'reissued';
    /** The quantity of the line was lowered or the line was removed. */
    case Removed = 'removed';

    /**
     * Whether the order coming back to a state that allows the ticket
     * brings it back too.
     */
    public function isRestorable(): bool
    {
        return $this === self::OrderStatus || $this === self::Removed;
    }
}
