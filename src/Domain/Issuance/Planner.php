<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Issuance;

use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\VoidReason;

defined('ABSPATH') || exit;

/**
 * Works out what the tickets of an order should become. The same rules
 * serve every event of the order: payment, status change, refund, edit,
 * trash and the daily self check. Running it twice changes nothing the
 * second time.
 *
 * Per line, a paid order holds one ticket per unit not refunded. Tickets
 * voided by hand keep their unit taken. When units are missing, tickets
 * voided by the order status or a lowered quantity come back first, new
 * ones are issued after them. When there are too many, unused tickets go
 * first, the highest unit first.
 */
final class Planner
{
    /**
     * @param list<OrderLine> $lines
     * @param list<Ticket> $tickets Every ticket of the order.
     * @param bool $paid Whether the order status counts as paid.
     *
     * @return list<Step>
     */
    public function plan(array $lines, array $tickets, bool $paid): array
    {
        $byLine = [];

        foreach ($tickets as $ticket) {
            $byLine[$ticket->orderItemId][] = $ticket;
        }

        $steps = [];

        foreach ($lines as $line) {
            $steps = [...$steps, ...$this->line($line, $byLine[$line->itemId] ?? [], $paid)];
            unset($byLine[$line->itemId]);
        }

        // Lines removed from the order.
        foreach ($byLine as $itemId => $orphans) {
            $steps = [...$steps, ...$this->line(new OrderLine((int) $itemId, 0, 0, false), $orphans, $paid)];
        }

        return $steps;
    }

    /**
     * @param list<Ticket> $tickets
     *
     * @return list<Step>
     */
    private function line(OrderLine $line, array $tickets, bool $paid): array
    {
        $target = $paid ? $line->target() : 0;
        $live = array_values(array_filter($tickets, static fn(Ticket $t): bool => $t->status !== Status::Void));
        $manual = array_values(array_filter($tickets, static fn(Ticket $t): bool => $t->status === Status::Void && $t->voidReason === VoidReason::Manual));
        $taken = count($live) + count($manual);

        if ($taken > $target) {
            // Manual voids absorb the excess first: a ticket voided by hand
            // and then refunded needs no second ticket voided.
            return $this->trim($line, $live, max(0, count($live) - $target), $paid);
        }

        $steps = [];
        $missing = $target - $taken;
        $restorable = array_values(array_filter(
            $tickets,
            static fn(Ticket $t): bool => $t->status === Status::Void && $t->voidReason !== null && $t->voidReason->isRestorable(),
        ));
        usort($restorable, static fn(Ticket $a, Ticket $b): int => $a->unit <=> $b->unit);

        foreach (array_slice($restorable, 0, $missing) as $ticket) {
            $steps[] = Step::restore($line->itemId, $ticket->unit, $ticket->id, $ticket->voidReason ?? VoidReason::OrderStatus);
            $missing--;
        }

        if ($missing > 0 && $line->issuesTickets) {
            $next = $tickets === [] ? 1 : max(array_map(static fn(Ticket $t): int => $t->unit, $tickets)) + 1;

            for ($i = 0; $i < $missing; $i++) {
                $steps[] = Step::issue($line->itemId, $next + $i);
            }
        }

        return $steps;
    }

    /**
     * Voids $count live tickets of the line.
     *
     * @param list<Ticket> $live
     *
     * @return list<Step>
     */
    private function trim(OrderLine $line, array $live, int $count, bool $paid): array
    {
        if ($count <= 0) {
            return [];
        }

        $reason = match (true) {
            ! $paid => VoidReason::OrderStatus,
            $line->refunded > 0 => VoidReason::Refund,
            default => VoidReason::Removed,
        };

        // Unused first, then partly used, then used; the highest unit first.
        usort($live, static function (Ticket $a, Ticket $b): int {
            $rank = static fn(Ticket $t): int => match (true) {
                $t->status === Status::Valid && $t->usesLeft === $t->usesTotal => 0,
                $t->status === Status::Valid => 1,
                default => 2,
            };

            return [$rank($a), -$a->unit] <=> [$rank($b), -$b->unit];
        });

        return array_map(
            static fn(Ticket $t): Step => Step::void($line->itemId, $t->unit, $t->id, $reason),
            array_slice($live, 0, $count),
        );
    }
}
