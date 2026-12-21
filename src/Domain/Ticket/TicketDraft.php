<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

/**
 * Everything needed to issue one ticket for one unit of an order line. The
 * token and the short code are added by the store at the time of writing.
 */
final class TicketDraft
{
    /**
     * @param array<string, mixed> $snapshot
     */
    public function __construct(
        public readonly int $orderId,
        public readonly int $orderItemId,
        public readonly int $unit,
        public readonly int $productId,
        public readonly int $variationId,
        public readonly Mode $mode,
        public readonly ?\DateTimeImmutable $validFrom = null,
        public readonly ?\DateTimeImmutable $validTo = null,
        public readonly int $uses = 1,
        public readonly string $holderName = '',
        public readonly string $holderEmail = '',
        public readonly array $snapshot = [],
    ) {
        if ($orderId < 1 || $orderItemId < 1 || $productId < 1) {
            throw new \InvalidArgumentException('A ticket needs an order, an order line and a product.');
        }

        if ($unit < 1 || $unit > 65535) {
            throw new \InvalidArgumentException('The unit number is out of range.');
        }

        if ($uses < 1 || $uses > 65535 || ($mode !== Mode::Passes && $uses !== 1)) {
            throw new \InvalidArgumentException('Only passes have more than one entry, at most 65535.');
        }

        if ($validFrom !== null && $validTo !== null && $validTo < $validFrom) {
            throw new \InvalidArgumentException('The validity window ends before it starts.');
        }
    }
}
