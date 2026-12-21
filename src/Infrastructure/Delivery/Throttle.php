<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Delivery;

defined('ABSPATH') || exit;

/**
 * Counts failed ticket lookups per visitor, keyed by a salted hash of the
 * address, so guessing tokens stops early. The address itself is never
 * stored. Only the address the server saw is used: a forwarded header is
 * easy to fake.
 */
final class Throttle
{
    public const LIMIT = 30;
    public const WINDOW = 10 * MINUTE_IN_SECONDS;

    public function blocked(): bool
    {
        return (int) get_transient($this->key()) >= self::LIMIT;
    }

    public function failed(): void
    {
        $key = $this->key();
        set_transient($key, (int) get_transient($key) + 1, self::WINDOW);
    }

    private function key(): string
    {
        $address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

        return 'fluko_tickets_tries_' . substr(hash_hmac('sha256', $address, wp_salt('nonce')), 0, 32);
    }
}
