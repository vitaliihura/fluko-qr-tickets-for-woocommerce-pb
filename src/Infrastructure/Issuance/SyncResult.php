<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Issuance;

defined('ABSPATH') || exit;

/**
 * What one sync of an order changed.
 */
final class SyncResult
{
    public function __construct(
        public readonly int $issued = 0,
        public readonly int $voided = 0,
        public readonly int $restored = 0,
        public readonly int $failed = 0,
    ) {}

    public function changed(): bool
    {
        return $this->issued + $this->voided + $this->restored > 0;
    }
}
