<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\CheckIn;

use Fluko\Tickets\Domain\CheckIn\Actor;
use Fluko\Tickets\Domain\Ticket\Ticket;

defined('ABSPATH') || exit;

/**
 * Who is checking tickets right now: a user with the check-in capability,
 * or a staff key. A key may be limited to some products; a user checks all.
 */
final class Access
{
    /**
     * @param list<int> $products Products the key may check; empty for all.
     */
    public function __construct(
        public readonly int $userId,
        public readonly int $keyId,
        public readonly array $products,
        public readonly string $label,
    ) {}

    public function actor(string $device): Actor
    {
        return new Actor($this->userId, $this->keyId, self::device($device));
    }

    /**
     * Products a scan checks: the ones picked on the scanner, within what
     * the key allows. Picking nothing, or only products outside the key,
     * means everything the key allows.
     *
     * @param array<mixed> $picked
     *
     * @return list<int>
     */
    public function scope(array $picked): array
    {
        $picked = array_values(array_unique(array_filter(array_map('intval', $picked), static fn(int $id): bool => $id > 0)));

        if ($this->products === []) {
            return $picked;
        }

        $within = array_values(array_intersect($picked, $this->products));

        return $within === [] ? $this->products : $within;
    }

    public function allows(Ticket $ticket): bool
    {
        return $ticket->isFor($this->products);
    }

    /**
     * The key of the scan limits: one counter per user or staff key.
     */
    public function subject(): string
    {
        return $this->keyId > 0 ? 'k' . $this->keyId : 'u' . $this->userId;
    }

    /**
     * The device name the scanner reports, kept short and plain for the log.
     */
    public static function device(string $raw): string
    {
        return mb_substr(trim(sanitize_text_field($raw)), 0, 64);
    }
}
