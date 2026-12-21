<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Issuance;

use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TokenFactory;

defined('ABSPATH') || exit;

/**
 * A ticket as a plain array for public hooks. The token is left out: it is
 * the entry credential and other code gets the link to the ticket instead,
 * once the ticket page exists.
 */
final class TicketData
{
    /**
     * @return array<string, int|string|null>
     */
    public static function toArray(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'code' => TokenFactory::formatCode($ticket->code),
            'order_id' => $ticket->orderId,
            'order_item_id' => $ticket->orderItemId,
            'unit' => $ticket->unit,
            'product_id' => $ticket->productId,
            'variation_id' => $ticket->variationId,
            'mode' => $ticket->mode->value,
            'valid_from' => $ticket->validFrom?->format(DATE_ATOM),
            'valid_to' => $ticket->validTo?->format(DATE_ATOM),
            'uses_total' => $ticket->usesTotal,
            'uses_left' => $ticket->usesLeft,
            'status' => $ticket->status->value,
            'void_reason' => $ticket->voidReason?->value,
            'holder_name' => $ticket->holderName,
            'holder_email' => $ticket->holderEmail,
        ];
    }
}
