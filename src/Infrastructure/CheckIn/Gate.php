<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\CheckIn;

use Fluko\Tickets\Domain\CheckIn\CheckIn;
use Fluko\Tickets\Domain\CheckIn\Outcome;
use Fluko\Tickets\Domain\CheckIn\Result;
use Fluko\Tickets\Extension\PublicHooks;
use Fluko\Tickets\Infrastructure\Issuance\TicketData;
use Fluko\Tickets\Infrastructure\Storage\ScanRepository;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;

defined('ABSPATH') || exit;

/**
 * Check-in as the scanner and the ticket page use it: the domain rules with
 * the products a person may check, the guess pause and the public actions.
 */
final class Gate
{
    public function __construct(
        private readonly CheckIn $checkIn,
        private readonly TicketRepository $tickets,
        private readonly ScanRepository $scans,
        private readonly ScanLimiter $limiter,
    ) {}

    /**
     * @param array<mixed> $picked Products picked on the scanner.
     */
    public function scan(Access $access, string $raw, array $picked = [], string $device = ''): Outcome
    {
        $outcome = $this->checkIn->scan($raw, $access->actor($device), $access->scope($picked));

        if ($outcome->result === Result::NotFound) {
            $this->limiter->missed($access);
        }

        if ($outcome->result === Result::Ok && $outcome->ticket !== null) {
            PublicHooks::action(PublicHooks::CHECKED_IN, TicketData::toArray($outcome->ticket), self::context($access, $device));
        }

        return $outcome;
    }

    /**
     * @param array<mixed> $picked
     */
    public function inspect(Access $access, string $raw, array $picked = []): Outcome
    {
        $outcome = $this->checkIn->inspect($raw, $access->scope($picked));

        if ($outcome->result === Result::NotFound) {
            $this->limiter->missed($access);
        }

        return $outcome;
    }

    /**
     * Takes back the latest entry of a ticket. A key limited to some
     * products cannot touch other tickets, and learns nothing about them.
     */
    public function undo(Access $access, int $ticketId, string $device = ''): Outcome
    {
        $ticket = $this->tickets->findById($ticketId);

        if ($ticket === null || ! $access->allows($ticket)) {
            return new Outcome(Result::NotFound, null);
        }

        $outcome = $this->checkIn->undo($ticketId, $access->actor($device));

        if ($outcome->result === Result::Undone && $outcome->ticket !== null) {
            PublicHooks::action(PublicHooks::CHECK_IN_UNDONE, TicketData::toArray($outcome->ticket), self::context($access, $device));
        }

        return $outcome;
    }

    /**
     * When the ticket last let someone in, for the answer to a second scan.
     */
    public function lastEntry(int $ticketId): ?\DateTimeImmutable
    {
        foreach ($this->scans->forTicket($ticketId, 20) as $scan) {
            if ($scan['result'] === Result::Ok && $scan['undone_at'] === null) {
                return $scan['created_at'];
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $picked
     *
     * @return array{sold: int, arrived: int}
     */
    public function attendance(Access $access, array $picked = []): array
    {
        return $this->tickets->attendance($access->scope($picked));
    }

    /**
     * Products with tickets that this person may check.
     *
     * @return list<array{id: int, name: string}>
     */
    public function products(Access $access): array
    {
        $out = [];

        foreach ($this->tickets->products() as $id => $fallback) {
            if ($access->products !== [] && ! in_array($id, $access->products, true)) {
                continue;
            }

            $product = function_exists('wc_get_product') ? wc_get_product($id) : null;
            $name = $product instanceof \WC_Product ? wp_strip_all_tags($product->get_name()) : $fallback;
            /* translators: %d: product ID. */
            $out[] = ['id' => $id, 'name' => $name !== '' ? $name : sprintf(__('Product #%d', 'fluko-qr-tickets-for-woocommerce'), $id)];
        }

        return $out;
    }

    /**
     * @return array{user_id: int, key_id: int, device: string}
     */
    private static function context(Access $access, string $device): array
    {
        return ['user_id' => $access->userId, 'key_id' => $access->keyId, 'device' => Access::device($device)];
    }
}
