<?php

/**
 * The Tickets email, HTML.
 *
 * Override by copying to yourtheme/woocommerce/emails/fluko-tickets.php.
 * Keep the image of every ticket at least 160px wide, smaller codes are
 * hard to scan from a phone screen.
 *
 * @var \WC_Order $order
 * @var list<array{view: \Fluko\Tickets\Infrastructure\Delivery\TicketView, image: string, pdf_url: string}> $tickets
 * @var bool      $pdf_attached
 * @var string    $email_heading
 * @var string    $additional_content
 * @var bool      $sent_to_admin
 * @var bool      $plain_text
 * @var \WC_Email $email
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

do_action('woocommerce_email_header', $email_heading, $email); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a WooCommerce hook.
?>
<p>
    <?php
    if ($order->get_billing_first_name() !== '') {
        /* translators: %s: customer first name. */
        printf(esc_html__('Hi %s,', 'fluko-qr-tickets-for-woocommerce'), esc_html($order->get_billing_first_name()));
    } else {
        esc_html_e('Hi,', 'fluko-qr-tickets-for-woocommerce');
    }
?>
</p>
<p>
    <?php
/* translators: %s: order number. */
printf(esc_html(_n('Here is your ticket for order #%s.', 'Here are your tickets for order #%s.', count($tickets), 'fluko-qr-tickets-for-woocommerce')), esc_html($order->get_order_number()));
?>
    <?php if ($pdf_attached) : ?>
        <?php esc_html_e('A PDF for printing is attached.', 'fluko-qr-tickets-for-woocommerce'); ?>
    <?php endif; ?>
</p>

<?php foreach ($tickets as $fluko_tickets_ticket) : ?>
    <?php $fluko_tickets_view = $fluko_tickets_ticket['view']; ?>
    <table border="0" cellpadding="0" cellspacing="0" width="100%" role="presentation" style="margin: 0 0 24px; border: 1px solid #e3e3df; border-radius: 12px;">
        <tr>
            <td style="padding: 20px; text-align: center;">
                <p style="margin: 0 0 12px; font-size: 18px; font-weight: bold;"><?php echo esc_html($fluko_tickets_view->name); ?></p>
                <img src="<?php echo esc_attr($fluko_tickets_ticket['image']); ?>" width="200" height="200" alt="<?php echo esc_attr(sprintf(/* translators: %s: ticket number. */ __('QR code of ticket %s', 'fluko-qr-tickets-for-woocommerce'), $fluko_tickets_view->code)); ?>" style="display: block; margin: 0 auto; width: 200px; height: 200px; border: 0;">
                <p style="margin: 12px 0 0; font-size: 13px; color: #4a4a4a;"><?php esc_html_e('Ticket number', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                <p style="margin: 2px 0 12px; font-family: Menlo, Consolas, monospace; font-size: 20px; font-weight: bold; letter-spacing: 1px;"><?php echo esc_html($fluko_tickets_view->code); ?></p>
                <?php foreach ($fluko_tickets_view->facts as [$fluko_tickets_label, $fluko_tickets_value]) : ?>
                    <p style="margin: 0 0 4px;"><strong><?php echo esc_html($fluko_tickets_label); ?>:</strong> <?php echo esc_html($fluko_tickets_value); ?></p>
                <?php endforeach; ?>
                <p style="margin: 16px 0 0;">
                    <a href="<?php echo esc_url($fluko_tickets_view->url); ?>" style="font-weight: bold;"><?php esc_html_e('Open the ticket', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                    <?php if (! $pdf_attached) : ?>
                        | <a href="<?php echo esc_url($fluko_tickets_ticket['pdf_url']); ?>"><?php esc_html_e('PDF', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                    <?php endif; ?>
                </p>
                <?php if ($fluko_tickets_view->terms !== '') : ?>
                    <div style="margin: 16px 0 0; font-size: 13px; color: #4a4a4a; text-align: left;"><?php echo wp_kses_post(wpautop($fluko_tickets_view->terms)); ?></div>
                <?php endif; ?>
            </td>
        </tr>
    </table>
<?php endforeach; ?>

<?php
if ($additional_content !== '') {
    echo wp_kses_post(wpautop(wptexturize($additional_content)));
}

do_action('woocommerce_email_footer', $email); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a WooCommerce hook.
