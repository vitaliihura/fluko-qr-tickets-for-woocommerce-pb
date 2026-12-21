<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Issuance;

defined('ABSPATH') || exit;

/**
 * One line of an order as the ticket sync sees it.
 */
final class OrderLine
{
    public function __construct(
        public readonly int $itemId,
        public readonly int $quantity,
        /** Units refunded on this line, a positive number. */
        public readonly int $refunded = 0,
        /** False when the product sells without tickets now. */
        public readonly bool $issuesTickets = true,
    ) {}

    /**
     * Units that should hold a ticket while the order is paid.
     */
    public function target(): int
    {
        return max(0, $this->quantity - $this->refunded);
    }
}
