<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Infrastructure\Delivery\TicketView;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;

defined('ABSPATH') || exit;

/**
 * Attendance tab: for each product with tickets, how many are in force and
 * how many people came, with the attendee list and the check-in log as CSV.
 */
final class AttendanceTab
{
    public function __construct(
        private readonly TicketRepository $tickets,
    ) {}

    public function render(): void
    {
        $rows = $this->tickets->attendanceByProduct();
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Attendance', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Tickets in force per product and how many of them came at least once. Void tickets are not counted.', 'fluko-qr-tickets-for-woocommerce'); ?></p>

            <?php if ($rows === []) : ?>
                <p class="fluko-admin__empty"><?php esc_html_e('No tickets sold yet.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
            <?php else : ?>
                <table class="fluko-table fluko-tickets-attendance">
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('Product', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                            <th scope="col"><?php esc_html_e('Sold', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                            <th scope="col"><?php esc_html_e('Came', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                            <th scope="col"><?php esc_html_e('CSV', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row) : ?>
                            <?php
                            $latest = $this->tickets->findById($row['latest']);
                            $view = $latest !== null ? TicketView::of($latest) : null;
                            $share = $row['sold'] > 0 ? (int) round(100 * $row['arrived'] / $row['sold']) : 0;
                            $product = wc_get_product($row['product']);
                            $name = $product instanceof \WC_Product ? $product->get_name() : ($view !== null ? $view->name : TicketProducts::name($row['product']));
                            ?>
                            <tr>
                                <td data-label="<?php esc_attr_e('Product', 'fluko-qr-tickets-for-woocommerce'); ?>"><span class="fluko-tickets-table__cell">
                                    <?php if ($product instanceof \WC_Product) : ?>
                                        <a href="<?php echo esc_url((string) get_edit_post_link($row['product'])); ?>"><strong><?php echo esc_html($name); ?></strong></a>
                                    <?php else : ?>
                                        <strong><?php echo esc_html($name); ?></strong>
                                    <?php endif; ?>
                                    <?php if ($view !== null && $view->facts !== []) : ?>
                                        <span class="fluko-tickets-attendance__when"><?php echo esc_html($view->facts[0][1]); ?></span>
                                    <?php endif; ?>
                                    <a class="fluko-tickets-attendance__list" href="<?php echo esc_url(add_query_arg('product', $row['product'], admin_url('admin.php?page=' . SettingsPage::SLUG))); ?>"><?php esc_html_e('See the tickets', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                                </span></td>
                                <td data-label="<?php esc_attr_e('Sold', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html(number_format_i18n($row['sold'])); ?></td>
                                <td data-label="<?php esc_attr_e('Came', 'fluko-qr-tickets-for-woocommerce'); ?>">
                                    <div class="fluko-meter fluko-tickets-attendance__meter">
                                        <div class="fluko-meter__head">
                                            <span class="fluko-meter__value"><?php echo esc_html(number_format_i18n($row['arrived'])); ?></span>
                                            <span class="fluko-meter__label"><?php echo esc_html($share . '%'); ?></span>
                                        </div>
                                        <div class="fluko-meter__track" role="meter" aria-valuemin="0" aria-valuemax="<?php echo esc_attr((string) $row['sold']); ?>" aria-valuenow="<?php echo esc_attr((string) $row['arrived']); ?>"
                                            aria-label="<?php echo esc_attr(sprintf(/* translators: 1: tickets that came, 2: tickets sold. */ __('%1$s of %2$s came', 'fluko-qr-tickets-for-woocommerce'), number_format_i18n($row['arrived']), number_format_i18n($row['sold']))); ?>">
                                            <span class="fluko-meter__bar" style="--fluko-meter-value: <?php echo esc_attr($share . '%'); ?>"></span>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="<?php esc_attr_e('CSV', 'fluko-qr-tickets-for-woocommerce'); ?>">
                                    <span class="fluko-tickets-attendance__files">
                                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(CsvExport::url(CsvExport::ATTENDEES, ['product' => (string) $row['product']])); ?>"><?php esc_html_e('Attendees', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(CsvExport::url(CsvExport::CHECKINS, ['product' => (string) $row['product']])); ?>"><?php esc_html_e('Check-ins', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <?php
    }
}
