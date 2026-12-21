<?php

/**
 * The scanner page for staff at the door. A document of its own, without
 * the theme; the script fills in the counter, results and recent scans.
 *
 * @var string $shop      Shop name.
 * @var string $style     Handle of the page stylesheet.
 * @var string $script    Handle of the scanner script.
 * @var string $login     Sign-in address that comes back to the scanner.
 * @var bool   $signed_in Whether someone is signed in.
 * @var bool   $can_check Whether the signed-in user may check tickets.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#161616">
    <title><?php echo esc_html(sprintf(/* translators: %s: shop name. */ __('Check-in - %s', 'fluko-qr-tickets-for-woocommerce'), $shop)); ?></title>
    <?php wp_print_styles($style); ?>
</head>
<body class="fts-body">
    <main class="fts" id="fts" data-state="<?php echo $can_check ? 'ready' : 'gate'; ?>"
        data-label-name="<?php esc_attr_e('Ticket', 'fluko-qr-tickets-for-woocommerce'); ?>"
        data-label-holder="<?php esc_attr_e('Name', 'fluko-qr-tickets-for-woocommerce'); ?>"
        data-label-code="<?php esc_attr_e('Number', 'fluko-qr-tickets-for-woocommerce'); ?>">
        <header class="fts-top">
            <div class="fts-top__text">
                <p class="fts-top__shop"><?php echo esc_html($shop); ?></p>
                <h1 class="fts-top__title"><?php esc_html_e('Check-in', 'fluko-qr-tickets-for-woocommerce'); ?></h1>
            </div>
            <button type="button" class="fts-btn fts-btn--line fts-only-ready" id="fts-menu-open" aria-expanded="false" aria-controls="fts-menu">
                <?php esc_html_e('Settings', 'fluko-qr-tickets-for-woocommerce'); ?>
            </button>
        </header>

        <section class="fts-gate fts-only-gate" aria-labelledby="fts-gate-title">
            <h2 class="fts-gate__title" id="fts-gate-title"><?php esc_html_e('Sign in to check tickets', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
            <?php if ($signed_in) : ?>
                <p><?php esc_html_e('This account cannot check tickets. Ask the shop owner for the Ticket checker role or for a staff link.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
            <?php else : ?>
                <p><?php esc_html_e('Use an account that can check tickets. Staff without an account open the personal link they got from the shop on this phone.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
            <?php endif; ?>
            <a class="fts-btn" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in', 'fluko-qr-tickets-for-woocommerce'); ?></a>
        </section>

        <section class="fts-gate fts-only-gone" aria-labelledby="fts-gone-title">
            <h2 class="fts-gate__title" id="fts-gone-title"><?php esc_html_e('This staff link no longer works', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
            <p><?php esc_html_e('It has expired or was turned off. Ask the shop for a new link, or sign in with an account that can check tickets.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
            <a class="fts-btn" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Sign in', 'fluko-qr-tickets-for-woocommerce'); ?></a>
        </section>

        <div class="fts-only-ready">
            <p class="fts-count" id="fts-count" aria-live="polite">
                <?php
                printf(
                    /* translators: 1: tickets checked in, 2: tickets sold. */
                    esc_html__('%1$s of %2$s checked in', 'fluko-qr-tickets-for-woocommerce'),
                    '<strong id="fts-arrived">0</strong>',
                    '<span id="fts-sold">0</span>',
                );
?>
            </p>

            <section class="fts-camera" id="fts-camera" data-camera="off">
                <video class="fts-camera__video" id="fts-video" playsinline muted autoplay aria-hidden="true"></video>
                <span class="fts-camera__frame" aria-hidden="true"></span>
                <div class="fts-camera__idle">
                    <button type="button" class="fts-btn" id="fts-start"><?php esc_html_e('Start camera', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                    <p class="fts-camera__error" id="fts-camera-error" role="alert" hidden></p>
                </div>
                <button type="button" class="fts-camera__stop" id="fts-stop"><?php esc_html_e('Stop camera', 'fluko-qr-tickets-for-woocommerce'); ?></button>
            </section>

            <section class="fts-result" id="fts-result" data-tone="" role="status" aria-live="assertive" aria-atomic="true" hidden>
                <p class="fts-result__title" id="fts-result-title"></p>
                <p class="fts-result__note" id="fts-result-note"></p>
                <dl class="fts-result__facts" id="fts-result-facts"></dl>
                <button type="button" class="fts-btn fts-btn--line fts-result__undo" id="fts-undo" hidden><?php esc_html_e('Take back this entry', 'fluko-qr-tickets-for-woocommerce'); ?></button>
            </section>

            <form class="fts-manual" id="fts-manual" autocomplete="off">
                <label class="fts-label" for="fts-code"><?php esc_html_e('Ticket number', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                <span class="fts-manual__row">
                    <input class="fts-input" id="fts-code" name="code" type="text" inputmode="text" autocapitalize="characters" spellcheck="false" maxlength="2048" placeholder="XXXXX-XXXXX" enterkeyhint="go">
                    <button type="submit" class="fts-btn"><?php esc_html_e('Check in', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                </span>
                <span class="fts-hint"><?php esc_html_e('A USB or Bluetooth scanner types into this field and sends the code by itself.', 'fluko-qr-tickets-for-woocommerce'); ?></span>
            </form>

            <section class="fts-recent" aria-labelledby="fts-recent-title">
                <h2 class="fts-recent__title" id="fts-recent-title"><?php esc_html_e('Recent scans on this phone', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                <p class="fts-hint" id="fts-recent-empty"><?php esc_html_e('No scans yet.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                <ol class="fts-recent__list" id="fts-recent"></ol>
            </section>
        </div>

        <div class="fts-sheet" id="fts-menu" role="dialog" aria-modal="true" aria-labelledby="fts-menu-title" hidden>
            <div class="fts-sheet__panel">
                <div class="fts-sheet__head">
                    <h2 class="fts-sheet__title" id="fts-menu-title"><?php esc_html_e('Settings', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                    <button type="button" class="fts-btn fts-btn--line" id="fts-menu-close"><?php esc_html_e('Done', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                </div>
                <div class="fts-sheet__body">
                    <p class="fts-hint" id="fts-who"></p>
                    <fieldset class="fts-fieldset">
                        <legend class="fts-label"><?php esc_html_e('Tickets to check', 'fluko-qr-tickets-for-woocommerce'); ?></legend>
                        <span class="fts-hint"><?php esc_html_e('Tickets for other products are refused. With nothing picked, all tickets pass.', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                        <div class="fts-products" id="fts-products"></div>
                    </fieldset>
                    <label class="fts-label" for="fts-device"><?php esc_html_e('Name of this phone in the log', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                    <input class="fts-input" id="fts-device" type="text" maxlength="64" placeholder="<?php esc_attr_e('Main entrance', 'fluko-qr-tickets-for-woocommerce'); ?>">
                    <label class="fts-check"><input type="checkbox" id="fts-sound" checked> <?php esc_html_e('Sound', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                    <label class="fts-check"><input type="checkbox" id="fts-vibrate" checked> <?php esc_html_e('Vibration, where the phone supports it', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                    <button type="button" class="fts-btn fts-btn--line" id="fts-forget" hidden><?php esc_html_e('Forget the staff link on this phone', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                </div>
            </div>
        </div>

        <noscript><p class="fts-gate"><?php esc_html_e('The scanner needs JavaScript. Turn it on in the browser settings.', 'fluko-qr-tickets-for-woocommerce'); ?></p></noscript>
    </main>
    <?php wp_print_scripts($script); ?>
</body>
</html>
