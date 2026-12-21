<?php

/**
 * Tickets under the order details: on the order received page and on the
 * order in My Account. Holds the form for the names of the attendees.
 *
 * Override by copying to yourtheme/fluko-qr-tickets-for-woocommerce/order-tickets.php.
 * Keep the form fields: the plugin reads them by name. The name fields sit
 * in form-row paragraphs, so the theme styles them like WooCommerce forms.
 *
 * @var \WC_Order $order
 * @var list<\Fluko\Tickets\Infrastructure\Delivery\TicketView> $views
 * @var bool   $editable True when at least one name can still change.
 * @var string $field    Name of the field group for the names.
 * @var string $nonce
 * @var string $result       saved or failed after the form was sent, empty otherwise.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<section class="fluko-tickets-customer">
    <h2 class="fluko-tickets-customer__title"><?php echo esc_html(_n('Your ticket', 'Your tickets', count($views), 'fluko-qr-tickets-for-woocommerce')); ?></h2>
    <?php if ($result === 'saved') : ?>
        <p class="woocommerce-message fluko-tickets-customer__result" role="status"><?php esc_html_e('The names on the tickets are saved.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
    <?php elseif ($result === 'failed') : ?>
        <p class="woocommerce-error fluko-tickets-customer__result" role="alert"><?php esc_html_e('The names could not be saved. Reload the page and try again.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
    <?php endif; ?>
    <?php if ($editable) : ?>
        <p class="fluko-tickets-customer__hint"><?php esc_html_e('Enter the name of the person who comes on each ticket. You can change it until the ticket is used.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
        <form method="post" class="fluko-tickets-customer__form">
    <?php endif; ?>
    <ul class="fluko-tickets-customer__list">
        <?php foreach ($views as $fluko_tickets_view) : ?>
            <li class="fluko-tickets-customer__item fluko-tickets-customer__item--<?php echo esc_attr($fluko_tickets_view->state); ?>">
                <span class="fluko-tickets-customer__name"><?php echo esc_html($fluko_tickets_view->name); ?></span>
                <span class="fluko-tickets-customer__code"><?php echo esc_html($fluko_tickets_view->code); ?></span>
                <span class="fluko-tickets-customer__state"><?php echo esc_html($fluko_tickets_view->stateText); ?></span>
                <?php if ($fluko_tickets_view->state !== 'void') : ?>
                    <a class="fluko-tickets-customer__open" href="<?php echo esc_url($fluko_tickets_view->url); ?>"><?php esc_html_e('Open the ticket', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                <?php endif; ?>
                <?php if ($fluko_tickets_view->ticket->nameEditable()) : ?>
                    <?php $fluko_tickets_id = 'fluko-tickets-name-' . $fluko_tickets_view->ticket->id; ?>
                    <p class="form-row form-row-wide fluko-tickets-customer__row">
                        <label class="fluko-tickets-customer__label" for="<?php echo esc_attr($fluko_tickets_id); ?>"><?php esc_html_e('Attendee name', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                        <input class="input-text fluko-tickets-customer__input" type="text" maxlength="100" autocomplete="name" id="<?php echo esc_attr($fluko_tickets_id); ?>" name="<?php echo esc_attr($field . '[' . $fluko_tickets_view->ticket->id . ']'); ?>" value="<?php echo esc_attr($fluko_tickets_view->ticket->holderName); ?>">
                    </p>
                <?php elseif ($fluko_tickets_view->ticket->holderName !== '') : ?>
                    <span class="fluko-tickets-customer__holder"><?php echo esc_html($fluko_tickets_view->ticket->holderName); ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($editable) : ?>
            <input type="hidden" name="fluko_tickets_order" value="<?php echo esc_attr((string) $order->get_id()); ?>">
            <input type="hidden" name="fluko_tickets_key" value="<?php echo esc_attr($order->get_order_key()); ?>">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
            <input type="hidden" name="fluko_tickets_email" value="<?php echo esc_attr($order->get_billing_email()); ?>">
            <?php // The extra class lets block themes style the button from theme.json.?>
            <button type="submit" class="<?php echo esc_attr(trim('button fluko-tickets-customer__save ' . wc_wp_theme_get_element_class_name('button'))); ?>"><?php esc_html_e('Save names', 'fluko-qr-tickets-for-woocommerce'); ?></button>
        </form>
    <?php endif; ?>
</section>
