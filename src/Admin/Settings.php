<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Infrastructure\Privacy\TicketPrivacy;

defined('ABSPATH') || exit;

/**
 * Single source of truth for stored options: defaults live here, and every
 * value passes through sanitize before it reaches the database.
 */
final class Settings
{
    public const OPTION = 'fluko_tickets_options';

    /** Colour of the band on the ticket page and the PDF without a choice. */
    public const COLOR = '#161616';

    /**
     * @return array{delete_data: bool, scanner_names: bool, logo: int, color: string, forget_days: int, started: bool}
     */
    public static function defaults(): array
    {
        return [
            'delete_data' => false,
            // The attendee name on the scanner, so staff can compare it with
            // the person at the door.
            'scanner_names' => true,
            // Image from the media library above the shop name on the ticket
            // page and in the PDF, 0 for none.
            'logo' => 0,
            'color' => self::COLOR,
            // Days after a ticket stops working its attendee name and email
            // are kept for, 0 to keep them with the order.
            'forget_days' => 0,
            // The first steps card on the tickets screen was put away.
            'started' => false,
        ];
    }

    /**
     * Saves the settings form. A value the form does not carry, such as the
     * first steps flag, keeps what was stored.
     *
     * @param mixed $input Raw submitted value.
     *
     * @return array{delete_data: bool, scanner_names: bool, logo: int, color: string, forget_days: int, started: bool}
     */
    public static function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];
        $clean = self::all();

        $clean['delete_data'] = ! empty($input['delete_data']);
        $clean['scanner_names'] = ! empty($input['scanner_names']);
        $logo = absint($input['logo'] ?? 0);
        $clean['logo'] = $logo > 0 && wp_attachment_is_image($logo) ? $logo : 0;
        $color = sanitize_hex_color(is_string($input['color'] ?? null) ? $input['color'] : '');
        $clean['color'] = is_string($color) && strlen($color) === 7 ? strtolower($color) : self::COLOR;
        $days = absint($input['forget_days'] ?? 0);
        $clean['forget_days'] = in_array($days, TicketPrivacy::FORGET_DAYS, true) ? $days : 0;

        if (array_key_exists('started', $input)) {
            $clean['started'] = ! empty($input['started']);
        }

        return $clean;
    }

    /**
     * @return array{delete_data: bool, scanner_names: bool, logo: int, color: string, forget_days: int, started: bool}
     */
    public static function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $color = $stored['color'] ?? null;
        $days = (int) ($stored['forget_days'] ?? 0);

        return [
            'delete_data' => (bool) ($stored['delete_data'] ?? false),
            'scanner_names' => (bool) ($stored['scanner_names'] ?? true),
            'logo' => (int) ($stored['logo'] ?? 0),
            'color' => is_string($color) && preg_match('/^#[0-9a-f]{6}$/', $color) === 1 ? $color : self::COLOR,
            'forget_days' => in_array($days, TicketPrivacy::FORGET_DAYS, true) ? $days : 0,
            'started' => (bool) ($stored['started'] ?? false),
        ];
    }

    /**
     * Stores one value outside the settings form, such as the first steps
     * flag.
     */
    public static function set(string $key, bool|int|string $value): void
    {
        $all = self::all();

        if (! array_key_exists($key, $all)) {
            return;
        }

        $all[$key] = $value;
        update_option(self::OPTION, $all);
    }
}
