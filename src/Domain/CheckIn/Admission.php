<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\CheckIn;

use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;

defined('ABSPATH') || exit;

/**
 * Whether a ticket may enter now. The order of the checks is the order in
 * which staff need the answer: a voided ticket and a ticket for another
 * event are refused before anything else, and a ticket already used says so
 * even after its window closed, because that is the one that hints at a
 * copied code.
 */
final class Admission
{
    /**
     * @param list<int> $products Products this entrance checks; empty for all.
     */
    public static function decide(Ticket $ticket, \DateTimeImmutable $now, array $products = []): Result
    {
        if ($ticket->status === Status::Void) {
            return Result::Void;
        }

        if (! $ticket->isFor($products)) {
            return Result::WrongProduct;
        }

        if ($ticket->status === Status::Used || $ticket->usesLeft < 1) {
            return Result::AlreadyUsed;
        }

        if ($ticket->validFrom !== null && $now < $ticket->validFrom) {
            return Result::NotStarted;
        }

        if ($ticket->validTo !== null && $now > $ticket->validTo) {
            return Result::Ended;
        }

        return Result::Ok;
    }
}
