<?php

/**
 * Ticket links under the order table in the order emails of the customer.
 *
 * Override by copying to yourtheme/fluko-qr-tickets-for-woocommerce/email-order-tickets.php.
 *
 * @var list<\Fluko\Tickets\Infrastructure\Delivery\TicketView> $views
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<h2><?php echo esc_html(_n('Your ticket', 'Your tickets', count($views), 'fluko-qr-tickets-for-woocommerce')); ?></h2>
<p><?php esc_html_e('The QR codes came in a separate email. They also open here:', 'fluko-qr-tickets-for-woocommerce'); ?></p>
<ul style="margin: 0 0 24px; padding-left: 20px;">
    <?php foreach ($views as $fluko_tickets_view) : ?>
        <li style="margin: 0 0 6px;">
            <a href="<?php echo esc_url($fluko_tickets_view->url); ?>"><?php echo esc_html($fluko_tickets_view->name); ?></a>,
            <span style="font-family: Menlo, Consolas, monospace;"><?php echo esc_html($fluko_tickets_view->code); ?></span>
        </li>
    <?php endforeach; ?>
</ul>
