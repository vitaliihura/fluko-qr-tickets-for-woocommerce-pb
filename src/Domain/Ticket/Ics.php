<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

/**
 * A calendar file with one event, RFC 5545. Times go in UTC, so every
 * calendar shows the event at the right local time.
 */
final class Ics
{
    public static function event(string $uid, string $title, \DateTimeImmutable $start, \DateTimeImmutable $end, string $location, string $url, \DateTimeImmutable $stamp): string
    {
        $utc = new \DateTimeZone('UTC');
        $time = static fn(\DateTimeImmutable $at): string => $at->setTimezone($utc)->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Fluko//QR Tickets//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . self::text($uid),
            'DTSTAMP:' . $time($stamp),
            'DTSTART:' . $time($start),
            'DTEND:' . $time($end),
            'SUMMARY:' . self::text($title),
        ];

        if ($location !== '') {
            $lines[] = 'LOCATION:' . self::text($location);
        }

        if ($url !== '') {
            $lines[] = 'URL:' . $url;
        }

        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    /**
     * Escapes a text value: backslash, semicolon, comma and line breaks.
     */
    public static function text(string $value): string
    {
        $value = str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'], $value);

        return $value;
    }

    /**
     * Lines longer than 75 octets continue on the next line after a space,
     * without cutting a UTF-8 character in two.
     */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $parts = [];
        $current = '';

        foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            $limit = $parts === [] ? 75 : 74;

            if (strlen($current . $char) > $limit) {
                $parts[] = $current;
                $current = '';
            }

            $current .= $char;
        }

        $parts[] = $current;

        return implode("\r\n ", $parts);
    }
}
