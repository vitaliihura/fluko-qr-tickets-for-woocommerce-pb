<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Issuance;

use Fluko\Tickets\Domain\Issuance\Action;
use Fluko\Tickets\Domain\Issuance\OrderLine;
use Fluko\Tickets\Domain\Issuance\Planner;
use Fluko\Tickets\Domain\Issuance\Step;
use Fluko\Tickets\Domain\Product\TicketSettings;
use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TicketDraft;
use Fluko\Tickets\Domain\Ticket\VoidReason;
use Fluko\Tickets\Extension\PublicHooks;
use Fluko\Tickets\Infrastructure\Delivery\Mail\TicketMailer;
use Fluko\Tickets\Infrastructure\Product\ProductTickets;
use Fluko\Tickets\Infrastructure\Storage\StorageError;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\Log\Logger;

defined('ABSPATH') || exit;

/**
 * Brings the tickets of an order in line with the order: issues, voids and
 * restores them as the planner says, leaves a note on the order and fires
 * the public hooks. Every order event and the daily self check end here.
 */
final class TicketSync
{
    private const LOCK_WAIT = 10;

    public function __construct(
        private readonly TicketRepository $repository,
        private readonly ProductTickets $products,
        private readonly Planner $planner,
        private readonly Logger $logger,
        private readonly ?TicketMailer $mailer = null,
    ) {}

    /**
     * @param bool $gone The order is being deleted: every ticket is voided.
     */
    public function sync(\WC_Order $order, bool $gone = false): SyncResult
    {
        $locked = $this->lock($order->get_id());

        try {
            $result = $this->apply($order, $this->steps($order, $gone));
        } finally {
            if ($locked) {
                $this->unlock($order->get_id());
            }
        }

        // New tickets go to the customer at once, outside the lock: the PDF
        // takes a moment to build.
        if ($result->issued > 0 && ! $gone && $this->mailer !== null) {
            $this->deliver($order);
        }

        return $result;
    }

    private function deliver(\WC_Order $order): void
    {
        try {
            $sent = $this->mailer?->send($order) ?? false;
        } catch (\Throwable $error) {
            $this->logger->error('The tickets email could not be sent.', ['order' => $order->get_id(), 'error' => $error->getMessage()]);
            $sent = false;
        }

        if ($sent) {
            $order->add_order_note(__('QR tickets sent to the customer by email.', 'fluko-qr-tickets-for-woocommerce'));
        }
    }

    /**
     * The steps a sync would take now, without taking them. Used by the self
     * check and by the order screen to tell whether the order is in line.
     *
     * @return list<Step>
     */
    public function steps(\WC_Order $order, bool $gone = false): array
    {
        $lines = [];

        foreach ($this->lines($order) as $itemId => [$item, $settings]) {
            $lines[] = new OrderLine(
                $itemId,
                (int) $item->get_quantity(),
                (int) abs((int) $order->get_qty_refunded_for_item($itemId)),
                $settings !== null,
            );
        }

        return $this->planner->plan($lines, $this->repository->forOrder($order->get_id()), ! $gone && $order->is_paid());
    }

    /**
     * Voids one ticket by hand. The unit stays taken, so the order gets no
     * new ticket in its place.
     */
    public function voidManually(Ticket $ticket, ?\WC_Order $order): bool
    {
        if (! $this->repository->void($ticket->id, VoidReason::Manual)) {
            return false;
        }

        $this->announce(PublicHooks::VOIDED, $ticket->id, $order, VoidReason::Manual->value);

        return true;
    }

    /**
     * Brings back a ticket voided by hand, then syncs the order in case it
     * holds more tickets than paid units now.
     */
    public function restoreManual(Ticket $ticket, \WC_Order $order): bool
    {
        if (! $this->repository->restore($ticket->id, VoidReason::Manual)) {
            return false;
        }

        $this->announce(PublicHooks::RESTORED, $ticket->id, $order, VoidReason::Manual->value);
        $this->sync($order);

        return true;
    }

    /**
     * Replaces a ticket with a new one with a fresh token and code, for a
     * code that leaked or a ticket sent to the wrong person.
     */
    public function reissue(Ticket $ticket, \WC_Order $order): ?Ticket
    {
        if ($ticket->status === Status::Void || ! $order->is_paid()) {
            return null;
        }

        $known = array_map(static fn(Ticket $t): int => $t->id, $this->repository->forOrder($order->get_id()));

        if (! $this->repository->void($ticket->id, VoidReason::Reissued)) {
            return null;
        }

        $this->announce(PublicHooks::VOIDED, $ticket->id, $order, VoidReason::Reissued->value);
        $this->sync($order);

        foreach ($this->repository->forOrder($order->get_id()) as $fresh) {
            if ($fresh->orderItemId === $ticket->orderItemId && ! in_array($fresh->id, $known, true)) {
                return $fresh;
            }
        }

        return null;
    }

