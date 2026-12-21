<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Product;

defined('ABSPATH') || exit;

/**
 * Problems of the ticket settings of a product, shown on the product screen
 * before anything is sold. Errors mean a value is ignored; warnings mean the
 * tickets work, perhaps not as intended.
 */
enum Issue: string
{
    case EventStartMissing = 'event_start_missing';
    case EventEndBeforeStart = 'event_end_before_start';
    case EventOver = 'event_over';
    case DatesMissing = 'dates_missing';
    case DatesBackwards = 'dates_backwards';
    case DatesOver = 'dates_over';
    case DaysMissing = 'days_missing';
    case EntriesTooFew = 'entries_too_few';

    public function isError(): bool
    {
        return match ($this) {
            self::EventEndBeforeStart, self::DatesBackwards => true,
            default => false,
        };
    }
}
