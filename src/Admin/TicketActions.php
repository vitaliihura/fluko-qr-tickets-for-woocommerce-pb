<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TokenFactory;
use Fluko\Tickets\Domain\Ticket\VoidReason;
use Fluko\Tickets\Infrastructure\Delivery\Mail\TicketMailer;
use Fluko\Tickets\Infrastructure\Issuance\TicketSync;

defined('ABSPATH') || exit;

/**
 * What a manager can do with one ticket, the same from the order box and
 * from the ticket screen: void, restore a manual void, reissue and send the
 * tickets of the order again. Each change leaves an order note.
 */
final class TicketActions
{
    public const VOID = 'void';
    public const RESTORE = 'restore';
    public const REISSUE = 'reissue';
    public const SEND = 'send';

    /** The ticket the last reissue made, for the screen to follow. */
    private ?Ticket $reissued = null;

    public function __construct(
        private readonly TicketSync $sync,
        private readonly TicketMailer $mailer,
    ) {}

    /**
     * Actions that make sense for the ticket now.
     *
     * @return list<string>
     */
    public static function available(Ticket $ticket, ?\WC_Order $order): array
    {
        if ($ticket->status === Status::Void) {
            return $ticket->voidReason === VoidReason::Manual && $order !== null ? [self::RESTORE] : [];
        }

        $paid = $order !== null && $order->is_paid();

        return array_values(array_filter([
            $paid ? self::REISSUE : null,
            self::VOID,
            $paid ? self::SEND : null,
        ]));
    }

    /**
     * @return string Result code for {@see message()}.
     */
    public function apply(Ticket $ticket, ?\WC_Order $order, string $do): string
    {
        if (! in_array($do, self::available($ticket, $order), true)) {
            return 'failed';
        }

        $done = 'failed';

        if ($do === self::VOID) {
            $done = $this->sync->voidManually($ticket, $order) ? 'voided' : 'failed';
        } elseif ($order !== null && $do === self::RESTORE) {
            $done = $this->sync->restoreManual($ticket, $order) ? 'restored' : 'failed';
        } elseif ($order !== null && $do === self::REISSUE) {
            $this->reissued = $this->sync->reissue($ticket, $order);
            $done = $this->reissued !== null ? 'reissued' : 'failed';
        } elseif ($order !== null && $do === self::SEND) {
            $done = $this->send($order);
        }

        $note = self::note($done);

        if ($order !== null && $note !== '') {
            $order->add_order_note(sprintf($note, TokenFactory::formatCode($ticket->code), wp_get_current_user()->display_name));
        }

        return $done;
    }

    public function reissued(): ?Ticket
    {
        return $this->reissued;
    }

    /**
     * Sends every ticket of the order again.
     */
    public function send(\WC_Order $order): string
    {
        if (! $this->mailer->send($order)) {
            return 'not-sent';
        }

        /* translators: %s: user name. */
        $order->add_order_note(sprintf(__('QR tickets sent to the customer again by %s.', 'fluko-qr-tickets-for-woocommerce'), wp_get_current_user()->display_name));

        return 'sent';
    }

    public static function label(string $do): string
    {
        return match ($do) {
            self::VOID => __('Void', 'fluko-qr-tickets-for-woocommerce'),
            self::RESTORE => __('Restore', 'fluko-qr-tickets-for-woocommerce'),
            self::REISSUE => __('Reissue', 'fluko-qr-tickets-for-woocommerce'),
            self::SEND => __('Send again', 'fluko-qr-tickets-for-woocommerce'),
            default => '',
        };
    }

    /**
     * The question asked before an action that cannot be taken back in one
     * click, empty for the others.
     */
    public static function confirm(string $do): string
    {
        return match ($do) {
            self::REISSUE => __('Reissue this ticket? The old QR code and number stop working at once.', 'fluko-qr-tickets-for-woocommerce'),
            self::VOID => __('Void this ticket? It stops letting anyone in. You can restore it later.', 'fluko-qr-tickets-for-woocommerce'),
            default => '',
        };
    }

    /**
     * @return array{0: string, 1: string} Tone and text, empty for an unknown code.
     */
    public static function message(string $done): array
    {
        return match ($done) {
            'synced' => ['success', __('The tickets match the order now.', 'fluko-qr-tickets-for-woocommerce')],
            'unchanged' => ['success', __('The tickets already matched the order.', 'fluko-qr-tickets-for-woocommerce')],
            'voided' => ['success', __('The ticket is void.', 'fluko-qr-tickets-for-woocommerce')],
            'restored' => ['success', __('The ticket is restored.', 'fluko-qr-tickets-for-woocommerce')],
            'reissued' => ['success', __('A new ticket replaced the old one and went to the customer by email.', 'fluko-qr-tickets-for-woocommerce')],
            'sent' => ['success', __('The tickets went to the customer by email.', 'fluko-qr-tickets-for-woocommerce')],
            'not-sent' => ['error', __('The tickets were not sent. Check that the QR tickets email is on in WooCommerce, Settings, Emails, and that the order has an email address.', 'fluko-qr-tickets-for-woocommerce')],
            'failed' => ['error', __('The ticket could not be changed. Reload the page and try again.', 'fluko-qr-tickets-for-woocommerce')],
            default => ['', ''],
        };
    }

    /**
     * The order note for a ticket action, with the ticket number and the
     * user name as placeholders.
     */
    private static function note(string $done): string
    {
        return match ($done) {
            /* translators: 1: ticket number, 2: user name. */
            'voided' => __('QR ticket %1$s voided by %2$s.', 'fluko-qr-tickets-for-woocommerce'),
            /* translators: 1: ticket number, 2: user name. */
            'restored' => __('QR ticket %1$s restored by %2$s.', 'fluko-qr-tickets-for-woocommerce'),
            /* translators: 1: ticket number, 2: user name. */
            'reissued' => __('QR ticket %1$s reissued by %2$s.', 'fluko-qr-tickets-for-woocommerce'),
            default => '',
        };
    }
}
