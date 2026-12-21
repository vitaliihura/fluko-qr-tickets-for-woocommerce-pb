<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Domain\Product\Issue;
use Fluko\Tickets\Domain\Product\TicketSettings;
use Fluko\Tickets\Domain\Product\Validity;
use Fluko\Tickets\Domain\CheckIn\Result;
use Fluko\Tickets\Domain\Ticket\Mode;
use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\VoidReason;
use Fluko\Tickets\Infrastructure\Product\VariationChoice;

defined('ABSPATH') || exit;

/**
 * Words of the admin screens for the values of the domain, in one place so
 * the product tab, the variation rows and the product list say the same.
 */
final class Labels
{
    /**
     * @return array<string, string>
     */
    public static function modes(): array
    {
        return [
            Mode::Event->value => __('Event on a date', 'fluko-qr-tickets-for-woocommerce'),
            Mode::Window->value => __('Single visit', 'fluko-qr-tickets-for-woocommerce'),
            Mode::Passes->value => __('Pass with several entries', 'fluko-qr-tickets-for-woocommerce'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function validities(): array
    {
        return [
            Validity::Unlimited->value => __('Until used', 'fluko-qr-tickets-for-woocommerce'),
            Validity::Dates->value => __('Between dates', 'fluko-qr-tickets-for-woocommerce'),
            Validity::Days->value => __('Days from purchase', 'fluko-qr-tickets-for-woocommerce'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function variationChoices(): array
    {
        return [
            VariationChoice::Inherit->value => __('Same as the product', 'fluko-qr-tickets-for-woocommerce'),
            VariationChoice::Own->value => __('Own ticket settings', 'fluko-qr-tickets-for-woocommerce'),
            VariationChoice::None->value => __('No ticket', 'fluko-qr-tickets-for-woocommerce'),
        ];
    }

    public static function issue(Issue $issue): string
    {
        return match ($issue) {
            Issue::EventStartMissing => __('The event has no start date. Tickets are valid at any time until used.', 'fluko-qr-tickets-for-woocommerce'),
            Issue::EventEndBeforeStart => __('The event ends before it starts. The end is ignored: entry is open until the end of the start day.', 'fluko-qr-tickets-for-woocommerce'),
            Issue::EventOver => __('The event is over. Tickets sold now cannot be used.', 'fluko-qr-tickets-for-woocommerce'),
            Issue::DatesMissing => __('No dates are set. Tickets are valid at any time until used.', 'fluko-qr-tickets-for-woocommerce'),
            Issue::DatesBackwards => __('The last day is before the first one. The last day is ignored.', 'fluko-qr-tickets-for-woocommerce'),
            Issue::DatesOver => __('The last valid day has passed. Tickets sold now cannot be used.', 'fluko-qr-tickets-for-woocommerce'),
            Issue::DaysMissing => __('The number of days is not set. Tickets are valid at any time until used.', 'fluko-qr-tickets-for-woocommerce'),
            Issue::EntriesTooFew => __('A pass with one entry works like a single visit ticket.', 'fluko-qr-tickets-for-woocommerce'),
        };
    }

    /**
     * @return array{0: string, 1: string} Badge tone (ok, plain, error) and text.
     */
    public static function status(Status $status): array
    {
        return match ($status) {
            Status::Valid => ['ok', __('Valid', 'fluko-qr-tickets-for-woocommerce')],
            Status::Used => ['plain', __('Used', 'fluko-qr-tickets-for-woocommerce')],
            Status::Void => ['error', __('Void', 'fluko-qr-tickets-for-woocommerce')],
        };
    }

    public static function mode(Mode $mode): string
    {
        return self::modes()[$mode->value] ?? $mode->value;
    }

    /**
     * Scan results in the log of the ticket screen and in the CSV.
     */
    public static function result(Result $result): string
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

    public static function voidReason(VoidReason $reason): string
    {
        return match ($reason) {
            VoidReason::Refund => __('Refunded', 'fluko-qr-tickets-for-woocommerce'),
            VoidReason::OrderStatus => __('Order not paid', 'fluko-qr-tickets-for-woocommerce'),
            VoidReason::Manual => __('Voided by hand', 'fluko-qr-tickets-for-woocommerce'),
            VoidReason::Reissued => __('Replaced by a new ticket', 'fluko-qr-tickets-for-woocommerce'),
            VoidReason::Removed => __('Removed from the order', 'fluko-qr-tickets-for-woocommerce'),
        };
    }

    /**
     * One line about the settings for the product list.
     */
    public static function summary(TicketSettings $settings, \DateTimeZone $zone): string
    {
        if ($settings->mode === Mode::Event) {
            $start = $settings->eventStartsAt($zone);

            return $start === null
                ? __('Event, no date', 'fluko-qr-tickets-for-woocommerce')
                : (string) wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $start->getTimestamp(), $zone);
        }

        $kind = $settings->mode === Mode::Passes
            /* translators: %d: number of entries of a pass. */
            ? sprintf(_n('Pass, %d entry', 'Pass, %d entries', $settings->entries, 'fluko-qr-tickets-for-woocommerce'), $settings->entries)
            : __('Single visit', 'fluko-qr-tickets-for-woocommerce');

        $limit = match ($settings->validity) {
            Validity::Unlimited => '',
            /* translators: %d: number of days a ticket stays valid. */
            Validity::Days => sprintf(_n('%d day', '%d days', $settings->validDays, 'fluko-qr-tickets-for-woocommerce'), $settings->validDays),
            Validity::Dates => $settings->validTo !== ''
                /* translators: %s: last valid date. */
                ? sprintf(__('until %s', 'fluko-qr-tickets-for-woocommerce'), self::date($settings->validTo, $zone))
                /* translators: %s: first valid date. */
                : sprintf(__('from %s', 'fluko-qr-tickets-for-woocommerce'), self::date($settings->validFrom, $zone)),
        };

        return $limit === '' ? $kind : $kind . ', ' . $limit;
    }

    private static function date(string $date, \DateTimeZone $zone): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $zone);

        return $parsed === false ? $date : (string) wp_date((string) get_option('date_format'), $parsed->getTimestamp(), $zone);
    }
}
