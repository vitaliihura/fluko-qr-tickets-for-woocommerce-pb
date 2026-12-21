<?php

declare(strict_types=1);

namespace Fluko\Tickets\Frontend;

use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Infrastructure\Delivery\TicketView;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The tickets on the customer side of the shop: a block under the order
 * details, on the order received page and in the account, where the buyer
 * also enters the names of the attendees, and a Tickets tab in My Account.
 */
final class CustomerTickets implements Module
{
    public const ENDPOINT = 'fluko-tickets';
    public const NAMES = 'fluko_tickets_names';

    /** The Tickets tab lists the tickets of this many latest paid orders. */
    private const ACCOUNT_ORDERS = 50;

    /** Result of a names form sent in this request: saved, failed or empty. */
    private string $result = '';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly TicketRepository $tickets,
        private readonly TemplateLoader $templates,
    ) {}

    public function register(): void
    {
        $this->hooks->action('woocommerce_order_details_after_order_table', [$this, 'orderBlock'], 5);
        $this->hooks->action('wp_loaded', [$this, 'saveNames']);
        $this->hooks->filter('woocommerce_get_query_vars', [$this, 'queryVars']);
        $this->hooks->filter('woocommerce_account_menu_items', [$this, 'menu']);
        $this->hooks->filter('woocommerce_endpoint_' . self::ENDPOINT . '_title', [$this, 'title']);
        $this->hooks->action('woocommerce_account_' . self::ENDPOINT . '_endpoint', [$this, 'account']);
        $this->hooks->action('init', [$this, 'flushOnce'], 99);
        $this->hooks->action('wp_enqueue_scripts', [$this, 'styles']);
    }

    public function orderBlock(\WC_Order $order): void
    {
        // Void tickets let no one in, the buyer has nothing to do with them.
        $tickets = self::live($this->tickets->forOrder($order->get_id()));

        if ($tickets === [] || ! $order->is_paid()) {
            return;
        }

        $editable = array_filter($tickets, static fn(Ticket $ticket): bool => $ticket->nameEditable());

        wp_enqueue_style('fluko-tickets-customer');

        $html = $this->templates->render('order-tickets', [
            'order' => $order,
            'views' => array_map(static fn(Ticket $ticket): TicketView => TicketView::of($ticket), $tickets),
            'editable' => $editable !== [],
            'field' => self::NAMES,
            'nonce' => wp_create_nonce(self::NAMES . '_' . $order->get_id()),
            'result' => $this->result,
        ]);

        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }

    /**
     * Saves the attendee names from the order block. The buyer is the
     * customer of the order or anyone who holds the order key, the same
     * rule WooCommerce applies on the order received page.
     *
     * The page then renders in the same request, without a redirect: a
     * guest past the first minutes after the order would meet the email
     * check of WooCommerce again, so the form carries that check along.
     */
    public function saveNames(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below, per order.
        if (! isset($_POST[self::NAMES], $_POST['fluko_tickets_order']) || ! is_array($_POST[self::NAMES])) {
            return;
        }

        $orderId = absint(wp_unslash($_POST['fluko_tickets_order']));
        $key = isset($_POST['fluko_tickets_key']) ? sanitize_text_field(wp_unslash($_POST['fluko_tickets_key'])) : '';
        $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
        $email = isset($_POST['fluko_tickets_email']) ? sanitize_email(wp_unslash($_POST['fluko_tickets_email'])) : '';
        $names = [];

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is unslashed and cleaned in the loop.
        foreach (wp_unslash($_POST[self::NAMES]) as $id => $name) {
            if (is_string($name)) {
                $names[(int) $id] = self::cleanName($name);
            }
        }
        // phpcs:enable

        $order = wc_get_order($orderId);

        if (! $order instanceof \WC_Order || ! self::owns($order, $nonce, $key, $email)) {
            $this->result = 'failed';

            return;
        }

        // The guest proved the order key and its email, which is what the
        // email check of the order received page asks for: let the page
        // show the order in this request.
        $this->hooks->filter('woocommerce_order_email_verification_grace_period', static fn(int $period, \WC_Order $checked): int => $checked->get_id() === $orderId ? PHP_INT_MAX : $period, 10, 2);

        foreach ($this->tickets->forOrder($orderId) as $ticket) {
            if (isset($names[$ticket->id]) && $ticket->nameEditable()) {
                $this->tickets->rename($ticket->id, $names[$ticket->id]);
            }
        }

        $this->result = 'saved';
    }

    /**
     * @param array<string, string> $vars
     * @return array<string, string>
     */
    public function queryVars(array $vars): array
    {
        $vars[self::ENDPOINT] = self::ENDPOINT;

        return $vars;
    }

    /**
     * @param array<string, string> $items
     * @return array<string, string>
     */
    public function menu(array $items): array
    {
        $tab = [self::ENDPOINT => __('Tickets', 'fluko-qr-tickets-for-woocommerce')];
        $at = array_search('orders', array_keys($items), true);

        if ($at === false) {
            return $items + $tab;
        }

        return array_slice($items, 0, $at + 1, true) + $tab + array_slice($items, $at + 1, null, true);
    }

    public function title(): string
    {
        return __('Tickets', 'fluko-qr-tickets-for-woocommerce');
    }

    public function account(): void
    {
        $orders = wc_get_orders([
            'customer_id' => get_current_user_id(),
            'status' => array_map(static fn(string $status): string => 'wc-' . $status, wc_get_is_paid_statuses()),
            'limit' => self::ACCOUNT_ORDERS,
            'orderby' => 'date',
            'order' => 'DESC',
            'return' => 'ids',
        ]);
        $ids = array_map(static fn($order): int => $order instanceof \WC_Order ? $order->get_id() : (int) $order, is_array($orders) ? $orders : []);

        wp_enqueue_style('fluko-tickets-customer');

        $html = $this->templates->render('account-tickets', [
            'views' => array_map(static fn(Ticket $ticket): TicketView => TicketView::of($ticket), self::live($this->tickets->forOrders(array_values($ids)))),
            'shop' => wc_get_page_permalink('shop'),
        ]);

        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }

    /**
     * The account tab needs its rewrite rule once after the plugin starts or
     * updates. WooCommerce adds the endpoint from the query vars on init.
     */
    public function flushOnce(): void
    {
        if (get_option('fluko_tickets_rewrite') === $this->info->version) {
            return;
        }

        flush_rewrite_rules(false);
        update_option('fluko_tickets_rewrite', $this->info->version, false);
    }

    public function styles(): void
    {
        $file = $this->info->dir() . 'assets/dist/customer.asset.php';
        $asset = is_readable($file) ? require $file : ['version' => $this->info->version];

        wp_register_style('fluko-tickets-customer', $this->info->url() . 'assets/dist/customer.css', [], $asset['version']);
    }

    /**
     * The customer of the order, logged in, with the form nonce. A guest
     * with the order key and the billing email instead: a guest nonce does
     * not survive the session WooCommerce starts during checkout, and the
     * key is a secret of its own against forged posts.
     */
    private static function owns(\WC_Order $order, string $nonce, string $key, string $email): bool
    {
        $customer = $order->get_customer_id();

        if ($customer > 0 && $customer === get_current_user_id()) {
            return wp_verify_nonce($nonce, self::NAMES . '_' . $order->get_id()) !== false;
        }

        return $key !== ''
            && $email !== ''
            && hash_equals($order->get_order_key(), $key)
            && hash_equals(strtolower($order->get_billing_email()), strtolower($email));
    }

    /**
     * @param list<Ticket> $tickets
     * @return list<Ticket>
     */
    private static function live(array $tickets): array
    {
        return array_values(array_filter($tickets, static fn(Ticket $ticket): bool => $ticket->status !== Status::Void));
    }

    public static function cleanName(string $name): string
    {
        return mb_substr(trim(sanitize_text_field($name)), 0, 100);
    }
}
