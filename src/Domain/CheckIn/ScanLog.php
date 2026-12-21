<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\CheckIn;

defined('ABSPATH') || exit;

/**
 * Every scan attempt, admitted or not. Unknown codes are kept without a
 * ticket, so a series of guesses stays visible.
 */
interface ScanLog
{
    public function record(?int $ticketId, Result $result, Actor $actor, \DateTimeImmutable $at): int;

    /**
     * The latest admitted scan of the ticket that has not been taken back.
     */
    public function lastUndoable(int $ticketId): ?int;

    /**
     * Marks an admitted scan as taken back. False when it already was.
     */
    public function markUndone(int $scanId, \DateTimeImmutable $at): bool;
}
