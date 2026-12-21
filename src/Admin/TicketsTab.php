<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Domain\Qr\QrEncoder;
use Fluko\Tickets\Domain\Qr\SvgQr;
use Fluko\Tickets\Domain\Ticket\Mode;
use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TokenFactory;
use Fluko\Tickets\Frontend\ScannerPage;
use Fluko\Tickets\Infrastructure\Delivery\TicketLinks;
use Fluko\Tickets\Infrastructure\Delivery\TicketView;
use Fluko\Tickets\Infrastructure\Storage\ScanRepository;
use Fluko\Tickets\Infrastructure\Storage\TicketFilter;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Tickets tab: the first steps for a new shop, the list of every ticket
 * with search, filters and bulk actions, and the screen of one ticket with
 * its check-in log and actions.
 */
final class TicketsTab implements Module
{
    public const ACTION = 'fluko_tickets_ticket';
    public const BULK = 'fluko_tickets_bulk';
    public const TEST = TestTicket::ACTION;
    public const STARTED = 'fluko_tickets_started';
    private const PER_PAGE = 20;
    private const COUNT_CAP = 10000;
    private const BULK_MAX = 100;

    /** @var array<int, \WC_Order|false> */
    private array $orders = [];

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly TicketRepository $tickets,
        private readonly ScanRepository $scans,
        private readonly TicketActions $actions,
        private readonly TestTicket $test,
        private readonly CsvExport $export,
        private readonly QrEncoder $qr,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::ACTION, [$this, 'handleTicket'], 10, 0);
        $this->hooks->action('admin_post_' . self::BULK, [$this, 'handleBulk'], 10, 0);
        $this->hooks->action('admin_post_' . self::TEST, [$this, 'handleTest'], 10, 0);
        $this->hooks->action('admin_post_' . self::STARTED, [$this, 'handleStarted'], 10, 0);
    }

    public static function url(?Ticket $ticket = null): string
    {
        $url = admin_url('admin.php?page=' . SettingsPage::SLUG);

        return $ticket !== null ? add_query_arg('ticket', $ticket->id, $url) : $url;
    }

    public function handleTicket(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked right below, per ticket.
        $id = isset($_POST['ticket']) ? absint(wp_unslash($_POST['ticket'])) : 0;
        $do = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
        // phpcs:enable

        check_admin_referer(self::ACTION . '_' . $id);
        $this->guard();

        $ticket = $this->tickets->findById($id);

        if ($ticket === null) {
            Flash::add('error', __('The ticket does not exist any more.', 'fluko-qr-tickets-for-woocommerce'));
            wp_safe_redirect(self::url());
            exit;
        }

        $order = wc_get_order($ticket->orderId);
        [$tone, $text] = TicketActions::message($this->actions->apply($ticket, $order instanceof \WC_Order ? $order : null, $do));

        if ($text !== '') {
            Flash::add($tone === 'error' ? 'error' : 'success', $text);
        }

        // A reissued ticket gets a new row: the screen follows to it.
        $next = $do === TicketActions::REISSUE ? ($this->actions->reissued() ?? $ticket) : $ticket;
        wp_safe_redirect(self::url($next));
        exit;
    }

    public function handleBulk(): void
    {
        check_admin_referer(self::BULK);
        $this->guard();

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
        $do = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
        $ids = isset($_POST['tickets']) && is_array($_POST['tickets']) ? array_slice(array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['tickets']))))), 0, self::BULK_MAX) : [];
        $back = isset($_POST['back']) ? esc_url_raw(wp_unslash($_POST['back'])) : '';
        // phpcs:enable

        if ($ids === [] || ! in_array($do, [TicketActions::VOID, TicketActions::SEND], true)) {
            Flash::add('warning', __('Tick the tickets and pick an action first.', 'fluko-qr-tickets-for-woocommerce'));
        } else {
            $this->bulk($do, $ids);
        }

        wp_safe_redirect($back !== '' ? $back : self::url());
        exit;
    }

    public function handleTest(): void
    {
        check_admin_referer(self::TEST);
        $this->guard();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
        $product = isset($_POST['product']) ? absint(wp_unslash($_POST['product'])) : 0;
        $order = $this->test->create($product, wp_get_current_user());

        if (! $order instanceof \WC_Order) {
            Flash::add('error', $order);
        } elseif ($this->tickets->forOrder($order->get_id()) === []) {
            /* translators: %s: order number. */
            Flash::add('warning', sprintf(__('Order #%s was made, but no ticket was issued. Open the order and check its QR tickets box.', 'fluko-qr-tickets-for-woocommerce'), $order->get_order_number()));
        } else {
            /* translators: 1: order number, 2: email address. */
            Flash::add('success', sprintf(__('Test order #%1$s is completed and its ticket went to %2$s. Scan the QR code from the email with the scanner below.', 'fluko-qr-tickets-for-woocommerce'), $order->get_order_number(), $order->get_billing_email()));
        }

        wp_safe_redirect(self::url());
        exit;
    }

    public function handleStarted(): void
    {
        check_admin_referer(self::STARTED);
        $this->guard();
        Settings::set('started', true);
        wp_safe_redirect(self::url());
        exit;
    }

    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks the ticket.
        $id = isset($_GET['ticket']) ? absint(wp_unslash($_GET['ticket'])) : 0;

        if ($id > 0) {
            $this->renderTicket($id);

            return;
        }

        echo '<div class="fluko-admin__stack">';

        if (! Settings::all()['started'] && ! $this->scans->anyAdmitted()) {
            $this->renderSteps();
        }

        $this->renderList();
        echo '</div>';
    }

    private function renderList(): void
    {
        $zone = wp_timezone();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only filters.
        $filter = TicketFilter::fromArgs(map_deep(wp_unslash($_GET), 'sanitize_text_field'), $zone);
        $page = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;
        // phpcs:enable
        $total = $this->tickets->count($filter, self::COUNT_CAP);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $rows = $this->tickets->search($filter, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $args = $filter->args($zone);
        $products = $this->tickets->products() + TicketProducts::all();
        $here = add_query_arg($args + ($page > 1 ? ['paged' => (string) $page] : []), self::url());
        ?>
        <section class="fluko-admin__card fluko-tickets-list">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Tickets', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Every ticket of every order, the newest first. Search by number, attendee, email or order number.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                </div>
                <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(CsvExport::url(CsvExport::TICKETS, $args)); ?>"><?php esc_html_e('Export CSV', 'fluko-qr-tickets-for-woocommerce'); ?></a>
            </div>

            <form class="fluko-admin__filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" role="search">
                <input type="hidden" name="page" value="<?php echo esc_attr(SettingsPage::SLUG); ?>">
                <div class="fluko-admin__field fluko-tickets-list__search">
                    <label class="fluko-label" for="fluko-tickets-s"><?php esc_html_e('Search', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                    <input class="fluko-field fluko-field--sm" type="search" id="fluko-tickets-s" name="s" value="<?php echo esc_attr($filter->search); ?>" maxlength="<?php echo esc_attr((string) TicketFilter::MAX_SEARCH); ?>">
                </div>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-tickets-product"><?php esc_html_e('Product', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                    <select class="fluko-field fluko-field--sm" id="fluko-tickets-product" name="product">
                        <option value=""><?php esc_html_e('All products', 'fluko-qr-tickets-for-woocommerce'); ?></option>
                        <?php foreach ($products as $productId => $productName) : ?>
                            <option value="<?php echo esc_attr((string) $productId); ?>" <?php selected($productId, $filter->product); ?>><?php echo esc_html($productName !== '' ? $productName : TicketProducts::name($productId)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-tickets-status"><?php esc_html_e('Status', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                    <select class="fluko-field fluko-field--sm" id="fluko-tickets-status" name="status">
                        <option value=""><?php esc_html_e('Any status', 'fluko-qr-tickets-for-woocommerce'); ?></option>
                        <?php foreach (Status::cases() as $status) : ?>
                            <option value="<?php echo esc_attr($status->value); ?>" <?php selected($status->value, $filter->status !== null ? $filter->status->value : ''); ?>><?php echo esc_html(Labels::status($status)[1]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <fieldset class="fluko-admin__field fluko-tickets-list__dates">
                    <legend class="fluko-label"><?php esc_html_e('Issued', 'fluko-qr-tickets-for-woocommerce'); ?></legend>
                    <span class="fluko-tickets-list__range">
                        <label class="screen-reader-text" for="fluko-tickets-from"><?php esc_html_e('Issued from', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                        <input class="fluko-field fluko-field--sm" type="date" id="fluko-tickets-from" name="from" value="<?php echo esc_attr($args['from'] ?? ''); ?>">
                        <span aria-hidden="true">-</span>
                        <label class="screen-reader-text" for="fluko-tickets-to"><?php esc_html_e('Issued to', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                        <input class="fluko-field fluko-field--sm" type="date" id="fluko-tickets-to" name="to" value="<?php echo esc_attr($args['to'] ?? ''); ?>">
                    </span>
                </fieldset>
                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm"><?php esc_html_e('Show', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                <?php if (! $filter->isEmpty()) : ?>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(self::url()); ?>"><?php esc_html_e('Clear', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                <?php endif; ?>
            </form>

            <?php if ($rows === []) : ?>
                <p class="fluko-admin__empty">
                    <?php $filter->isEmpty() ? esc_html_e('No tickets yet. They appear here as soon as an order with a ticket product is paid.', 'fluko-qr-tickets-for-woocommerce') : esc_html_e('No tickets match this search.', 'fluko-qr-tickets-for-woocommerce'); ?>
                </p>
            <?php else : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="fluko-tickets-bulk">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::BULK); ?>">
                    <input type="hidden" name="back" value="<?php echo esc_attr($here); ?>">
                    <?php wp_nonce_field(self::BULK); ?>
                    <div class="fluko-admin__actions fluko-tickets-bulk__bar">
                        <label class="screen-reader-text" for="fluko-tickets-bulk-do"><?php esc_html_e('Action for the ticked tickets', 'fluko-qr-tickets-for-woocommerce'); ?></label>
                        <select class="fluko-field fluko-field--sm" id="fluko-tickets-bulk-do" name="do">
                            <option value=""><?php esc_html_e('With the ticked tickets', 'fluko-qr-tickets-for-woocommerce'); ?></option>
                            <option value="<?php echo esc_attr(TicketActions::SEND); ?>"><?php esc_html_e('Send to the customers again', 'fluko-qr-tickets-for-woocommerce'); ?></option>
                            <option value="<?php echo esc_attr(TicketActions::VOID); ?>"><?php esc_html_e('Void', 'fluko-qr-tickets-for-woocommerce'); ?></option>
                        </select>
                        <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" data-fluko-tickets-bulk-confirm="<?php esc_attr_e('Void the ticked tickets? They stop letting anyone in. Each can be restored on its own screen.', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php esc_html_e('Apply', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                    </div>
                    <table class="fluko-table fluko-tickets-table">
                        <thead>
                            <tr>
                                <td class="fluko-tickets-table__pick">
                                    <label class="fluko-check">
                                        <input type="checkbox" class="fluko-check__input" data-fluko-tickets-all>
                                        <span class="screen-reader-text"><?php esc_html_e('Tick all tickets on this page', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                                    </label>
                                </td>
                                <th scope="col"><?php esc_html_e('Ticket', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Item', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Attendee', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Order', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Status', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Issued', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $ticket) : ?>
                                <?php $order = $this->order($ticket->orderId); ?>
                                <tr>
                                    <td class="fluko-tickets-table__pick">
                                        <label class="fluko-check">
                                            <input type="checkbox" class="fluko-check__input" name="tickets[]" value="<?php echo esc_attr((string) $ticket->id); ?>" data-fluko-tickets-pick>
                                            <span class="screen-reader-text">
                                                <?php
                                                /* translators: %s: ticket number. */
                                                echo esc_html(sprintf(__('Tick ticket %s', 'fluko-qr-tickets-for-woocommerce'), TokenFactory::formatCode($ticket->code)));
                                ?>
                                            </span>
                                        </label>
                                    </td>
                                    <td data-label="<?php esc_attr_e('Ticket', 'fluko-qr-tickets-for-woocommerce'); ?>">
                                        <a class="fluko-mono" href="<?php echo esc_url(self::url($ticket)); ?>"><?php echo esc_html(TokenFactory::formatCode($ticket->code)); ?></a>
                                    </td>
                                    <td data-label="<?php esc_attr_e('Item', 'fluko-qr-tickets-for-woocommerce'); ?>">
                                        <span class="fluko-tickets-table__cell">
                                            <?php echo esc_html((string) ($ticket->snapshot['name'] ?? '')); ?>
                                            <span class="fluko-tickets-table__note"><?php echo esc_html(Labels::mode($ticket->mode)); ?></span>
                                        </span>
                                    </td>
                                    <td data-label="<?php esc_attr_e('Attendee', 'fluko-qr-tickets-for-woocommerce'); ?>">
                                        <span class="fluko-tickets-table__cell">
                                            <?php if ($ticket->isForgotten()) : ?>
                                                <?php esc_html_e('Personal data removed', 'fluko-qr-tickets-for-woocommerce'); ?>
                                            <?php else : ?>
                                                <?php echo esc_html($ticket->holderName !== '' ? $ticket->holderName : __('No name yet', 'fluko-qr-tickets-for-woocommerce')); ?>
                                                <span class="fluko-tickets-table__note"><?php echo esc_html($ticket->holderEmail); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td data-label="<?php esc_attr_e('Order', 'fluko-qr-tickets-for-woocommerce'); ?>"><span class="fluko-tickets-table__cell"><?php $this->renderOrder($ticket->orderId, $order); ?></span></td>
                                    <td data-label="<?php esc_attr_e('Status', 'fluko-qr-tickets-for-woocommerce'); ?>"><span class="fluko-tickets-table__cell"><?php $this->renderStatus($ticket); ?></span></td>
                                    <td data-label="<?php esc_attr_e('Issued', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html(self::when($ticket->createdAt)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </form>
                <?php $this->renderPager($page, $pages, $total, count($rows), $args); ?>
            <?php endif; ?>
        </section>
        <?php
    }

    private function renderTicket(int $id): void
    {
        $ticket = $this->tickets->findById($id);
        ?>
        <p class="fluko-tickets-back"><a href="<?php echo esc_url(self::url()); ?>"><?php esc_html_e('All tickets', 'fluko-qr-tickets-for-woocommerce'); ?></a></p>
        <?php

        if ($ticket === null) {
            echo '<section class="fluko-admin__card"><p class="fluko-admin__empty">' . esc_html__('The ticket does not exist any more.', 'fluko-qr-tickets-for-woocommerce') . '</p></section>';

            return;
        }

        $order = $this->order($ticket->orderId);
        $view = TicketView::of($ticket);
        $scans = $this->scans->forTicket($ticket->id, 200);
        $actions = TicketActions::available($ticket, $order instanceof \WC_Order ? $order : null);
        ?>
        <div class="fluko-admin__columns">
            <div class="fluko-admin__stack">
                <section class="fluko-admin__card">
                    <div class="fluko-admin__card-head">
                        <div>
                            <h2 class="fluko-admin__card-title">
                                <?php
                                /* translators: %s: ticket number. */
                                echo esc_html(sprintf(__('Ticket %s', 'fluko-qr-tickets-for-woocommerce'), TokenFactory::formatCode($ticket->code)));
        ?>
                            </h2>
                            <p class="fluko-admin__hint"><?php echo esc_html($view->stateText . '. ' . $view->stateNote); ?></p>
                        </div>
                        <?php $this->renderStatus($ticket); ?>
                    </div>
                    <dl class="fluko-facts">
                        <dt><?php esc_html_e('Item', 'fluko-qr-tickets-for-woocommerce'); ?></dt>
                        <dd><?php echo esc_html($view->name); ?></dd>
                        <dt><?php esc_html_e('Ticket type', 'fluko-qr-tickets-for-woocommerce'); ?></dt>
                        <dd><?php echo esc_html(Labels::mode($ticket->mode)); ?></dd>
                        <?php foreach ($view->facts as [$label, $value]) : ?>
                            <dt><?php echo esc_html($label); ?></dt>
                            <dd><?php echo esc_html($value); ?></dd>
                        <?php endforeach; ?>
                        <dt><?php esc_html_e('Order', 'fluko-qr-tickets-for-woocommerce'); ?></dt>
                        <dd><?php $this->renderOrder($ticket->orderId, $order); ?></dd>
                        <dt><?php esc_html_e('Email', 'fluko-qr-tickets-for-woocommerce'); ?></dt>
                        <dd><?php echo esc_html($ticket->isForgotten() ? __('Personal data removed', 'fluko-qr-tickets-for-woocommerce') : $ticket->holderEmail); ?></dd>
                        <?php if ($ticket->status === Status::Void && $ticket->voidReason !== null) : ?>
                            <dt><?php esc_html_e('Void reason', 'fluko-qr-tickets-for-woocommerce'); ?></dt>
                            <dd><?php echo esc_html(Labels::voidReason($ticket->voidReason)); ?></dd>
                        <?php endif; ?>
                        <dt><?php esc_html_e('Issued', 'fluko-qr-tickets-for-woocommerce'); ?></dt>
                        <dd><?php echo esc_html(self::when($ticket->createdAt)); ?></dd>
                    </dl>
                    <div class="fluko-admin__actions">
                        <?php if ($ticket->status !== Status::Void) : ?>
                            <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(TicketLinks::page($ticket)); ?>" target="_blank" rel="noreferrer"><?php esc_html_e('Open the ticket page', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                            <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(TicketLinks::file($ticket, TicketLinks::PDF)); ?>" rel="noreferrer"><?php esc_html_e('PDF', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                        <?php endif; ?>
                        <?php foreach ($actions as $do) : ?>
                            <?php $confirm = TicketActions::confirm($do); ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                                <input type="hidden" name="ticket" value="<?php echo esc_attr((string) $ticket->id); ?>">
                                <input type="hidden" name="do" value="<?php echo esc_attr($do); ?>">
                                <?php wp_nonce_field(self::ACTION . '_' . $ticket->id); ?>
                                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm"<?php echo $confirm !== '' ? ' data-fluko-tickets-confirm="' . esc_attr($confirm) . '"' : ''; ?>><?php echo esc_html(TicketActions::label($do)); ?></button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="fluko-admin__card">
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Check-in log', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                    <?php if ($scans === []) : ?>
                        <p class="fluko-admin__empty"><?php esc_html_e('Not scanned yet.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    <?php else : ?>
                        <table class="fluko-table">
                            <thead>
                                <tr>
                                    <th scope="col"><?php esc_html_e('Time', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                    <th scope="col"><?php esc_html_e('Result', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                    <th scope="col"><?php esc_html_e('Checked by', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                    <th scope="col"><?php esc_html_e('Device', 'fluko-qr-tickets-for-woocommerce'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($scans as $scan) : ?>
                                    <tr>
                                        <td data-label="<?php esc_attr_e('Time', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html($scan['created_at'] !== null ? self::when($scan['created_at']) : ''); ?></td>
                                        <td data-label="<?php esc_attr_e('Result', 'fluko-qr-tickets-for-woocommerce'); ?>"><span class="fluko-tickets-table__cell">
                                            <?php echo esc_html(Labels::result($scan['result'])); ?>
                                            <?php if ($scan['undone_at'] !== null) : ?>
                                                <span class="fluko-tickets-table__note">
                                                    <?php
                                                    /* translators: %s: date and time. */
                                                    echo esc_html(sprintf(__('Taken back %s', 'fluko-qr-tickets-for-woocommerce'), self::when($scan['undone_at'])));
                                                ?>
                                                </span>
                                            <?php endif; ?>
                                        </span></td>
                                        <td data-label="<?php esc_attr_e('Checked by', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html($this->export->who($scan['user_id'], $scan['key_id'])); ?></td>
                                        <td data-label="<?php esc_attr_e('Device', 'fluko-qr-tickets-for-woocommerce'); ?>"><?php echo esc_html($scan['device']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </section>
            </div>

            <aside class="fluko-admin__stack">
                <?php if ($ticket->status !== Status::Void) : ?>
                    <section class="fluko-admin__card fluko-tickets-qr">
                        <?php
                        /* translators: %s: ticket number. */
                        echo SvgQr::render($this->qr->encode(TicketLinks::page($ticket)), sprintf(__('QR code of ticket %s', 'fluko-qr-tickets-for-woocommerce'), TokenFactory::formatCode($ticket->code))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by the plugin from the matrix, the label is escaped there.
                    ?>
                        <p class="fluko-admin__hint"><?php esc_html_e('The same code the customer has. The link in it is a pass: do not share it.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    </section>
                <?php endif; ?>
            </aside>
        </div>
        <?php
    }

    private function renderSteps(): void
    {
        $products = TicketProducts::all(50);
        $hasTickets = $this->tickets->total() > 0;
        $scanner = ScannerPage::url();
        ?>
        <section class="fluko-admin__card fluko-tickets-steps" aria-labelledby="fluko-tickets-steps-title">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title" id="fluko-tickets-steps-title"><?php esc_html_e('First steps', 'fluko-qr-tickets-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Four steps to see a ticket the way a customer gets it and check it in at the door. This card goes away after the first scan.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                </div>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::STARTED); ?>">
                    <?php wp_nonce_field(self::STARTED); ?>
                    <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm"><?php esc_html_e('Hide', 'fluko-qr-tickets-for-woocommerce'); ?></button>
                </form>
            </div>
            <ol class="fluko-checks fluko-tickets-steps__list">
                <li <?php echo $products !== [] ? '' : 'data-state="off"'; ?>>
                    <strong><?php esc_html_e('Make a product a ticket', 'fluko-qr-tickets-for-woocommerce'); ?></strong>
                    <span class="fluko-checks__detail"><?php esc_html_e('Tick QR ticket next to Virtual in the product data and set the event date or the number of entries on the Ticket tab.', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                    <span class="fluko-checks__action">
                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($products !== [] ? ProductList::url() : admin_url('post-new.php?post_type=product')); ?>"><?php $products !== [] ? esc_html_e('Ticket products', 'fluko-qr-tickets-for-woocommerce') : esc_html_e('Add a product', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                    </span>
                </li>
                <li <?php echo $hasTickets ? '' : 'data-state="off"'; ?>>
                    <strong><?php esc_html_e('Send a test ticket to yourself', 'fluko-qr-tickets-for-woocommerce'); ?></strong>
                    <span class="fluko-checks__detail">
                        <?php
                        /* translators: %s: email address. */
                        echo esc_html(sprintf(__('Makes a completed order at zero price, marked as a test, and sends its ticket to %s. Other WooCommerce emails for it stay off.', 'fluko-qr-tickets-for-woocommerce'), wp_get_current_user()->user_email));
        ?>
                    </span>
                    <?php if ($products !== []) : ?>
                        <?php TestTicket::renderForm($products, ! $hasTickets, 'fluko-checks__action'); ?>
                    <?php endif; ?>
                </li>
                <li data-state="off">
                    <strong><?php esc_html_e('Open the scanner on your phone', 'fluko-qr-tickets-for-woocommerce'); ?></strong>
                    <span class="fluko-checks__detail"><?php esc_html_e('Point the phone camera at this code and sign in with your account there. Volunteers without an account get a staff link instead.', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                    <span class="fluko-checks__action fluko-tickets-steps__qr">
                        <?php echo SvgQr::render($this->qr->encode($scanner), __('QR code of the scanner address', 'fluko-qr-tickets-for-woocommerce')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by the plugin from the matrix, the label is escaped there.?>
                    </span>
                </li>
                <li data-state="off">
                    <strong><?php esc_html_e('Scan the ticket from the email', 'fluko-qr-tickets-for-woocommerce'); ?></strong>
                    <span class="fluko-checks__detail"><?php esc_html_e('The scanner says Admitted, and the entry shows in the log on the ticket screen. A second scan of the same code says Already used.', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                </li>
            </ol>
        </section>
        <?php
    }

    /**
     * @param list<int> $ids
     */
    private function bulk(string $do, array $ids): void
    {
        $done = 0;
        $skipped = 0;
        $orders = [];

        foreach ($ids as $id) {
            $ticket = $this->tickets->findById($id);

            if ($ticket === null) {
                $skipped++;

                continue;
            }

            $order = $this->order($ticket->orderId);

            if ($do === TicketActions::SEND) {
                // One email per order with all its tickets.
                if ($order instanceof \WC_Order && TicketActions::available($ticket, $order) !== [] && $ticket->status !== Status::Void) {
                    $orders[$order->get_id()] = $order;
                } else {
                    $skipped++;
                }

                continue;
            }

            $this->actions->apply($ticket, $order instanceof \WC_Order ? $order : null, TicketActions::VOID) === 'voided' ? $done++ : $skipped++;
        }

        foreach ($orders as $order) {
            $this->actions->send($order) === 'sent' ? $done++ : $skipped++;
        }

        $text = $do === TicketActions::SEND
            /* translators: %d: number of orders. */
            ? sprintf(_n('Tickets sent again for %d order.', 'Tickets sent again for %d orders.', $done, 'fluko-qr-tickets-for-woocommerce'), $done)
            /* translators: %d: number of tickets. */
            : sprintf(_n('%d ticket voided.', '%d tickets voided.', $done, 'fluko-qr-tickets-for-woocommerce'), $done);

        if ($skipped > 0) {
            /* translators: %d: number of tickets or orders left as they were. */
            $text .= ' ' . sprintf(_n('%d left as it was: void already or the order is not paid.', '%d left as they were: void already or the order is not paid.', $skipped, 'fluko-qr-tickets-for-woocommerce'), $skipped);
        }

        Flash::add($done > 0 ? 'success' : 'warning', $text);
    }

    private function renderStatus(Ticket $ticket): void
    {
        [$tone, $text] = Labels::status($ticket->status);
        ?>
        <span class="fluko-badge<?php echo $tone !== 'plain' ? ' fluko-badge--' . esc_attr($tone) : ''; ?>"><?php echo esc_html($text); ?></span>
        <?php if ($ticket->mode === Mode::Passes && $ticket->status !== Status::Void) : ?>
            <span class="fluko-tickets-table__note">
                <?php
                /* translators: 1: entries left, 2: entries in total. */
                echo esc_html(sprintf(__('%1$d of %2$d entries left', 'fluko-qr-tickets-for-woocommerce'), $ticket->usesLeft, $ticket->usesTotal));
            ?>
            </span>
        <?php elseif ($ticket->status === Status::Void && $ticket->voidReason !== null) : ?>
            <span class="fluko-tickets-table__note"><?php echo esc_html(Labels::voidReason($ticket->voidReason)); ?></span>
        <?php endif; ?>
        <?php
    }

    private function renderOrder(int $id, \WC_Order|false $order): void
    {
        if (! $order instanceof \WC_Order) {
            echo esc_html('#' . $id);

            return;
        }

        printf('<a href="%s">#%s</a>', esc_url($order->get_edit_order_url()), esc_html($order->get_order_number()));

        if (TestTicket::isTest($order)) {
            echo ' <span class="fluko-badge fluko-badge--warning">' . esc_html__('Test', 'fluko-qr-tickets-for-woocommerce') . '</span>';
        }
    }

    /**
     * @param array<string, string> $args Current filter, kept in the links.
     */
    private function renderPager(int $page, int $pages, int $total, int $shown, array $args): void
    {
        $first = ($page - 1) * self::PER_PAGE + 1;
        $url = static fn(int $to): string => add_query_arg($args + ($to > 1 ? ['paged' => (string) $to] : []), self::url());
        ?>
        <nav class="fluko-pager" aria-label="<?php esc_attr_e('Ticket pages', 'fluko-qr-tickets-for-woocommerce'); ?>">
            <span>
                <?php
                echo esc_html($total >= self::COUNT_CAP
                    /* translators: 1: first ticket on the page, 2: last ticket on the page, 3: number of tickets. */
                    ? sprintf(__('Tickets %1$d to %2$d of more than %3$s. Narrow the search to see the rest.', 'fluko-qr-tickets-for-woocommerce'), $first, $first + $shown - 1, number_format_i18n(self::COUNT_CAP))
                    /* translators: 1: first ticket on the page, 2: last ticket on the page, 3: number of tickets. */
                    : sprintf(__('Tickets %1$d to %2$d of %3$s', 'fluko-qr-tickets-for-woocommerce'), $first, $first + $shown - 1, number_format_i18n($total)));
        ?>
            </span>
            <?php if ($pages > 1) : ?>
                <span class="fluko-pager__links">
                    <?php if ($page > 1) : ?>
                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($url($page - 1)); ?>" rel="prev"><?php esc_html_e('Newer', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                    <?php endif; ?>
                    <?php if ($page < $pages) : ?>
                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($url($page + 1)); ?>" rel="next"><?php esc_html_e('Older', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
        </nav>
        <?php
    }

    private function order(int $id): \WC_Order|false
    {
        if (! array_key_exists($id, $this->orders)) {
            $order = wc_get_order($id);
            $this->orders[$id] = $order instanceof \WC_Order ? $order : false;
        }

        return $this->orders[$id];
    }

    private function guard(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to change tickets.', 'fluko-qr-tickets-for-woocommerce'), '', ['response' => 403]);
        }
    }

    private static function when(\DateTimeImmutable $time): string
    {
        return wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $time->getTimestamp()) ?: '';
    }
}
