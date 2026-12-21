<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Issuance;

use Fluko\Tickets\Domain\Ticket\VoidReason;

defined('ABSPATH') || exit;

/**
 * One change the sync makes: issue the ticket of a unit, void a ticket or
 * bring a voided one back.
 */
final class Step
{
    private function __construct(
        public readonly Action $action,
        public readonly int $itemId,
        public readonly int $unit,
        public readonly int $ticketId = 0,
        public readonly ?VoidReason $reason = null,
    ) {}

    public static function issue(int $itemId, int $unit): self
    {
        return new self(Action::Issue, $itemId, $unit);
    }

    public static function void(int $itemId, int $unit, int $ticketId, VoidReason $reason): self
    {
        return new self(Action::Void, $itemId, $unit, $ticketId, $reason);
    }

    /**
     * @param VoidReason $reason The reason the ticket was voided for.
     */
    public static function restore(int $itemId, int $unit, int $ticketId, VoidReason $reason): self
    {
        return new self(Action::Restore, $itemId, $unit, $ticketId, $reason);
    }
}
