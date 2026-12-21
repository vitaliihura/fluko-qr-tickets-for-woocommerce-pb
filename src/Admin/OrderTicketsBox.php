<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Domain\Ticket\Mode;
use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TokenFactory;
use Fluko\Tickets\Domain\Ticket\VoidReason;
use Fluko\Tickets\Infrastructure\Issuance\TicketSync;
use Fluko\Tickets\Infrastructure\Delivery\TicketLinks;
use Fluko\Tickets\Infrastructure\Product\ProductTickets;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\Admin\AdminUi;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The QR tickets box on the order screen: every ticket of the order with
 * its state, and the actions a manager needs: void, restore a manual void,
 * reissue and put the tickets right. Works with both order storages.
 */
final class OrderTicketsBox implements Module
{
    public const ACTION = 'fluko_tickets_order';
    public const DONE = 'fluko-tickets-done';
    private const BOX = 'fluko-tickets-order';
    private const CAPABILITY = 'edit_shop_orders';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly AdminUi $adminUi,
        private readonly TicketRepository $repository,
        private readonly TicketSync $sync,
        private readonly ProductTickets $products,
        private readonly TicketActions $actions,
    ) {}

    public function register(): void
    {
        $this->hooks->action('add_meta_boxes', [$this, 'addBox'], 10, 2);
        $this->hooks->action('admin_post_' . self::ACTION, [$this, 'handle'], 10, 0);
    }

    public function addBox(string $screen, mixed $postOrOrder = null): void
    {
        if (! current_user_can(self::CAPABILITY) || $screen !== wc_get_page_screen_id('shop-order')) {
            return;
        }

        $order = self::order($postOrOrder);

        // Orders without ticket products and without tickets get no box.
        if (! $order instanceof \WC_Order || ($this->repository->forOrder($order->get_id()) === [] && ! $this->hasTicketProducts($order))) {
            return;
        }

        add_meta_box(self::BOX, __('QR tickets', 'fluko-qr-tickets-for-woocommerce'), [$this, 'render'], $screen, 'normal', 'default');
        $this->adminUi->enqueue();
        OrderAssets::enqueue($this->info);
    }

    public function render(mixed $postOrOrder): void
    {
        $order = self::order($postOrOrder);

        if (! $order instanceof \WC_Order) {
            return;
        }

        $tickets = $this->repository->forOrder($order->get_id());
        $pending = $this->sync->steps($order) !== [];
        $live = count(array_filter($tickets, static fn(Ticket $t): bool => $t->status !== Status::Void));
        $names = [];

        foreach ($order->get_items('line_item') as $itemId => $item) {
            $names[(int) $itemId] = wp_strip_all_tags($item->get_name());
        }
        ?>
        <div class="fluko-admin fluko-admin--box fluko-tickets-order">
            <?php $this->renderDone(); ?>
            <p class="fluko-admin__box-amount">
                <?php
                /* translators: %d: number of tickets that can be used. */
                echo esc_html(sprintf(_n('%d ticket in force', '%d tickets in force', $live, 'fluko-qr-tickets-for-woocommerce'), $live));
        ?>
                <small><?php esc_html_e('One per paid unit, refunded units left out.', 'fluko-qr-tickets-for-woocommerce'); ?></small>
            </p>
            <?php if ($live > 0 && $order->get_billing_email() !== '') : ?>
                <p>
                    <a class="fluko-btn fluko-btn--sm fluko-btn--line" href="<?php echo esc_url($this->url($order, 'send')); ?>">
                        <?php esc_html_e('Send the tickets to the customer', 'fluko-qr-tickets-for-woocommerce'); ?>
                    </a>
                </p>
            <?php endif; ?>
            <?php if (! $order->is_paid() && $live === 0) : ?>
                <p class="fluko-admin__hint"><?php esc_html_e('Tickets are issued once the order is paid: in the Processing or Completed status.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
            <?php endif; ?>
            <?php if ($pending) : ?>
                <div class="fluko-admin__message fluko-admin__message--warning" role="status">
                    <p><?php esc_html_e('The tickets do not match the order. This happens when the order was changed past the usual WooCommerce events.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    <p><a class="fluko-btn fluko-btn--sm fluko-btn--ink" href="<?php echo esc_url($this->url($order, 'sync')); ?>"><?php esc_html_e('Put the tickets right', 'fluko-qr-tickets-for-woocommerce'); ?></a></p>
                </div>
            <?php endif; ?>
            <?php if ($tickets !== []) : ?>
                <table class="fluko-table">
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('Ticket', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                            <th scope="col"><?php esc_html_e('Item', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                            <th scope="col"><?php esc_html_e('Status', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                            <th scope="col"><?php esc_html_e('Actions', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tickets as $ticket) : ?>
                            <tr>
                                <td data-label="<?php esc_attr_e('Ticket', 'fluko-qr-tickets-for-woocommerce'); ?>">
                                    <?php if ($ticket->status !== Status::Void) : ?>
                                        <a class="fluko-mono fluko-tickets-order__code" href="<?php echo esc_url(TicketLinks::page($ticket)); ?>" target="_blank" rel="noreferrer"
                                            title="<?php esc_attr_e('Open the ticket page', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html(TokenFactory::formatCode($ticket->code)); ?></a>
                                    <?php else : ?>
                                        <span class="fluko-mono"><?php echo esc_html(TokenFactory::formatCode($ticket->code)); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php esc_attr_e('Item', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html($names[$ticket->orderItemId] ?? (string) ($ticket->snapshot['name'] ?? '')); ?></td>
                                <td data-label="<?php esc_attr_e('Status', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php $this->renderStatus($ticket); ?></td>
                                <td data-label="<?php esc_attr_e('Actions', 'fluko-qr-tickets-for-woocommerce'); ?>"><span class="fluko-tickets-order__buttons"><?php $this->renderActions($order, $ticket); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    public function handle(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked right below, per order.
        $orderId = isset($_GET['order']) ? absint(wp_unslash($_GET['order'])) : 0;
        $ticketId = isset($_GET['ticket']) ? absint(wp_unslash($_GET['ticket'])) : 0;
        $do = isset($_GET['do']) ? sanitize_key(wp_unslash($_GET['do'])) : '';
        // phpcs:enable

        check_admin_referer(self::ACTION . '_' . $orderId);

        if (! current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to change the tickets of this order.', 'fluko-qr-tickets-for-woocommerce'), '', ['response' => 403]);
        }

        $order = wc_get_order($orderId);

        if (! $order instanceof \WC_Order) {
            wp_die(esc_html__('The order does not exist.', 'fluko-qr-tickets-for-woocommerce'), '', ['response' => 404]);
        }

        $ticket = $ticketId > 0 ? $this->repository->findById($ticketId) : null;

        if ($ticket !== null && $ticket->orderId !== $order->get_id()) {
            $ticket = null;
        }

        $done = match (true) {
            $do === 'sync' => $this->sync->sync($order)->changed() ? 'synced' : 'unchanged',
            $do === TicketActions::SEND => $this->actions->send($order),
            $ticket !== null => $this->actions->apply($ticket, $order, $do),
            default => 'failed',
        };

        wp_safe_redirect(add_query_arg(self::DONE, $done, $order->get_edit_order_url()) . '#' . self::BOX);
        exit;
    }

    private function renderStatus(Ticket $ticket): void
    {
        [$tone, $text] = Labels::status($ticket->status);
        ?>
        <span class="fluko-badge<?php echo $tone !== 'plain' ? ' fluko-badge--' . esc_attr($tone) : ''; ?>"><?php echo esc_html($text); ?></span>
        <?php if ($ticket->status === Status::Void && $ticket->voidReason !== null) : ?>
            <span class="fluko-tickets-order__note"><?php echo esc_html(Labels::voidReason($ticket->voidReason)); ?></span>
        <?php elseif ($ticket->mode === Mode::Passes) : ?>
            <span class="fluko-tickets-order__note">
                <?php
                /* translators: 1: entries left, 2: entries in total. */
                echo esc_html(sprintf(__('%1$d of %2$d entries left', 'fluko-qr-tickets-for-woocommerce'), $ticket->usesLeft, $ticket->usesTotal));
            ?>
            </span>
        <?php endif; ?>
        <?php
    }

    private function renderActions(\WC_Order $order, Ticket $ticket): void
    {
        foreach (TicketActions::available($ticket, $order) as $do) {
            // Sending is one button for the whole order, above the table.
            if ($do === TicketActions::SEND) {
                continue;
            }

            $confirm = TicketActions::confirm($do);
            printf(
                '<a class="fluko-btn fluko-btn--sm fluko-btn--line" href="%s"%s>%s</a> ',
                esc_url($this->url($order, $do, $ticket)),
                $confirm !== '' ? ' data-fluko-tickets-confirm="' . esc_attr($confirm) . '"' : '',
                esc_html(TicketActions::label($do)),
            );
        }
    }

    private function renderDone(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a result code to show, read only.
        $done = isset($_GET[self::DONE]) ? sanitize_key(wp_unslash($_GET[self::DONE])) : '';

        [$tone, $text] = TicketActions::message($done);

        if ($text !== '') {
            printf('<div class="fluko-admin__message fluko-admin__message--%s" role="status"><p>%s</p></div>', esc_attr($tone), esc_html($text));
        }
    }

    private function url(\WC_Order $order, string $do, ?Ticket $ticket = null): string
    {
        $args = ['action' => self::ACTION, 'order' => $order->get_id(), 'do' => $do];

        if ($ticket !== null) {
            $args['ticket'] = $ticket->id;
        }

        return wp_nonce_url(add_query_arg($args, admin_url('admin-post.php')), self::ACTION . '_' . $order->get_id());
    }

    private function hasTicketProducts(\WC_Order $order): bool
    {
        foreach ($order->get_items('line_item') as $item) {
            $product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;

            if ($product instanceof \WC_Product && $this->products->resolve($product) !== null) {
                return true;
            }
        }

        return false;
    }

    private static function order(mixed $postOrOrder): ?\WC_Order
    {
        $order = $postOrOrder instanceof \WP_Post ? wc_get_order($postOrOrder->ID) : $postOrOrder;

        return $order instanceof \WC_Order ? $order : null;
    }
}
