<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Infrastructure\Privacy\TicketPrivacy;

defined('ABSPATH') || exit;

/**
 * Settings tab: the look of the ticket, the scanner, how tickets are issued
 * and sent, and what happens to the data when the plugin is deleted.
 */
final class SettingsTab
{
    /** Section of the Tickets email in WooCommerce, Settings, Emails. */
    private const EMAIL_SECTION = 'fluko_tickets_email';

    public function render(): void
    {
        $settings = Settings::all();
        $name = static fn(string $key): string => Settings::OPTION . '[' . $key . ']';
        $logo = $settings['logo'] > 0 ? wp_get_attachment_image($settings['logo'], 'medium', false, ['class' => 'fluko-tickets-logo__image', 'alt' => '']) : '';
        ?>
        <form action="options.php" method="post" class="fluko-admin__stack fluko-tickets__settings">
            <?php settings_fields(SettingsPage::OPTION_GROUP); ?>
            <?php // The first steps flag is not on this form and keeps its value.?>

            <section class="fluko-admin__card">
                <h2 class="fluko-admin__card-title"><?php esc_html_e('Ticket look', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                <p class="fluko-admin__hint"><?php esc_html_e('Shown on the ticket page and in the PDF. The email uses the header image and colours set for all WooCommerce emails.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                <div class="fluko-admin__fields">
                    <div class="fluko-admin__field fluko-tickets-logo" data-fluko-tickets-logo>
                        <span class="fluko-label" id="fluko-tickets-logo-label"><?php esc_html_e('Logo', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                        <input type="hidden" name="<?php echo esc_attr($name('logo')); ?>" value="<?php echo esc_attr((string) $settings['logo']); ?>" data-fluko-tickets-logo-value>
                        <div class="fluko-tickets-logo__preview" data-fluko-tickets-logo-preview <?php echo $logo === '' ? 'hidden' : ''; ?>><?php echo wp_kses_post($logo); ?></div>
                        <div class="fluko-admin__actions">
                            <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" aria-describedby="fluko-tickets-logo-label" data-fluko-tickets-logo-pick><?php esc_html_e('Choose an image', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                            <button type="button" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-tickets-logo-clear <?php echo $logo === '' ? 'hidden' : ''; ?>><?php esc_html_e('Remove', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                        </div>
                        <p class="fluko-admin__field-hint"><?php esc_html_e('PNG or JPEG from the media library, at most 60 px high on the ticket. Without a logo the shop name stays alone.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    </div>
                    <div class="fluko-admin__field">
                        <label class="fluko-label" for="fluko-tickets-color"><?php esc_html_e('Colour', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                        <input class="fluko-field fluko-tickets-color" type="color" id="fluko-tickets-color" name="<?php echo esc_attr($name('color')); ?>" value="<?php echo esc_attr($settings['color']); ?>">
                        <p class="fluko-admin__field-hint"><?php esc_html_e('The band along the top of the ticket. Text stays black on white, so any colour keeps the ticket readable.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    </div>
                </div>
            </section>

            <section class="fluko-admin__card">
                <h2 class="fluko-admin__card-title"><?php esc_html_e('Scanner', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                <div class="fluko-admin__fields">
                    <label class="fluko-check">
                        <input type="checkbox" class="fluko-check__input" id="fluko-tickets-scanner-names" name="<?php echo esc_attr($name('scanner_names')); ?>" value="1" <?php checked($settings['scanner_names']); ?>>
                        <span><?php esc_html_e('Show attendee names on the scanner', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                    </label>
                </div>
                <p class="fluko-admin__hint"><?php esc_html_e('Staff can then compare the name with the person at the door. Turn it off when names must not be seen on volunteer phones.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
            </section>

            <section class="fluko-admin__card">
                <h2 class="fluko-admin__card-title"><?php esc_html_e('Issuing and email', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                <dl class="fluko-facts">
                    <dt><?php esc_html_e('Tickets are issued', 'fluko-qr-tickets-for-woocommerce'); ?></dt>
                    <dd><?php esc_html_e('When the order is paid: Processing or Completed. Cancelled, failed and refunded orders void their tickets.', 'fluko-qr-tickets-for-woocommerce'); ?></dd>
                    <dt><?php esc_html_e('Email', 'fluko-qr-tickets-for-woocommerce'); ?></dt>
                    <dd><?php esc_html_e('The Tickets email goes to the customer with the QR codes and a PDF. Its subject, heading and on or off are set in WooCommerce.', 'fluko-qr-tickets-for-woocommerce'); ?></dd>
                </dl>
                <div class="fluko-admin__actions">
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(admin_url('admin.php?page=wc-settings&tab=email&section=' . self::EMAIL_SECTION)); ?>"><?php esc_html_e('Email settings', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                </div>
            </section>

            <section class="fluko-admin__card">
                <h2 class="fluko-admin__card-title"><?php esc_html_e('Data', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                <div class="fluko-admin__fields">
                    <label class="fluko-check">
                        <input type="checkbox" class="fluko-check__input" id="fluko-tickets-delete-data" name="<?php echo esc_attr($name('delete_data')); ?>" value="1" <?php checked($settings['delete_data']); ?>>
                        <span><?php esc_html_e('Delete all tickets, check-ins, staff links and logs when the plugin is deleted', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                    </label>
                </div>
                <p class="fluko-admin__hint"><?php esc_html_e('Off by default: deleting the plugin by mistake keeps the tickets your customers hold. Deactivating never deletes anything.', 'fluko-qr-tickets-for-woocommerce'); ?></p>

                <div class="fluko-admin__field fluko-tickets__forget">
                    <label class="fluko-label" for="fluko-tickets-forget-days"><?php esc_html_e('Attendee names and emails', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                    <select class="fluko-field" id="fluko-tickets-forget-days" name="<?php echo esc_attr($name('forget_days')); ?>" aria-describedby="fluko-tickets-forget-hint">
                        <?php foreach (TicketPrivacy::FORGET_DAYS as $days) : ?>
                            <option value="<?php echo esc_attr((string) $days); ?>" <?php selected($settings['forget_days'], $days); ?>>
                                <?php
                                echo esc_html($days === 0
                                    ? __('Keep with the order', 'fluko-qr-tickets-for-woocommerce')
                                    /* translators: %d: number of days. */
                                    : sprintf(_n('Remove %d day after the ticket ends', 'Remove %d days after the ticket ends', $days, 'fluko-qr-tickets-for-woocommerce'), $days));
                            ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="fluko-admin__hint" id="fluko-tickets-forget-hint"><?php esc_html_e('Removed names and emails leave the tickets, the check-in log and the exports. Ticket numbers and the attendance figures stay. Tickets without an end date keep them until the order data is removed. Privacy requests in Tools follow the WooCommerce rule for order data.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                </div>
            </section>

            <div class="fluko-admin__actions">
                <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Save changes', 'fluko-qr-tickets-for-woocommerce'); ?></button>
            </div>
        </form>

        <?php $products = TicketProducts::all(50); ?>
        <?php if ($products !== []) : ?>
            <section class="fluko-admin__card fluko-tickets__settings fluko-tickets__test-card">
                <h2 class="fluko-admin__card-title"><?php esc_html_e('Test ticket', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                <p class="fluko-admin__hint">
                    <?php
                    /* translators: %s: email address. */
                    echo esc_html(sprintf(__('See the email, the ticket page and the PDF as a customer does. A completed order at zero price, marked as a test, sends one ticket to %s. Save the changes above first.', 'fluko-qr-tickets-for-woocommerce'), wp_get_current_user()->user_email));
            ?>
                </p>
                <?php TestTicket::renderForm($products, false, 'fluko-admin__actions'); ?>
            </section>
        <?php endif; ?>
        <?php
    }
}
