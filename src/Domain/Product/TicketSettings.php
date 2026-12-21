<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Product;

use Fluko\Tickets\Domain\Ticket\Mode;

defined('ABSPATH') || exit;

/**
 * Ticket settings of a product or a variation.
 *
 * Dates and times are kept as the store clock shows them, 2026-12-24 19:00,
 * and turned into instants only when a ticket is issued, with the time zone
 * of the store at that moment. An event at seven in the evening stays at
 * seven when the store changes its time zone setting.
 */
final class TicketSettings
{
    public const DEFAULT_ENTRY_OPENS = 120;
    public const MAX_ENTRY_OPENS = 10080;
    public const MAX_ENTRIES = 65535;
    public const MAX_DAYS = 3660;

    private const DATETIME = '!Y-m-d\TH:i';
    private const DATE = '!Y-m-d';

    public function __construct(
        public readonly Mode $mode = Mode::Event,
        public readonly string $eventStart = '',
        public readonly string $eventEnd = '',
        public readonly int $entryOpens = self::DEFAULT_ENTRY_OPENS,
        public readonly string $venue = '',
        public readonly Validity $validity = Validity::Unlimited,
        public readonly string $validFrom = '',
        public readonly string $validTo = '',
        public readonly int $validDays = 0,
        public readonly int $entries = 10,
        public readonly string $terms = '',
    ) {}

    /**
     * Settings from stored or submitted values. Anything malformed falls
     * back to the default of its field instead of failing.
     *
     * @param array<array-key, mixed> $values
     */
    public static function fromArray(array $values): self
    {
        $text = static fn(string $key, int $max): string => mb_substr(trim(is_scalar($values[$key] ?? null) ? (string) $values[$key] : ''), 0, $max);
        $int = static fn(string $key, int $default, int $min, int $max): int => is_numeric($values[$key] ?? null)
            ? max($min, min($max, (int) $values[$key]))
            : $default;

        return new self(
            mode: Mode::tryFrom($text('mode', 10)) ?? Mode::Event,
            eventStart: self::datetime($text('event_start', 16)),
            eventEnd: self::datetime($text('event_end', 16)),
            entryOpens: $int('entry_opens', self::DEFAULT_ENTRY_OPENS, 0, self::MAX_ENTRY_OPENS),
            venue: $text('venue', 200),
            validity: Validity::tryFrom($text('validity', 10)) ?? Validity::Unlimited,
            validFrom: self::date($text('valid_from', 10)),
            validTo: self::date($text('valid_to', 10)),
            validDays: $int('valid_days', 0, 0, self::MAX_DAYS),
            entries: $int('entries', 10, 1, self::MAX_ENTRIES),
            terms: $text('terms', 1000),
        );
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode->value,
            'event_start' => $this->eventStart,
            'event_end' => $this->eventEnd,
            'entry_opens' => $this->entryOpens,
            'venue' => $this->venue,
            'validity' => $this->validity->value,
            'valid_from' => $this->validFrom,
            'valid_to' => $this->validTo,
            'valid_days' => $this->validDays,
            'entries' => $this->entries,
            'terms' => $this->terms,
        ];
    }

    /**
     * Entries of one ticket: several for a pass, one otherwise.
     */
    public function uses(): int
    {
        return $this->mode === Mode::Passes ? $this->entries : 1;
    }

    /**
     * The window in which a ticket bought at $purchasedAt can enter, in
     * UTC. Null on a side means no limit. Values flagged as errors are left
     * out, so the window never ends before it starts.
     *
     * @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable}
     */
    public function window(\DateTimeImmutable $purchasedAt, \DateTimeZone $zone): array
    {
        $utc = new \DateTimeZone('UTC');

        if ($this->mode === Mode::Event) {
            $start = self::parse(self::DATETIME, $this->eventStart, $zone);

            if ($start === null) {
                return [null, null];
            }

            $end = self::parse(self::DATETIME, $this->eventEnd, $zone);
            $end = $end !== null && $end >= $start ? $end : $start->setTime(23, 59, 59);

            // Minutes before the start are counted on the UTC clock, so a night
            // with a daylight saving change does not move the opening.
            return [$start->setTimezone($utc)->modify('-' . $this->entryOpens . ' minutes'), $end->setTimezone($utc)];
        }

        if ($this->validity === Validity::Dates) {
            $from = self::parse(self::DATE, $this->validFrom, $zone);
            $to = self::parse(self::DATE, $this->validTo, $zone)?->setTime(23, 59, 59);

            if ($from !== null && $to !== null && $to < $from) {
                $to = null;
            }

            return [$from?->setTimezone($utc), $to?->setTimezone($utc)];
        }

        if ($this->validity === Validity::Days && $this->validDays > 0) {
            $local = $purchasedAt->setTimezone($zone);
            $to = $local->modify('+' . ($this->validDays - 1) . ' days')->setTime(23, 59, 59);

            return [$purchasedAt->setTimezone($utc), $to->setTimezone($utc)];
        }

        return [null, null];
    }

    /**
     * @return list<Issue>
     */
    public function issues(\DateTimeImmutable $now, \DateTimeZone $zone): array
    {
        $issues = [];

        if ($this->mode === Mode::Event) {
            $start = self::parse(self::DATETIME, $this->eventStart, $zone);
            $end = self::parse(self::DATETIME, $this->eventEnd, $zone);

            if ($start === null) {
                $issues[] = Issue::EventStartMissing;
            } elseif ($end !== null && $end < $start) {
                $issues[] = Issue::EventEndBeforeStart;
            }

            [, $closes] = $this->window($now, $zone);

            if ($closes !== null && $closes < $now) {
                $issues[] = Issue::EventOver;
            }

            return $issues;
        }

        if ($this->mode === Mode::Passes && $this->entries < 2) {
            $issues[] = Issue::EntriesTooFew;
        }

        if ($this->validity === Validity::Dates) {
            $from = self::parse(self::DATE, $this->validFrom, $zone);
            $to = self::parse(self::DATE, $this->validTo, $zone);

            if ($from === null && $to === null) {
                $issues[] = Issue::DatesMissing;
            } elseif ($from !== null && $to !== null && $to < $from) {
                $issues[] = Issue::DatesBackwards;
            } elseif ($to !== null && $to->setTime(23, 59, 59) < $now) {
                $issues[] = Issue::DatesOver;
            }
        }

        if ($this->validity === Validity::Days && $this->validDays < 1) {
            $issues[] = Issue::DaysMissing;
        }

        return $issues;
    }

    /**
     * The event start as an instant, for display and sorting.
     */
    public function eventStartsAt(\DateTimeZone $zone): ?\DateTimeImmutable
    {
        return self::parse(self::DATETIME, $this->eventStart, $zone);
    }

    private static function datetime(string $value): string
    {
        // Browsers send datetime-local with a T; seconds are dropped.
        $value = str_replace(' ', 'T', substr($value, 0, 16));

        return self::parse(self::DATETIME, $value, new \DateTimeZone('UTC')) !== null ? $value : '';
    }

    private static function date(string $value): string
    {
        return self::parse(self::DATE, $value, new \DateTimeZone('UTC')) !== null ? $value : '';
    }

    private static function parse(string $format, string $value, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat($format, $value, $zone);
        $errors = \DateTimeImmutable::getLastErrors();

        // createFromFormat rolls 2026-02-30 over to March; such dates are
        // refused instead. PHP 8.2 returns false here when nothing went wrong.
        if ($parsed === false || (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return $parsed;
    }
}
