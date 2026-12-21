<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Infrastructure\Delivery\Mail\TicketMailer;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Send QR tickets again: a bulk action on the orders list, for both order
 * storages. Orders without tickets in force are skipped and counted apart.
 */
final class OrderBulkSend implements Module
{
    public const ACTION = 'fluko_tickets_send';
    private const RESULT = 'fluko-tickets-sent';

    /** One request sends at most this many emails, each may carry a PDF. */
    private const LIMIT = 50;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly TicketMailer $mailer,
    ) {}

    public function register(): void
    {
        foreach (['woocommerce_page_wc-orders', 'edit-shop_order'] as $screen) {
            $this->hooks->filter('bulk_actions-' . $screen, [$this, 'addAction']);
            $this->hooks->filter('handle_bulk_actions-' . $screen, [$this, 'handle'], 10, 3);
        }

        $this->hooks->action('admin_notices', [$this, 'notice']);
    }

    /**
     * @param array<string, string> $actions
     * @return array<string, string>
     */
    public function addAction(array $actions): array
    {
        if (current_user_can('edit_shop_orders')) {
            $actions[self::ACTION] = __('Send QR tickets to customers', 'fluko-qr-tickets-for-woocommerce');
        }

        return $actions;
    }

    /**
     * @param array<int|string> $ids
     */
    public function handle(string $redirect, string $action, array $ids): string
    {
        if ($action !== self::ACTION || ! current_user_can('edit_shop_orders')) {
            return $redirect;
        }

        $sent = 0;
        $skipped = 0;

        foreach (array_slice(array_map('absint', $ids), 0, self::LIMIT) as $id) {
            $order = wc_get_order($id);

            if ($order instanceof \WC_Order && $this->mailer->send($order)) {
                $sent++;
                /* translators: %s: user name. */
                $order->add_order_note(sprintf(__('QR tickets sent to the customer again by %s.', 'fluko-qr-tickets-for-woocommerce'), wp_get_current_user()->display_name));
            } else {
                $skipped++;
            }
        }

        $skipped += max(0, count($ids) - self::LIMIT);

        return add_query_arg(self::RESULT, $sent . '-' . $skipped, $redirect);
    }

    public function notice(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result to show, read only.
        $result = isset($_GET[self::RESULT]) ? sanitize_text_field(wp_unslash($_GET[self::RESULT])) : '';

        if (preg_match('/^(\d+)-(\d+)$/', $result, $m) !== 1) {
            return;
        }

        $sent = (int) $m[1];
        $skipped = (int) $m[2];
        $text = sprintf(
            /* translators: %d: number of orders. */
            _n('QR tickets went out for %d order.', 'QR tickets went out for %d orders.', $sent, 'fluko-qr-tickets-for-woocommerce'),
            $sent,
        );

        if ($skipped > 0) {
            $text .= ' ' . sprintf(
                /* translators: %d: number of orders. */
                _n('%d order was skipped: no tickets in force, no email address, or more than 50 orders at once.', '%d orders were skipped: no tickets in force, no email address, or more than 50 orders at once.', $skipped, 'fluko-qr-tickets-for-woocommerce'),
                $skipped,
            );
        }

        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $sent > 0 ? 'success' : 'warning', esc_html($text));
    }
}
