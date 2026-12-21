<?php

/**
 * Tickets in a PDF, one page each. Read by dompdf only, which supports a
 * part of CSS 2.1: tables for layout, no flex or grid. The styles are in
 * ticket-pdf.css next to this file. A theme cannot override either, the
 * renderer must see only the plugin's own markup.
 *
 * @var list<array{view: \Fluko\Tickets\Infrastructure\Delivery\TicketView, qr: string}> $pages
 * @var string $shop Shop name.
 * @var array{logo: string, color: string} $brand Logo as a data address, empty without a logo, and the band colour.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
</head>
<body>
<?php foreach ($pages as $fluko_tickets_page) : ?>
    <?php $fluko_tickets_view = $fluko_tickets_page['view']; ?>
    <div class="page">
        <div class="band" style="background-color: <?php echo esc_attr($brand['color']); ?>"></div>
        <?php if ($brand['logo'] !== '') : ?>
            <img class="logo" src="<?php echo esc_attr($brand['logo']); ?>" alt="">
        <?php endif; ?>
        <p class="shop"><?php echo esc_html($shop); ?></p>
        <h1><?php echo esc_html($fluko_tickets_view->name !== '' ? $fluko_tickets_view->name : __('Ticket', 'fluko-qr-tickets-for-woocommerce')); ?></h1>
        <p class="state state-<?php echo esc_attr($fluko_tickets_view->state); ?>"><?php echo esc_html($fluko_tickets_view->stateText . '. ' . $fluko_tickets_view->stateNote); ?></p>
        <table>
            <tr>
                <td class="qr"><img src="<?php echo esc_attr($fluko_tickets_page['qr']); ?>" alt=""></td>
                <td>
                    <p class="label"><?php esc_html_e('Ticket number', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    <p class="value number"><?php echo esc_html($fluko_tickets_view->code); ?></p>
                    <?php foreach ($fluko_tickets_view->facts as [$fluko_tickets_label, $fluko_tickets_value]) : ?>
                        <p class="label"><?php echo esc_html($fluko_tickets_label); ?></p>
                        <p class="value"><?php echo esc_html($fluko_tickets_value); ?></p>
                    <?php endforeach; ?>
                </td>
            </tr>
        </table>
        <?php if ($fluko_tickets_view->terms !== '') : ?>
            <div class="terms"><?php echo wp_kses_post(wpautop($fluko_tickets_view->terms)); ?></div>
        <?php endif; ?>
        <p class="link"><?php esc_html_e('The QR code opens the ticket online. Show it on a phone or on this sheet.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
    </div>
<?php endforeach; ?>
</body>
</html>
