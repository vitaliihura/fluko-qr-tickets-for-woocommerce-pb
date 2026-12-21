<?php

/**
 * The Tickets email, plain text.
 *
 * Override by copying to yourtheme/woocommerce/emails/plain/fluko-tickets.php.
 *
 * @var \WC_Order $order
 * @var list<array{view: \Fluko\Tickets\Infrastructure\Delivery\TicketView, image: string, pdf_url: string}> $tickets
 * @var bool      $pdf_attached
 * @var string    $email_heading
 * @var string    $additional_content
 * @var \WC_Email $email
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

echo "=================\n" . esc_html(wp_strip_all_tags($email_heading)) . "\n=================\n\n";

/* translators: %s: order number. */
echo esc_html(sprintf(_n('Here is your ticket for order #%s.', 'Here are your tickets for order #%s.', count($tickets), 'fluko-qr-tickets-for-woocommerce'), $order->get_order_number())) . "\n";

if ($pdf_attached) {
    echo esc_html__('A PDF for printing is attached.', 'fluko-qr-tickets-for-woocommerce') . "\n";
}

foreach ($tickets as $fluko_tickets_ticket) {
    $fluko_tickets_view = $fluko_tickets_ticket['view'];
    echo "\n----------\n" . esc_html($fluko_tickets_view->name) . "\n";
    echo esc_html__('Ticket number', 'fluko-qr-tickets-for-woocommerce') . ': ' . esc_html($fluko_tickets_view->code) . "\n";

    foreach ($fluko_tickets_view->facts as [$fluko_tickets_label, $fluko_tickets_value]) {
        echo esc_html($fluko_tickets_label) . ': ' . esc_html($fluko_tickets_value) . "\n";
    }

    echo esc_html__('Open the ticket', 'fluko-qr-tickets-for-woocommerce') . ': ' . esc_url_raw($fluko_tickets_view->url) . "\n";

    if ($fluko_tickets_view->terms !== '') {
        echo "\n" . esc_html(wp_strip_all_tags($fluko_tickets_view->terms)) . "\n";
    }
}

echo "\n----------\n\n";

if ($additional_content !== '') {
    echo esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n\n";
}

echo wp_kses_post(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text'))); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a WooCommerce hook.
