<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

/**
 * An issued ticket as stored. Times are UTC; null means no limit on that
 * side. The snapshot keeps what the buyer saw at the time of purchase, such
 * as the product name and the event date, so renaming a product later does
 * not change tickets already sold.
 */
final class Ticket
{
    /**
     * The address a ticket keeps once the personal data of the attendee is
     * removed, the same one WordPress gives anonymised emails.
     */
    public const FORGOTTEN_EMAIL = 'deleted@site.invalid';

    /**
     * @param array<string, mixed> $snapshot
     */
    public function __construct(
        public readonly int $id,
        public readonly string $token,
        public readonly string $code,
        public readonly int $orderId,
        public readonly int $orderItemId,
        public readonly int $unit,
        public readonly int $productId,
        public readonly int $variationId,
        public readonly Mode $mode,
        public readonly ?\DateTimeImmutable $validFrom,
        public readonly ?\DateTimeImmutable $validTo,
        public readonly int $usesTotal,
        public readonly int $usesLeft,
        public readonly Status $status,
        public readonly ?VoidReason $voidReason,
        public readonly string $holderName,
        public readonly string $holderEmail,
        public readonly array $snapshot,
        public readonly \DateTimeImmutable $createdAt,
        public readonly \DateTimeImmutable $updatedAt,
    ) {}

    /**
     * The attendee name may change while the ticket is valid and no entry
     * was counted yet, the same rule the repository applies.
     */
    public function nameEditable(): bool
    {
        return $this->status === Status::Valid && $this->usesLeft === $this->usesTotal;
    }

    /**
     * True when the ticket belongs to one of the products, by the product or
     * by its variation. An empty list accepts every product.
     *
     * @param list<int> $products
     */
    public function isFor(array $products): bool
    {
        return $products === []
            || in_array($this->productId, $products, true)
            || ($this->variationId > 0 && in_array($this->variationId, $products, true));
    }

    /**
     * The name and email of the attendee were removed on request or after
     * the event.
     */
    public function isForgotten(): bool
    {
        return $this->holderEmail === self::FORGOTTEN_EMAIL;
    }
}
