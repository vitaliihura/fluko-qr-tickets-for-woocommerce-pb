<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\CheckIn;

defined('ABSPATH') || exit;

/**
 * Who scanned: a WordPress user, or a staff key for people without an
 * account. The device label is what the scanner page reports about itself,
 * so the log tells two entrances apart.
 */
final class Actor
{
    public function __construct(
        public readonly int $userId = 0,
        public readonly int $keyId = 0,
        public readonly string $device = '',
    ) {
        if ($userId < 0 || $keyId < 0) {
            throw new \InvalidArgumentException('Actor ids cannot be negative.');
        }
    }
}
