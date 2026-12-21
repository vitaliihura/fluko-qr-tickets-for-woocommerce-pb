<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\WooCommerce;

use Fluko\Tickets\Infrastructure\Issuance\TicketSync;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Every order event that can change which tickets an order should hold.
 * Each one runs the same sync, so the order of events and repeats do not
 * matter.
 */
final class OrderEvents implements Module
{
    /** Early, so the tickets exist when WooCommerce sends the order emails. */
    private const EARLY = 5;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly TicketSync $sync,
    ) {}

    public function register(): void
    {
        $this->hooks->action('woocommerce_payment_complete', [$this, 'byId'], self::EARLY);
        $this->hooks->action('woocommerce_order_status_changed', [$this, 'byId'], self::EARLY);
        $this->hooks->action('woocommerce_order_refunded', [$this, 'byId']);
        $this->hooks->action('woocommerce_refund_deleted', [$this, 'refundDeleted'], 10, 2);
        $this->hooks->action('woocommerce_saved_order_items', [$this, 'byId']);
        $this->hooks->action('woocommerce_trash_order', [$this, 'byId']);
        $this->hooks->action('woocommerce_untrash_order', [$this, 'byId']);
        $this->hooks->action('woocommerce_before_delete_order', [$this, 'deleted']);
        // Orders kept as posts can be trashed and deleted from the posts
        // screens, past the WooCommerce data store.
        $this->hooks->action('trashed_post', [$this, 'post']);
        $this->hooks->action('untrashed_post', [$this, 'post']);
        $this->hooks->action('before_delete_post', [$this, 'deletedPost']);
        $this->hooks->action('init', [$this, 'paidStatuses']);
    }

    /**
     * A new order saved straight into a paid status, such as one created in
     * the admin, has no status change, only the hook of its status.
     */
    public function paidStatuses(): void
    {
        foreach (wc_get_is_paid_statuses() as $status) {
            $this->hooks->action('woocommerce_order_status_' . $status, [$this, 'byId'], self::EARLY);
        }
    }

    public function byId(int|string $orderId): void
    {
        $order = wc_get_order((int) $orderId);

        if ($order instanceof \WC_Order) {
            $this->sync->sync($order);
        }
    }

    public function refundDeleted(int|string $refundId, int|string $orderId): void
    {
        $this->byId($orderId);
    }

    public function deleted(int|string $orderId): void
    {
        $order = wc_get_order((int) $orderId);

        if ($order instanceof \WC_Order) {
            $this->sync->sync($order, true);
        }
    }

    public function post(int|string $postId): void
    {
        if (get_post_type((int) $postId) === 'shop_order') {
            $this->byId($postId);
        }
    }

    public function deletedPost(int|string $postId): void
    {
        if (get_post_type((int) $postId) === 'shop_order') {
            $this->deleted($postId);
        }
    }
}
