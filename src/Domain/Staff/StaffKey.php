<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Staff;

defined('ABSPATH') || exit;

/**
 * Scanner access for people without a WordPress account, such as volunteers
 * at the door. Only a hash of the key is stored; the key itself is shown
 * once, inside the link given to the person.
 */
final class StaffKey
{
    /**
     * @param list<int> $products Products the key may check; empty for all.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $label,
        public readonly array $products,
        public readonly ?\DateTimeImmutable $expiresAt,
        public readonly int $createdBy,
        public readonly \DateTimeImmutable $createdAt,
        public readonly ?\DateTimeImmutable $lastUsedAt,
        public readonly ?\DateTimeImmutable $revokedAt,
    ) {}

    public function isActive(\DateTimeImmutable $now): bool
    {
        return $this->revokedAt === null && ($this->expiresAt === null || $now <= $this->expiresAt);
    }
}
