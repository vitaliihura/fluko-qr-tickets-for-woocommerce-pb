<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\CheckIn;

defined('ABSPATH') || exit;

/**
 * Limits of the scanner per user or staff key: requests a minute, and a
 * pause after a series of codes that match no ticket, which is what
 * guessing short codes looks like. A real entrance stays far below both.
 */
final class ScanLimiter
{
    public const PER_MINUTE = 120;
    public const MISSES = 10;
    public const MISS_WINDOW = 5 * MINUTE_IN_SECONDS;
    public const PAUSE = MINUTE_IN_SECONDS;

    /**
     * Seconds to wait before the next request, 0 when it may go ahead. A
     * request that may go ahead is counted.
     */
    public function take(Access $access): int
    {
        $now = time();
        $until = (int) get_transient($this->key($access, 'pause'));

        if ($until > $now) {
            return $until - $now;
        }

        $minute = intdiv($now, MINUTE_IN_SECONDS);
        $key = $this->key($access, 'm' . $minute);
        $count = (int) get_transient($key);

        if ($count >= self::PER_MINUTE) {
            return ($minute + 1) * MINUTE_IN_SECONDS - $now;
        }

        set_transient($key, $count + 1, 2 * MINUTE_IN_SECONDS);

        return 0;
    }

    /**
     * Counts a code that matched no ticket; the last one of a series starts
     * the pause.
     */
    public function missed(Access $access): void
    {
        $key = $this->key($access, 'miss');
        $misses = (int) get_transient($key) + 1;

        if ($misses < self::MISSES) {
            set_transient($key, $misses, self::MISS_WINDOW);

            return;
        }

        delete_transient($key);
        set_transient($this->key($access, 'pause'), time() + self::PAUSE, self::PAUSE);
    }

    public function reset(Access $access): void
    {
        delete_transient($this->key($access, 'miss'));
        delete_transient($this->key($access, 'pause'));
        delete_transient($this->key($access, 'm' . intdiv(time(), MINUTE_IN_SECONDS)));
    }

    private function key(Access $access, string $part): string
    {
        return 'fluko_tickets_scan_' . $access->subject() . '_' . $part;
    }
}
