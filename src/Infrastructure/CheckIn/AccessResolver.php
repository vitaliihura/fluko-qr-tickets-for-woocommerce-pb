<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\CheckIn;

use Fluko\Tickets\Infrastructure\Storage\StaffKeyRepository;

defined('ABSPATH') || exit;

/**
 * Finds out who may check tickets: the signed-in user with the check-in
 * capability first, otherwise the staff key the scanner sent. The key comes
 * in a request header, never in the address, so it stays out of server logs.
 */
final class AccessResolver
{
    public const CAPABILITY = 'fluko_tickets_check_in';

    /** Request header with the staff key, as the scanner page sends it. */
    public const HEADER = 'X-Fluko-Staff-Key';

    /** The last use of a key is written at most this often. */
    private const TOUCH_EVERY = MINUTE_IN_SECONDS;

    public function __construct(private readonly StaffKeyRepository $keys) {}

    public function current(string $secret = ''): ?Access
    {
        $user = wp_get_current_user();

        if ($user->exists() && user_can($user, self::CAPABILITY)) {
            return new Access($user->ID, 0, [], $user->display_name);
        }

        return $secret === '' ? null : $this->byKey($secret);
    }

    public function byKey(string $secret): ?Access
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $key = $this->keys->authenticate($secret, $now);

        if ($key === null) {
            return null;
        }

        if ($key->lastUsedAt === null || $key->lastUsedAt->getTimestamp() < $now->getTimestamp() - self::TOUCH_EVERY) {
            $this->keys->touch($key->id, $now);
        }

        return new Access(0, $key->id, $key->products, $key->label);
    }
}
