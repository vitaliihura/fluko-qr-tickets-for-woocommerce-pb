<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Privacy;

use Fluko\Tickets\Admin\Labels;
use Fluko\Tickets\Admin\Settings;
use Fluko\Tickets\Domain\CheckIn\Result;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TokenFactory;
use Fluko\Tickets\Infrastructure\Storage\ScanRepository;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\DailyCron;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Log\Logger;
use Fluko\Tickets\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Personal data of attendees: the WordPress export and erasure by email,
 * the removal when WooCommerce anonymises an order, and the removal a set
 * number of days after the ticket stops working.
 *
 * Only the attendee name and email are personal. The ticket itself, its
 * number and the check-in log stay, without them, so attendance and the
 * order history still add up.
 */
final class TicketPrivacy implements Module
{
    public const ID = 'fluko-qr-tickets';

    /** Days after the end of a ticket the attendee data may be kept for. */
    public const FORGET_DAYS = [0, 30, 90, 180, 365];

    private const PAGE = 50;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly TicketRepository $tickets,
        private readonly ScanRepository $scans,
        private readonly Logger $logger,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('wp_privacy_personal_data_exporters', [$this, 'addExporter']);
        $this->hooks->filter('wp_privacy_personal_data_erasers', [$this, 'addEraser']);
        // After the WooCommerce eraser, which removes order data on request
        // and when old orders are anonymised by the retention settings.
        $this->hooks->action('woocommerce_privacy_remove_order_personal_data', [$this, 'forgetOrder']);
        $this->hooks->action(DailyCron::HOOK, [$this, 'forgetEnded'], 30, 0);
    }

    /**
     * @param array<string, array<string, mixed>> $exporters
     *
     * @return array<string, array<string, mixed>>
     */
    public function addExporter(array $exporters): array
    {
        $exporters[self::ID] = [
            'exporter_friendly_name' => __('QR tickets', 'fluko-qr-tickets-for-woocommerce'),
            'callback' => [$this, 'export'],
        ];

        return $exporters;
    }

    /**
     * @param array<string, array<string, mixed>> $erasers
     *
     * @return array<string, array<string, mixed>>
     */
    public function addEraser(array $erasers): array
    {
        $erasers[self::ID] = [
            'eraser_friendly_name' => __('QR tickets', 'fluko-qr-tickets-for-woocommerce'),
            'callback' => [$this, 'erase'],
        ];

        return $erasers;
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public function export(string $email, int $page = 1): array
    {
        $tickets = $this->tickets->forEmail(trim($email), self::PAGE, (max(1, $page) - 1) * self::PAGE);
        $data = [];

        foreach ($tickets as $ticket) {
            $data[] = [
                'group_id' => self::ID,
                'group_label' => __('QR tickets', 'fluko-qr-tickets-for-woocommerce'),
                'group_description' => __('Tickets issued for orders with this email address, with their check-ins.', 'fluko-qr-tickets-for-woocommerce'),
                'item_id' => 'fluko-ticket-' . $ticket->id,
                'data' => $this->exportItem($ticket),
            ];
        }

        return ['data' => $data, 'done' => count($tickets) < self::PAGE];
    }

    /**
     * Removes attendee data of the tickets issued to the email. Tickets of
     * an order WooCommerce keeps the personal data of stay as they are,
     * with the same rule as the order itself.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public function erase(string $email, int $page = 1): array
    {
        $email = trim($email);
        $removeOrders = get_option('woocommerce_erasure_request_removes_order_data', 'no') === 'yes';
        $kept = [];
        $keptCount = 0;
        $removed = 0;
        $seen = 0;

        // Erased tickets leave the email, so the next batch starts after the
        // kept ones. A very long list goes on in the next eraser page.
        do {
            $tickets = $this->tickets->forEmail($email, self::PAGE, $keptCount);
            $forget = [];

            foreach ($tickets as $ticket) {
                if (! $removeOrders && wc_get_order($ticket->orderId) instanceof \WC_Order) {
                    $kept[$ticket->orderId] = true;
                    $keptCount++;

                    continue;
                }

                $forget[] = $ticket->id;
            }

            $removed += $this->tickets->forget($forget);
            $seen += count($tickets);
        } while (count($tickets) === self::PAGE && $seen < 20 * self::PAGE);

        $messages = [];

        foreach (array_keys($kept) as $orderId) {
            /* translators: %d: order ID. */
            $messages[] = sprintf(__('Attendee data of the QR tickets of order #%d is kept with the order.', 'fluko-qr-tickets-for-woocommerce'), $orderId);
        }

        return [
            'items_removed' => $removed > 0,
            'items_retained' => $kept !== [],
            'messages' => $messages,
            'done' => count($tickets) < self::PAGE || $removed === 0,
        ];
    }

    public function forgetOrder(mixed $order): void
    {
        if (! $order instanceof \WC_Order) {
            return;
        }

        $ids = array_map(static fn(Ticket $ticket): int => $ticket->id, $this->tickets->forOrder($order->get_id()));
        $changed = $this->tickets->forget($ids);

        if ($changed > 0) {
            $this->logger->info('Attendee data removed with the order data.', ['order_id' => $order->get_id(), 'tickets' => $changed]);
        }
    }

    /**
     * Daily: removes attendee data of tickets that ended more than the set
     * number of days ago. Off by default.
     */
    public function forgetEnded(): int
    {
        $days = Settings::all()['forget_days'];

        if ($days <= 0) {
            return 0;
        }

        $before = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-' . $days . ' days');
        $changed = 0;

        // A big shop catches up over a few days instead of one long request.
        for ($round = 0; $round < 10; $round++) {
            $batch = $this->tickets->forgetEndedBefore($before);
            $changed += $batch;

            if ($batch < 500) {
                break;
            }
        }

        if ($changed > 0) {
            $this->logger->info('Attendee data removed after the end of the tickets.', ['tickets' => $changed, 'days' => $days]);
        }

        return $changed;
    }

    /**
     * Paragraphs for the suggested privacy policy text.
     *
     * @return list<string>
     */
    public static function policy(): array
    {
        $days = Settings::all()['forget_days'];

        $paragraphs = [
            __('When an order with a ticket product is paid, the store issues a QR ticket for each item. A ticket holds the buyer email address, the attendee name if one is given, the product, the dates the ticket works and the number of entries. The link in the ticket email opens the ticket without an account, like a paper ticket.', 'fluko-qr-tickets-for-woocommerce'),
            __('At the entrance staff scan the ticket. Each scan is logged with the time, the result, the staff member or staff link and the device name the staff typed. Staff see the attendee name on the scanner unless the store turned it off.', 'fluko-qr-tickets-for-woocommerce'),
            __('To slow down guessing of ticket links, failed lookups are counted for a short time by a salted hash of the visitor IP address. The address itself is not stored.', 'fluko-qr-tickets-for-woocommerce'),
        ];

        $paragraphs[] = $days > 0
            ? sprintf(
                /* translators: %d: number of days. */
                _n(
                    'The attendee name and email are removed from a ticket %d day after the ticket stops working, and when the personal data of its order is removed. The ticket number and the check-ins stay without them.',
                    'The attendee name and email are removed from a ticket %d days after the ticket stops working, and when the personal data of its order is removed. The ticket number and the check-ins stay without them.',
                    $days,
                    'fluko-qr-tickets-for-woocommerce',
                ),
                $days,
            )
            : __('The attendee name and email are kept with the order and removed when the personal data of the order is removed. The ticket number and the check-ins stay without them.', 'fluko-qr-tickets-for-woocommerce');

        return $paragraphs;
    }

    /**
     * @return list<array{name: string, value: string}>
     */
    private function exportItem(Ticket $ticket): array
    {
        $pairs = [
            [__('Ticket number', 'fluko-qr-tickets-for-woocommerce'), TokenFactory::formatCode($ticket->code)],
            [__('Item', 'fluko-qr-tickets-for-woocommerce'), (string) ($ticket->snapshot['name'] ?? '')],
            [__('Order', 'fluko-qr-tickets-for-woocommerce'), '#' . $ticket->orderId],
            [__('Status', 'fluko-qr-tickets-for-woocommerce'), Labels::status($ticket->status)[1]],
            [__('Attendee', 'fluko-qr-tickets-for-woocommerce'), $ticket->holderName],
            [__('Email', 'fluko-qr-tickets-for-woocommerce'), $ticket->holderEmail],
            [__('Valid from', 'fluko-qr-tickets-for-woocommerce'), self::time($ticket->validFrom)],
            [__('Valid until', 'fluko-qr-tickets-for-woocommerce'), self::time($ticket->validTo)],
            [__('Entries left', 'fluko-qr-tickets-for-woocommerce'), $ticket->usesLeft . ' / ' . $ticket->usesTotal],
            [__('Issued', 'fluko-qr-tickets-for-woocommerce'), self::time($ticket->createdAt)],
        ];

        $entries = [];

        foreach (array_reverse($this->scans->forTicket($ticket->id)) as $scan) {
            if ($scan['result'] === Result::Ok && $scan['undone_at'] === null) {
                $entries[] = self::time($scan['created_at']);
            }
        }

        $pairs[] = [__('Check-ins', 'fluko-qr-tickets-for-woocommerce'), implode(', ', $entries)];

        return array_values(array_map(
            static fn(array $pair): array => ['name' => $pair[0], 'value' => $pair[1]],
            array_filter($pairs, static fn(array $pair): bool => $pair[1] !== ''),
        ));
    }

    private static function time(?\DateTimeImmutable $time): string
    {
        return $time !== null ? (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $time->getTimestamp()) : '';
    }
}
