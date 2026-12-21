<?php

/**
 * The Tickets tab in My Account.
 *
 * Override by copying to yourtheme/fluko-qr-tickets-for-woocommerce/account-tickets.php.
 *
 * @var list<\Fluko\Tickets\Infrastructure\Delivery\TicketView> $views
 * @var string $shop Shop page address.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<?php if ($views === []) : ?>
    <p class="woocommerce-info"><?php esc_html_e('No tickets yet. They appear here once an order with tickets is paid.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
<?php else : ?>
<div class="fluko-tickets-customer fluko-tickets-customer--account">
    <ul class="fluko-tickets-customer__list fluko-tickets-customer__list--account">
        <?php foreach ($views as $fluko_tickets_view) : ?>
            <?php $fluko_tickets_order = wc_get_order($fluko_tickets_view->ticket->orderId); ?>
            <li class="fluko-tickets-customer__item fluko-tickets-customer__item--<?php echo esc_attr($fluko_tickets_view->state); ?>">
                <span class="fluko-tickets-customer__name"><?php echo esc_html($fluko_tickets_view->name); ?></span>
                <span class="fluko-tickets-customer__code"><?php echo esc_html($fluko_tickets_view->code); ?></span>
                <span class="fluko-tickets-customer__state"><?php echo esc_html($fluko_tickets_view->stateText); ?></span>
                <?php foreach ($fluko_tickets_view->facts as [$fluko_tickets_label, $fluko_tickets_value]) : ?>
                    <span class="fluko-tickets-customer__fact"><?php echo esc_html($fluko_tickets_label . ': ' . $fluko_tickets_value); ?></span>
                <?php endforeach; ?>
                <span class="fluko-tickets-customer__links">
                    <?php if ($fluko_tickets_view->state !== 'void') : ?>
                        <a href="<?php echo esc_url($fluko_tickets_view->url); ?>"><?php esc_html_e('Open the ticket', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                    <?php endif; ?>
                    <?php if ($fluko_tickets_order instanceof \WC_Order) : ?>
                        <a href="<?php echo esc_url($fluko_tickets_order->get_view_order_url()); ?>">
                            <?php
                            /* translators: %s: order number. */
                            echo esc_html(sprintf(__('Order #%s', 'fluko-qr-tickets-for-woocommerce'), $fluko_tickets_order->get_order_number()));
                        ?>
                        </a>
                    <?php endif; ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
