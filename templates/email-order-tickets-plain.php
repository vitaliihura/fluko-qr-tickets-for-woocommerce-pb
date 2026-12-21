<?php

/**
 * Ticket links in the plain text order emails of the customer.
 *
 * Override by copying to yourtheme/fluko-qr-tickets-for-woocommerce/email-order-tickets-plain.php.
 *
 * @var list<\Fluko\Tickets\Infrastructure\Delivery\TicketView> $views
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

echo "\n" . esc_html(_n('Your ticket', 'Your tickets', count($views), 'fluko-qr-tickets-for-woocommerce')) . "\n";

foreach ($views as $fluko_tickets_view) {
    echo esc_html($fluko_tickets_view->name . ', ' . $fluko_tickets_view->code) . ': ' . esc_url_raw($fluko_tickets_view->url) . "\n";
}

echo "\n";
