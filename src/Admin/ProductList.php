<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Infrastructure\Product\ProductTickets;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Products list: a Ticket column with the date or kind of the ticket, and a
 * filter that leaves only ticket products.
 */
final class ProductList implements Module
{
    public const COLUMN = 'fluko_tickets';
    public const FILTER = 'fluko_tickets';
    private const ONLY = 'yes';

    public function __construct(
        private readonly Hooks $hooks,
        private readonly ProductTickets $tickets,
    ) {}

    public static function url(): string
    {
        return add_query_arg(['post_type' => 'product', self::FILTER => self::ONLY], admin_url('edit.php'));
    }

    public function register(): void
    {
        $this->hooks->filter('manage_edit-product_columns', [$this, 'addColumn']);
        $this->hooks->action('manage_product_posts_custom_column', [$this, 'renderColumn'], 10, 2);
        $this->hooks->action('restrict_manage_posts', [$this, 'renderFilter'], 20, 1);
        $this->hooks->action('pre_get_posts', [$this, 'applyFilter']);
    }

    /**
     * @param array<string, string> $columns
     *
     * @return array<string, string>
     */
    public function addColumn(array $columns): array
    {
        $result = [];

        foreach ($columns as $key => $label) {
            if ($key === 'date') {
                $result[self::COLUMN] = __('Ticket', 'fluko-qr-tickets-for-woocommerce');
            }

            $result[$key] = $label;
        }

        $result[self::COLUMN] ??= __('Ticket', 'fluko-qr-tickets-for-woocommerce');

        return $result;
    }

    public function renderColumn(string $column, int|string $postId): void
    {
        if ($column !== self::COLUMN) {
            return;
        }

        $product = wc_get_product((int) $postId);

        if (! $product instanceof \WC_Product || ! $this->tickets->isEnabled($product)) {
            echo '<span aria-hidden="true">&ndash;</span>';

            return;
        }

        echo esc_html(Labels::summary($this->tickets->own($product), wp_timezone()));
    }

    public function renderFilter(string $postType): void
    {
        if ($postType !== 'product') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter in the address, read only.
        $current = isset($_GET[self::FILTER]) ? sanitize_key(wp_unslash($_GET[self::FILTER])) : '';
        ?>
        <label class="screen-reader-text" for="fluko-tickets-filter"><?php esc_html_e('Filter by QR ticket', 'fluko-qr-tickets-for-woocommerce'); ?></label>
        <select name="<?php echo esc_attr(self::FILTER); ?>" id="fluko-tickets-filter">
            <option value=""><?php esc_html_e('With and without tickets', 'fluko-qr-tickets-for-woocommerce'); ?></option>
            <option value="<?php echo esc_attr(self::ONLY); ?>" <?php selected($current, self::ONLY); ?>><?php esc_html_e('QR tickets only', 'fluko-qr-tickets-for-woocommerce'); ?></option>
        </select>
        <?php
    }

    public function applyFilter(\WP_Query $query): void
    {
        if (! is_admin() || ! $query->is_main_query() || $query->get('post_type') !== 'product') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter in the address, read only.
        if (! isset($_GET[self::FILTER]) || sanitize_key(wp_unslash($_GET[self::FILTER])) !== self::ONLY) {
            return;
        }

        $meta = $query->get('meta_query');
        $meta = is_array($meta) ? $meta : [];
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one indexed key on the admin list, on request.
        $meta[] = ['key' => ProductTickets::ENABLED, 'value' => 'yes'];
        $query->set('meta_query', $meta);
    }
}
