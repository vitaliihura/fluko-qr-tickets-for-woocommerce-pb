<?php

/**
 * The ticket page the buyer shows at the entrance.
 *
 * Override by copying to yourtheme/fluko-qr-tickets-for-woocommerce/ticket-page.php.
 * The page is a document of its own, without the theme header, so it opens
 * fast on a phone at the door. Keep the QR code large and on white.
 *
 * @var \Fluko\Tickets\Infrastructure\Delivery\TicketView $view
 * @var string $qr      SVG of the QR code, empty for a void ticket.
 * @var string $style Handle of the page stylesheet.
 * @var string $shop    Shop name.
 * @var array{logo: string, color: string} $brand Logo address, empty without a logo, and the band colour.
 * @var string $pdf_url PDF link, empty for a void ticket.
 * @var string $ics_url Calendar link, empty when the ticket has no event time.
 * @var string $name_field Field of the attendee name form, empty when the name cannot change.
 * @var string $name_nonce
 * @var array{report: array<string, mixed>, done: bool, can_check: bool, can_undo: bool, field: string, nonce: string, scanner: string}|null $staff
 *      Check-in box for staff who may check tickets, null for everyone else.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$fluko_tickets_title = $view->name !== '' ? $view->name : __('Ticket', 'fluko-qr-tickets-for-woocommerce');
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title><?php echo esc_html($fluko_tickets_title . ' - ' . $shop); ?></title>
    <?php wp_print_styles($style); ?>
</head>
<body class="fluko-ticket-body">
<main class="fluko-ticket fluko-ticket--<?php echo esc_attr($view->state); ?>" style="--fluko-ticket-brand: <?php echo esc_attr($brand['color'] ?? '#161616'); ?>">
    <?php if (($brand['logo'] ?? '') !== '') : ?>
        <img class="fluko-ticket__logo" src="<?php echo esc_url($brand['logo']); ?>" alt="">
    <?php endif; ?>
    <p class="fluko-ticket__shop"><?php echo esc_html($shop); ?></p>
    <h1 class="fluko-ticket__name"><?php echo esc_html($fluko_tickets_title); ?></h1>

    <div role="status">
        <p class="fluko-ticket__state"><?php echo esc_html($view->stateText); ?></p>
        <p class="fluko-ticket__note"><?php echo esc_html($view->stateNote); ?></p>
    </div>

    <?php if (! empty($staff)) : ?>
        <section class="fluko-ticket__staff fluko-ticket__staff--<?php echo esc_attr((string) $staff['report']['tone']); ?>" aria-labelledby="fluko-ticket-staff-title">
            <h2 class="fluko-ticket__staff-label" id="fluko-ticket-staff-title"><?php esc_html_e('Staff check-in', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
            <p class="fluko-ticket__staff-title" role="status"><?php echo esc_html((string) $staff['report']['title']); ?></p>
            <?php if ((string) $staff['report']['note'] !== '') : ?>
                <p class="fluko-ticket__staff-note"><?php echo esc_html((string) $staff['report']['note']); ?></p>
            <?php endif; ?>
            <?php if ($staff['can_check'] || $staff['can_undo']) : ?>
                <form method="post" class="fluko-ticket__staff-form">
                    <input type="hidden" name="<?php echo esc_attr($staff['field']); ?>" value="<?php echo $staff['can_check'] ? 'check' : 'undo'; ?>">
                    <input type="hidden" name="_wpnonce" value="<?php echo esc_attr($staff['nonce']); ?>">
                    <button type="submit" class="fluko-ticket__button<?php echo $staff['can_check'] ? '' : ' fluko-ticket__button--line'; ?>">
                        <?php $staff['can_check'] ? esc_html_e('Check in', 'fluko-qr-tickets-for-woocommerce') : esc_html_e('Take back this entry', 'fluko-qr-tickets-for-woocommerce'); ?>
                    </button>
                </form>
            <?php endif; ?>
            <a class="fluko-ticket__staff-link" href="<?php echo esc_url($staff['scanner']); ?>"><?php esc_html_e('Open the scanner', 'fluko-qr-tickets-for-woocommerce'); ?></a>
        </section>
    <?php endif; ?>

    <?php if ($qr !== '') : ?>
        <div class="fluko-ticket__qr">
            <?php echo $qr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by the plugin from the matrix, the label is escaped there.?>
        </div>
        <p class="fluko-ticket__hint"><?php esc_html_e('Turn up the screen brightness at the entrance.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
    <?php endif; ?>

    <p class="fluko-ticket__code">
        <span class="fluko-ticket__label"><?php esc_html_e('Ticket number', 'fluko-qr-tickets-for-woocommerce'); ?></span>
        <span class="fluko-ticket__number"><?php echo esc_html($view->code); ?></span>
    </p>

    <?php
    // With the name form on the page the name stands in the form, not twice;
    // the fact stays for print, where the form is hidden.
    $fluko_tickets_name_in_form = $name_field !== '' && $view->ticket->holderName !== '';
$fluko_tickets_last = count($view->facts) - 1;
?>
    <?php if ($view->facts !== []) : ?>
        <dl class="fluko-ticket__facts">
            <?php foreach ($view->facts as $fluko_tickets_index => [$fluko_tickets_label, $fluko_tickets_value]) : ?>
                <div class="fluko-ticket__fact<?php echo $fluko_tickets_name_in_form && $fluko_tickets_index === $fluko_tickets_last ? ' fluko-ticket__fact--print' : ''; ?>">
                    <dt><?php echo esc_html($fluko_tickets_label); ?></dt>
                    <dd><?php echo esc_html($fluko_tickets_value); ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>

    <?php if ($pdf_url !== '' || $ics_url !== '') : ?>
        <p class="fluko-ticket__actions">
            <?php if ($pdf_url !== '') : ?>
                <a class="fluko-ticket__button" href="<?php echo esc_url($pdf_url); ?>"><?php esc_html_e('Download PDF', 'fluko-qr-tickets-for-woocommerce'); ?></a>
            <?php endif; ?>
            <?php if ($ics_url !== '') : ?>
                <a class="fluko-ticket__button fluko-ticket__button--line" href="<?php echo esc_url($ics_url); ?>"><?php esc_html_e('Add to calendar', 'fluko-qr-tickets-for-woocommerce'); ?></a>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <?php if ($name_field !== '') : ?>
        <form method="post" class="fluko-ticket__holder">
            <label class="fluko-ticket__label" for="fluko-ticket-holder"><?php esc_html_e('Attendee name', 'fluko-qr-tickets-for-woocommerce'); ?></label>
            <span class="fluko-ticket__holder-row">
                <input id="fluko-ticket-holder" class="fluko-ticket__input" type="text" maxlength="100" autocomplete="name" name="<?php echo esc_attr($name_field); ?>" value="<?php echo esc_attr($view->ticket->holderName); ?>">
                <button type="submit" class="fluko-ticket__button fluko-ticket__button--line"><?php esc_html_e('Save', 'fluko-qr-tickets-for-woocommerce'); ?></button>
            </span>
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr($name_nonce); ?>">
        </form>
    <?php endif; ?>

    <?php if ($view->terms !== '') : ?>
        <div class="fluko-ticket__terms"><?php echo wp_kses_post(wpautop($view->terms)); ?></div>
    <?php endif; ?>
</main>
</body>
</html>
