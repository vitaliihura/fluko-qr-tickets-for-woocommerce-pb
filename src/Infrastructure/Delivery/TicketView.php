<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Delivery;

use Fluko\Tickets\Domain\CheckIn\Admission;
use Fluko\Tickets\Domain\CheckIn\Result;
use Fluko\Tickets\Domain\Product\TicketSettings;
use Fluko\Tickets\Domain\Ticket\Mode;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TokenFactory;

defined('ABSPATH') || exit;

/**
 * What the buyer reads on a ticket, the same on the ticket page, in the
 * email and in the PDF: taken from the snapshot of the purchase, so a
 * renamed product or a moved event setting does not change sold tickets.
 */
final class TicketView
{
    /**
     * @param list<array{0: string, 1: string}> $facts Label and value pairs.
     * @param array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null $event Start and end of an event, for the calendar.
     */
    private function __construct(
        public readonly Ticket $ticket,
        public readonly string $name,
        public readonly string $code,
        public readonly string $state,
        public readonly string $stateText,
        public readonly string $stateNote,
        public readonly array $facts,
        public readonly string $terms,
        public readonly string $venue,
        public readonly ?array $event,
        public readonly string $url,
    ) {}

    public static function of(Ticket $ticket, ?\DateTimeImmutable $now = null): self
    {
        $settings = TicketSettings::fromArray(is_array($ticket->snapshot['settings'] ?? null) ? $ticket->snapshot['settings'] : []);
        $zone = self::zone((string) ($ticket->snapshot['zone'] ?? ''));
        $facts = [];
        $event = null;

        if ($ticket->mode === Mode::Event) {
            $start = $settings->eventStartsAt($zone);

            if ($start !== null) {
                $facts[] = [__('When', 'fluko-qr-tickets-for-woocommerce'), self::when($settings, $start, $zone)];
                $event = [$start, self::eventEnd($settings, $start, $zone)];
            }
        } elseif ($ticket->validTo !== null || $ticket->validFrom !== null) {
            $facts[] = [__('Dates', 'fluko-qr-tickets-for-woocommerce'), self::period($ticket, $zone)];
        }

        if ($settings->venue !== '') {
            $facts[] = [__('Where', 'fluko-qr-tickets-for-woocommerce'), $settings->venue];
        }

        if ($ticket->mode === Mode::Passes) {
            /* translators: 1: entries left, 2: entries in total. */
            $facts[] = [__('Entries', 'fluko-qr-tickets-for-woocommerce'), sprintf(__('%1$d of %2$d left', 'fluko-qr-tickets-for-woocommerce'), $ticket->usesLeft, $ticket->usesTotal)];
        }

        // The attendee name goes last, the ticket page drops it when it shows
        // the name form instead.
        if ($ticket->holderName !== '') {
            $facts[] = [__('Name', 'fluko-qr-tickets-for-woocommerce'), $ticket->holderName];
        }

        [$state, $text, $note] = self::state($ticket, $now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')), $zone);

        return new self(
            $ticket,
            (string) ($ticket->snapshot['name'] ?? ''),
            TokenFactory::formatCode($ticket->code),
            $state,
            $text,
            $note,
            $facts,
            $settings->terms,
            $settings->venue,
            $event,
            TicketLinks::page($ticket),
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string} A state key for styling, a short label and a note.
     */
    private static function state(Ticket $ticket, \DateTimeImmutable $now, \DateTimeZone $zone): array
    {
        return match (Admission::decide($ticket, $now)) {
            Result::Void => ['void', __('Not valid', 'fluko-qr-tickets-for-woocommerce'), __('This ticket was cancelled and lets no one in.', 'fluko-qr-tickets-for-woocommerce')],
            Result::AlreadyUsed => ['used', __('Used', 'fluko-qr-tickets-for-woocommerce'), __('This ticket has already been used.', 'fluko-qr-tickets-for-woocommerce')],
            Result::NotStarted => ['valid', __('Valid', 'fluko-qr-tickets-for-woocommerce'), sprintf(
                /* translators: %s: date and time entry opens. */
                __('Entry opens %s.', 'fluko-qr-tickets-for-woocommerce'),
                self::format($ticket->validFrom ?? $now, $zone),
            )],
            Result::Ended => ['ended', __('Expired', 'fluko-qr-tickets-for-woocommerce'), __('The time to use this ticket is over.', 'fluko-qr-tickets-for-woocommerce')],
            default => ['valid', __('Valid', 'fluko-qr-tickets-for-woocommerce'), __('Show the QR code at the entrance.', 'fluko-qr-tickets-for-woocommerce')],
        };
    }

    private static function when(TicketSettings $settings, \DateTimeImmutable $start, \DateTimeZone $zone): string
    {
        $text = self::format($start, $zone);
        $end = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $settings->eventEnd, $zone);

        if ($end !== false && $end > $start) {
            $sameDay = $end->format('Y-m-d') === $start->format('Y-m-d');
            $text .= ' - ' . ($sameDay ? wp_date((string) get_option('time_format'), $end->getTimestamp(), $zone) : self::format($end, $zone));
        }

        return (string) $text;
    }

    /**
     * The end of an event for the calendar: the set end, or two hours after
     * the start when the event has none.
     */
    private static function eventEnd(TicketSettings $settings, \DateTimeImmutable $start, \DateTimeZone $zone): \DateTimeImmutable
    {
        $end = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $settings->eventEnd, $zone);

        return $end !== false && $end > $start ? $end : $start->modify('+2 hours');
    }

    private static function period(Ticket $ticket, \DateTimeZone $zone): string
    {
        $date = static fn(\DateTimeImmutable $at): string => (string) wp_date((string) get_option('date_format'), $at->getTimestamp(), $zone);

        return match (true) {
            $ticket->validFrom !== null && $ticket->validTo !== null => $date($ticket->validFrom) . ' - ' . $date($ticket->validTo),
            /* translators: %s: last valid date. */
            $ticket->validTo !== null => sprintf(__('until %s', 'fluko-qr-tickets-for-woocommerce'), $date($ticket->validTo)),
            /* translators: %s: first valid date. */
            default => sprintf(__('from %s', 'fluko-qr-tickets-for-woocommerce'), $date($ticket->validFrom ?? new \DateTimeImmutable())),
        };
    }

    /**
     * A moment of the ticket, such as its last entry, in the time zone the
     * ticket was sold in.
     */
    public static function moment(Ticket $ticket, \DateTimeImmutable $at): string
    {
        return self::format($at, self::zone((string) ($ticket->snapshot['zone'] ?? '')));
    }

    private static function format(\DateTimeImmutable $at, \DateTimeZone $zone): string
    {
        return (string) wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $at->getTimestamp(), $zone);
    }

    private static function zone(string $name): \DateTimeZone
    {
        try {
            return $name !== '' ? new \DateTimeZone($name) : wp_timezone();
        } catch (\Exception) {
            return wp_timezone();
        }
    }
}
