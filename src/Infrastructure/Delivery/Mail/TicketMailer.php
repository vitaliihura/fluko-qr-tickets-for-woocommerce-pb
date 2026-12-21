<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Delivery\Mail;

use Fluko\Tickets\Domain\Qr\QrEncoder;
use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Frontend\TemplateLoader;
use Fluko\Tickets\Infrastructure\Delivery\TicketPdf;
use Fluko\Tickets\Infrastructure\Delivery\TicketView;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Log\Logger;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Registers the Tickets email with WooCommerce, sends it, and adds a short
 * list of ticket links to the order emails of the customer, so a buyer who
 * missed the Tickets email still finds the tickets.
 */
final class TicketMailer implements Module
{
    /** Order emails that carry the ticket links. */
    private const ORDER_EMAILS = ['customer_processing_order', 'customer_completed_order', 'customer_invoice'];

    private ?TicketsEmail $email = null;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly TicketRepository $tickets,
        private readonly QrEncoder $qr,
        private readonly TicketPdf $pdf,
        private readonly TemplateLoader $templates,
        private readonly Logger $logger,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('woocommerce_email_classes', [$this, 'addEmail']);
        $this->hooks->action('woocommerce_email_after_order_table', [$this, 'orderBlock'], 20, 4);
    }

    /**
     * @param array<string, \WC_Email> $emails
     * @return array<string, \WC_Email>
     */
    public function addEmail(array $emails): array
    {
        $emails['Fluko_Tickets_Email'] = $this->email();

        return $emails;
    }

    /**
     * Sends the tickets of the order in force to the customer.
     */
    public function send(\WC_Order $order): bool
    {
        // Loads the mailer, which builds the email classes through the filter above.
        WC()->mailer();

        return $this->email()->trigger($order);
    }

    /**
     * @param mixed $email
     */
    public function orderBlock(\WC_Order $order, bool $sentToAdmin, bool $plain, $email): void
    {
        if ($sentToAdmin || ! $email instanceof \WC_Email || ! in_array($email->id, self::ORDER_EMAILS, true) || ! $order->is_paid()) {
            return;
        }

        $live = array_values(array_filter(
            $this->tickets->forOrder($order->get_id()),
            static fn(Ticket $ticket): bool => $ticket->status !== Status::Void,
        ));

        if ($live === []) {
            return;
        }

        $html = $this->templates->render($plain ? 'email-order-tickets-plain' : 'email-order-tickets', [
            'views' => array_map(static fn(Ticket $ticket): TicketView => TicketView::of($ticket), $live),
        ]);

        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
    }

    private function email(): TicketsEmail
    {
        return $this->email ??= new TicketsEmail($this->tickets, $this->qr, $this->pdf, $this->logger, $this->info->dir() . 'templates/');
    }
}
