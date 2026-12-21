<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\CheckIn;

use Fluko\Tickets\Domain\Ticket\Ticket;

defined('ABSPATH') || exit;

/**
 * What check-in needs from ticket storage. claimUse and releaseUse must be
 * atomic in the storage itself: of two scans of the same single entry ticket
 * at the same moment, exactly one claim succeeds.
 */
interface TicketStore
{
    public function findById(int $id): ?Ticket;

    public function findByToken(string $token): ?Ticket;

    public function findByCode(string $code): ?Ticket;

    /**
     * Takes one entry of a valid ticket. False when none was left or the
     * ticket is not valid any more.
     */
    public function claimUse(int $id): bool;

    /**
     * Gives one entry back to a ticket that is not void. False when the
     * ticket has all its entries already.
     */
    public function releaseUse(int $id): bool;
}
