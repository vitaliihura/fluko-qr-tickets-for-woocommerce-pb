<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Infrastructure\Product\ProductTickets;

defined('ABSPATH') || exit;

/**
 * A test ticket for the shop owner: a completed order at zero price for one
 * ticket product, made out to the current user. The ticket goes through the
 * same issue and email path as a sale, so the owner sees what customers
 * get and can scan it at once. The order is marked and named as a test.
 */
final class TestTicket
{
    public const META = '_fluko_tickets_test';
    public const ACTION = 'fluko_tickets_test';

    /** WooCommerce emails the test order must not send: they would look like a real sale. */
    private const QUIET = ['new_order', 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order'];

    public function __construct(private readonly ProductTickets $products) {}

    public static function isTest(\WC_Order $order): bool
    {
        return $order->get_meta(self::META) === 'yes';
    }

    /**
     * @return \WC_Order|string The order, or a message why it was not made.
     */
    public function create(int $productId, \WP_User $user): \WC_Order|string
    {
        $product = $this->ticketable(wc_get_product($productId));

        if ($product === null) {
            return __('Pick a product that has the QR ticket box ticked.', 'fluko-qr-tickets-for-woocommerce');
        }

        if (! is_email($user->user_email)) {
            return __('Your account has no email address to send the ticket to.', 'fluko-qr-tickets-for-woocommerce');
        }

        $order = wc_create_order(['customer_id' => $user->ID, 'created_via' => 'fluko-tickets-test']);

        if (! $order instanceof \WC_Order) {
            return __('WooCommerce did not create the order. Try again or check the WooCommerce logs.', 'fluko-qr-tickets-for-woocommerce');
        }

        $order->add_product($product, 1, ['subtotal' => 0, 'total' => 0]);
        $order->set_billing_email($user->user_email);
        $order->set_billing_first_name($user->first_name !== '' ? $user->first_name : $user->display_name);
        $order->set_billing_last_name($user->last_name);
        $order->set_payment_method_title(__('Test ticket, no payment', 'fluko-qr-tickets-for-woocommerce'));
        $order->update_meta_data(self::META, 'yes');
        $order->calculate_totals(false);
        $order->save();

        foreach (self::QUIET as $email) {
            add_filter('woocommerce_email_enabled_' . $email, '__return_false');
        }

        try {
            $order->update_status(
                'completed',
                /* translators: %s: user name. */
                sprintf(__('Test order for Fluko QR Tickets made by %s. Its ticket works like a sold one. Delete or refund the order when you are done to void the ticket.', 'fluko-qr-tickets-for-woocommerce'), $user->display_name),
            );
        } finally {
            foreach (self::QUIET as $email) {
                remove_filter('woocommerce_email_enabled_' . $email, '__return_false');
            }
        }

        return $order;
    }

    /**
     * The product itself, or the first variation that gives a ticket.
     */
    private function ticketable(mixed $product): ?\WC_Product
    {
        if (! $product instanceof \WC_Product || ! $this->products->isEnabled($product)) {
            return null;
        }

        if (! $product->is_type('variable')) {
            return $this->products->resolve($product) !== null ? $product : null;
        }

        foreach ($product->get_children() as $id) {
            $variation = wc_get_product($id);

            if ($variation instanceof \WC_Product && $this->products->resolve($variation) !== null) {
                return $variation;
            }
        }

        return null;
    }

    /**
     * The form that makes a test ticket, posted to the tickets screen.
     *
     * @param array<int, string> $products Ticket products by id.
     */
    public static function renderForm(array $products, bool $accent, string $class = ''): void
    {
        ?>
        <form class="fluko-tickets-test <?php echo esc_attr($class); ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
            <?php wp_nonce_field(self::ACTION); ?>
            <label class="screen-reader-text" for="fluko-tickets-test-product"><?php esc_html_e('Ticket product', 'fluko-qr-tickets-for-woocommerce'); ?></label>
            <select class="fluko-field fluko-field--sm" id="fluko-tickets-test-product" name="product">
                <?php foreach ($products as $id => $name) : ?>
                    <option value="<?php echo esc_attr((string) $id); ?>"><?php echo esc_html($name); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="fluko-btn fluko-btn--<?php echo $accent ? 'accent' : 'line'; ?> fluko-btn--sm"><?php esc_html_e('Send a test ticket', 'fluko-qr-tickets-for-woocommerce'); ?></button>
        </form>
        <?php
    }
}
