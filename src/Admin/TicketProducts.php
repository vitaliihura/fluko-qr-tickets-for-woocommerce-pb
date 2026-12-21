<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Infrastructure\Product\ProductTickets;

defined('ABSPATH') || exit;

/**
 * Products with the QR ticket flag, for the pickers of the admin screens.
 */
final class TicketProducts
{
    /**
     * @return array<int, string> Names keyed by product id, by name.
     */
    public static function all(int $limit = 200): array
    {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one indexed key, on the plugin screen only.
        $ids = get_posts([
            'post_type' => 'product',
            'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
            'posts_per_page' => max(1, min($limit, 500)),
            'fields' => 'ids',
            'meta_key' => ProductTickets::ENABLED,
            'meta_value' => 'yes',
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        ]);
        // phpcs:enable
        $out = [];

        foreach ($ids as $id) {
            $out[(int) $id] = self::name((int) $id);
        }

        return $out;
    }

    public static function name(int $id): string
    {
        $product = wc_get_product($id);

        if ($product instanceof \WC_Product && $product->get_name() !== '') {
            return $product->get_name();
        }

        /* translators: %d: product ID. */
        return sprintf(__('Product #%d', 'fluko-qr-tickets-for-woocommerce'), $id);
    }
}
