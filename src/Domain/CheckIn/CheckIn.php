<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\CheckIn;

use Fluko\Tickets\Domain\Ticket\ScanInput;
use Fluko\Tickets\Domain\Ticket\Ticket;

defined('ABSPATH') || exit;

/**
 * Scanning a ticket at the entrance and taking a scan back.
 *
 * The decision is made twice on purpose. The first one reads the ticket and
 * explains a refusal. The claim then repeats the essential part inside the
 * storage, atomically: when two entrances scan the same ticket at once, both
 * may pass the first check, but only one claim succeeds, and the other scan
 * reads the ticket again and reports it as used.
 */
final class CheckIn
{
    /** @var \Closure(): \DateTimeImmutable */
    private readonly \Closure $clock;

    /**
     * @param (\Closure(): \DateTimeImmutable)|null $clock Current time in UTC, replaced in tests.
     */
    public function __construct(
        private readonly TicketStore $tickets,
        private readonly ScanLog $log,
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    /**
     * @param list<int> $products Products this entrance checks; empty for all.
     */
    public function scan(string $raw, Actor $actor, array $products = []): Outcome
    {
        $now = ($this->clock)();
        $ticket = $this->find($raw);

        if ($ticket === null) {
            $this->log->record(null, Result::NotFound, $actor, $now);

            return new Outcome(Result::NotFound, null);
        }

        $result = Admission::decide($ticket, $now, $products);

        if ($result === Result::Ok && ! $this->tickets->claimUse($ticket->id)) {
            // Another scan took the last entry, or the ticket was voided,
            // between the read and the claim. The fresh state explains which.
            $ticket = $this->tickets->findById($ticket->id) ?? $ticket;
            $result = Admission::decide($ticket, $now, $products);
            $result = $result === Result::Ok ? Result::AlreadyUsed : $result;
        } elseif ($result === Result::Ok) {
            $ticket = $this->tickets->findById($ticket->id) ?? $ticket;
        }

        $this->log->record($ticket->id, $result, $actor, $now);

        return new Outcome($result, $ticket);
    }

    /**
     * What a scan would answer now, without taking an entry or writing the
     * log: for a look at a ticket before letting someone in.
     *
     * @param list<int> $products Products this entrance checks; empty for all.
     */
    public function inspect(string $raw, array $products = []): Outcome
    {
        $ticket = $this->find($raw);

        return $ticket === null
            ? new Outcome(Result::NotFound, null)
            : new Outcome(Admission::decide($ticket, ($this->clock)(), $products), $ticket);
    }

    /**
     * Takes back the latest admitted scan of a ticket, for a scan made by
     * mistake. The entry returns to the ticket.
     */
    public function undo(int $ticketId, Actor $actor): Outcome
    {
        $now = ($this->clock)();
        $ticket = $this->tickets->findById($ticketId);

        if ($ticket === null) {
            return new Outcome(Result::NotFound, null);
        }

        $scanId = $this->log->lastUndoable($ticketId);

        if ($scanId === null || ! $this->tickets->releaseUse($ticketId)) {
            return new Outcome(Result::NothingToUndo, $ticket);
        }

        // Two undos at once both release an entry only if two were taken;
        // each then marks its own scan, the loop finds the next one.
        for ($attempt = 0; $scanId !== null && $attempt < 3; $attempt++) {
            if ($this->log->markUndone($scanId, $now)) {
                break;
            }

            $scanId = $this->log->lastUndoable($ticketId);
        }

        $this->log->record($ticketId, Result::Undone, $actor, $now);

        return new Outcome(Result::Undone, $this->tickets->findById($ticketId) ?? $ticket);
    }

    private function find(string $raw): ?Ticket
    {
        $input = ScanInput::parse($raw);

        if ($input === null) {
            return null;
        }

        return $input->token !== null
            ? $this->tickets->findByToken($input->token)
            : $this->tickets->findByCode((string) $input->code);
    }
}
