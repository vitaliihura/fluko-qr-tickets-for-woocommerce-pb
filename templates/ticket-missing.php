<?php

/**
 * The answer to a ticket link that leads nowhere: a wrong or mistyped link,
 * or too many tries from one visitor. It never says which of them it was.
 *
 * Override by copying to yourtheme/fluko-qr-tickets-for-woocommerce/ticket-missing.php.
 *
 * @var string $style Handle of the page stylesheet.
 * @var string $shop   Shop name.
 * @var string $home   Shop address.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title><?php echo esc_html(__('Ticket not found', 'fluko-qr-tickets-for-woocommerce') . ' - ' . $shop); ?></title>
    <?php wp_print_styles($style); ?>
</head>
<body class="fluko-ticket-body">
<main class="fluko-ticket fluko-ticket--missing">
    <p class="fluko-ticket__shop"><?php echo esc_html($shop); ?></p>
    <h1 class="fluko-ticket__name"><?php esc_html_e('Ticket not found', 'fluko-qr-tickets-for-woocommerce'); ?></h1>
    <p class="fluko-ticket__text"><?php esc_html_e('Check that the link was copied whole, or open the ticket from the email or from your account in the shop.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
    <p class="fluko-ticket__actions">
        <a class="fluko-ticket__button fluko-ticket__button--line" href="<?php echo esc_url($home); ?>"><?php esc_html_e('Go to the shop', 'fluko-qr-tickets-for-woocommerce'); ?></a>
    </p>
</main>
</body>
</html>
