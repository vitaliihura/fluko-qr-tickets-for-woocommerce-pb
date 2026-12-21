<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\CheckIn;

use Fluko\Tickets\Admin\Settings;
use Fluko\Tickets\Domain\CheckIn\Outcome;
use Fluko\Tickets\Domain\CheckIn\Result;
use Fluko\Tickets\Domain\Ticket\Mode;
use Fluko\Tickets\Infrastructure\Delivery\TicketView;

defined('ABSPATH') || exit;

/**
 * The answer to a scan as staff read it at the door: one short status, one
 * line that explains it and the ticket facts that matter there. The scanner
 * shows the texts as they come, so they are translated here.
 */
final class ScanReport
{
    /**
     * @return array{result: string, admitted: bool, tone: string, title: string, note: string, ticket: array<string, mixed>|null}
     */
    public static function of(Outcome $outcome, ?\DateTimeImmutable $lastEntry = null): array
    {
        $ticket = $outcome->ticket;
        $result = $outcome->result;
        $view = $ticket !== null ? TicketView::of($ticket) : null;

        $note = match ($result) {
            Result::Ok => $ticket !== null && $ticket->mode === Mode::Passes
                /* translators: 1: entries left, 2: entries in total. */
                ? sprintf(__('%1$d of %2$d entries left.', 'fluko-qr-tickets-for-woocommerce'), $ticket->usesLeft, $ticket->usesTotal)
                : '',
            Result::AlreadyUsed => $ticket !== null && $lastEntry !== null
                /* translators: %s: date and time of the last entry. */
                ? sprintf(__('Last entry %s.', 'fluko-qr-tickets-for-woocommerce'), TicketView::moment($ticket, $lastEntry))
                : __('No entries left on this ticket.', 'fluko-qr-tickets-for-woocommerce'),
            Result::Void => __('This ticket was cancelled.', 'fluko-qr-tickets-for-woocommerce'),
            Result::NotStarted => $ticket?->validFrom !== null
                /* translators: %s: date and time entry opens. */
                ? sprintf(__('Entry opens %s.', 'fluko-qr-tickets-for-woocommerce'), TicketView::moment($ticket, $ticket->validFrom))
                : '',
            Result::Ended => $ticket?->validTo !== null
                /* translators: %s: date and time the ticket stopped being valid. */
                ? sprintf(__('Valid until %s.', 'fluko-qr-tickets-for-woocommerce'), TicketView::moment($ticket, $ticket->validTo))
                : '',
            Result::WrongProduct => __('This ticket is for another product.', 'fluko-qr-tickets-for-woocommerce'),
            Result::NotFound => __('Check the number or scan the code again.', 'fluko-qr-tickets-for-woocommerce'),
            Result::Undone => __('The entry went back to the ticket.', 'fluko-qr-tickets-for-woocommerce'),
            Result::NothingToUndo => __('This ticket has no entry to take back.', 'fluko-qr-tickets-for-woocommerce'),
        };

        return [
            'result' => $result->value,
            'admitted' => $result->admits(),
            'tone' => self::tone($result),
            'title' => self::title($result),
            'note' => $note,
            'ticket' => $ticket === null || $view === null ? null : [
                'id' => $ticket->id,
                'code' => $view->code,
                'name' => $view->name,
                'holder' => Settings::all()['scanner_names'] ? $ticket->holderName : '',
                'mode' => $ticket->mode->value,
                'uses_left' => $ticket->usesLeft,
                'uses_total' => $ticket->usesTotal,
                'order_id' => $ticket->orderId,
            ],
        ];
    }

    public static function title(Result $result): string
    {
        return match ($result) {
            Result::Ok => __('Admitted', 'fluko-qr-tickets-for-woocommerce'),
            Result::AlreadyUsed => __('Already used', 'fluko-qr-tickets-for-woocommerce'),
            Result::Void => __('Not valid', 'fluko-qr-tickets-for-woocommerce'),
            Result::NotStarted => __('Too early', 'fluko-qr-tickets-for-woocommerce'),
            Result::Ended => __('Expired', 'fluko-qr-tickets-for-woocommerce'),
            Result::WrongProduct => __('Wrong ticket', 'fluko-qr-tickets-for-woocommerce'),
            Result::NotFound => __('Ticket not found', 'fluko-qr-tickets-for-woocommerce'),
            Result::Undone => __('Entry taken back', 'fluko-qr-tickets-for-woocommerce'),
            Result::NothingToUndo => __('Nothing to take back', 'fluko-qr-tickets-for-woocommerce'),
        };
    }

    /**
     * Colour group of the answer: go, stop, or a neutral note.
     */
    public static function tone(Result $result): string
    {
        return match ($result) {
            Result::Ok => 'go',
            Result::Undone, Result::NothingToUndo => 'note',
            default => 'stop',
        };
    }
}