    /**
     * @param list<Step> $steps
     */
    private function apply(\WC_Order $order, array $steps): SyncResult
    {
        if ($steps === []) {
            return new SyncResult();
        }

        $lines = $this->lines($order);
        $issued = $voided = $restored = $failed = 0;

        foreach ($steps as $step) {
            $reason = $step->reason ?? VoidReason::OrderStatus;

            try {
                if ($step->action === Action::Issue) {
                    $issued += $this->issue($order, $step, $lines[$step->itemId] ?? null) ? 1 : 0;
                } elseif ($step->action === Action::Void && $this->repository->void($step->ticketId, $reason)) {
                    $this->announce(PublicHooks::VOIDED, $step->ticketId, $order, $reason->value);
                    $voided++;
                } elseif ($step->action === Action::Restore && $this->repository->restore($step->ticketId, $reason)) {
                    $this->announce(PublicHooks::RESTORED, $step->ticketId, $order, $reason->value);
                    $restored++;
                }
            } catch (StorageError $error) {
                $failed++;
                $this->logger->critical('A ticket of the order could not be written.', [
                    'order' => $order->get_id(),
                    'item' => $step->itemId,
                    'unit' => $step->unit,
                    'action' => $step->action->value,
                    'exception' => $error,
                ]);
            }
        }

        $result = new SyncResult($issued, $voided, $restored, $failed);
        $this->note($order, $result);

        return $result;
    }

    /**
     * @param array{0: \WC_Order_Item_Product, 1: ?TicketSettings}|null $line
     */
    private function issue(\WC_Order $order, Step $step, ?array $line): bool
    {
        [$item, $settings] = $line ?? [null, null];

        if ($item === null || $settings === null) {
            return false;
        }

        $paidAt = $order->get_date_paid() ?? $order->get_date_created();
        $purchased = new \DateTimeImmutable('@' . ($paidAt !== null ? $paidAt->getTimestamp() : time()));
        [$from, $to] = $settings->window($purchased, wp_timezone());

        $ticket = $this->repository->issue(new TicketDraft(
            orderId: $order->get_id(),
            orderItemId: $step->itemId,
            unit: $step->unit,
            productId: (int) $item->get_product_id(),
            variationId: (int) $item->get_variation_id(),
            mode: $settings->mode,
            validFrom: $from,
            validTo: $to,
            uses: $settings->uses(),
            holderEmail: (string) $order->get_billing_email(),
            snapshot: [
                'name' => wp_strip_all_tags($item->get_name()),
                'zone' => wp_timezone_string(),
                'settings' => $settings->toArray(),
            ],
        ));

        PublicHooks::action(PublicHooks::ISSUED, TicketData::toArray($ticket), $order);

        return true;
    }

    /**
     * Lines of the order with the settings their tickets get, keyed by item.
     *
     * @return array<int, array{0: \WC_Order_Item_Product, 1: ?TicketSettings}>
     */
    private function lines(\WC_Order $order): array
    {
        $lines = [];

        foreach ($order->get_items('line_item') as $itemId => $item) {
            if (! $item instanceof \WC_Order_Item_Product) {
                continue;
            }

            $product = $item->get_product();
            $lines[(int) $itemId] = [$item, $product instanceof \WC_Product ? $this->products->resolve($product) : null];
        }

        return $lines;
    }

    private function announce(string $hook, int $ticketId, ?\WC_Order $order, string $reason): void
    {
        $ticket = $this->repository->findById($ticketId);

        if ($ticket !== null) {
            PublicHooks::action($hook, TicketData::toArray($ticket), $reason, $order);
        }
    }

    private function note(\WC_Order $order, SyncResult $result): void
    {
        $parts = array_filter([
            /* translators: %d: number of tickets. */
            $result->issued > 0 ? sprintf(_n('%d ticket issued', '%d tickets issued', $result->issued, 'fluko-qr-tickets-for-woocommerce'), $result->issued) : '',
            /* translators: %d: number of tickets. */
            $result->voided > 0 ? sprintf(_n('%d ticket voided', '%d tickets voided', $result->voided, 'fluko-qr-tickets-for-woocommerce'), $result->voided) : '',
            /* translators: %d: number of tickets. */
            $result->restored > 0 ? sprintf(_n('%d ticket restored', '%d tickets restored', $result->restored, 'fluko-qr-tickets-for-woocommerce'), $result->restored) : '',
            /* translators: %d: number of tickets. */
            $result->failed > 0 ? sprintf(_n('%d ticket could not be saved, see the plugin log', '%d tickets could not be saved, see the plugin log', $result->failed, 'fluko-qr-tickets-for-woocommerce'), $result->failed) : '',
        ]);

        if ($parts !== []) {
            /* translators: %s: what changed, for example "2 tickets issued". */
            $order->add_order_note(sprintf(__('QR tickets: %s.', 'fluko-qr-tickets-for-woocommerce'), implode(', ', $parts)));
        }
    }

    private function lock(int $orderId): bool
    {
        global $wpdb;

        // Two requests for the same order, such as a payment notice and the
        // return to the shop, would otherwise plan from the same state.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named lock, nothing to cache.
        $answer = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', self::lockName($orderId), self::LOCK_WAIT));

        // MySQL answers 0 after the wait and NULL on an error. A database
        // without named locks answers something else, SQLite says '1=1': there
        // is nothing to wait for and nothing to report.
        $locked = $answer !== null && (string) $answer !== '0';

        if (! $locked) {
            // Issuing stays safe without the lock: the unique key keeps one
            // ticket per unit. The log shows how often this happens.
            $this->logger->notice('Synced the tickets of an order without its lock.', ['order' => $orderId]);
        }

        return $locked;
    }

    private function unlock(int $orderId): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named lock, nothing to cache.
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::lockName($orderId)));
    }

    private static function lockName(int $orderId): string
    {
        global $wpdb;

        // Named locks are server wide: the table prefix keeps two sites on one
        // database server apart.
        return 'fluko_tickets_order_' . $wpdb->prefix . $orderId;
    }
}
