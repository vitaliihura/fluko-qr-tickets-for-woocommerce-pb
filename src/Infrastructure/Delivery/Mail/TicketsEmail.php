<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Delivery\Mail;

use Fluko\Tickets\Domain\Qr\QrEncoder;
use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Infrastructure\Delivery\TicketLinks;
use Fluko\Tickets\Infrastructure\Delivery\TicketPdf;
use Fluko\Tickets\Infrastructure\Delivery\TicketView;
use Fluko\Tickets\Infrastructure\Qr\PngQr;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\Log\Logger;

defined('ABSPATH') || exit;

/**
 * The Tickets email: every ticket of the order in force, each with its QR
 * code, number, details and link, and one PDF with all of them attached.
 *
 * wp_mail always gets the version that works anywhere: QR images load from
 * the ticket links and every ticket links its PDF. When phpmailer_init then
 * runs for this very message, the body is swapped for the full version:
 * QR images inline as cid parts and one PDF with all tickets attached, both
 * built in memory. Mail plugins that send past PHPMailer, or change the
 * body before, keep the linked version, so no image is ever broken and
 * nothing is written to disk.
 */
final class TicketsEmail extends \WC_Email
{
    public const ID = 'fluko_tickets';

    /** A PDF of more tickets takes long to build while the order is paid. */
    public const PDF_LIMIT = 20;

    /** @var list<TicketView> */
    private array $views = [];

    /** @var array<string, string> Content id and PNG bytes of inline images. */
    private array $images = [];

    private string $pdf = '';

    /** True while the full version with inline parts is rendered. */
    private bool $inline = false;

    /** The linked version exactly as it went to wp_mail. */
    private ?string $sent = null;

    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly QrEncoder $qr,
        private readonly TicketPdf $pdfs,
        private readonly Logger $logger,
        private readonly string $templates,
    ) {
        $this->id = self::ID;
        $this->customer_email = true;
        $this->title = __('QR tickets', 'fluko-qr-tickets-for-woocommerce');
        $this->description = __('Sent to the customer once the tickets of a paid order are issued, and again from the order screen. Holds a QR code for every ticket and a PDF with all of them.', 'fluko-qr-tickets-for-woocommerce');
        $this->template_html = 'emails/fluko-tickets.php';
        $this->template_plain = 'emails/plain/fluko-tickets.php';
        $this->template_base = $templates;
        $this->placeholders = [
            '{order_date}' => '',
            '{order_number}' => '',
        ];

        parent::__construct();
    }

    public function get_default_subject(): string
    {
        return __('Your tickets for order #{order_number}', 'fluko-qr-tickets-for-woocommerce');
    }

    public function get_default_heading(): string
    {
        return __('Your tickets', 'fluko-qr-tickets-for-woocommerce');
    }

    public function get_default_additional_content(): string
    {
        return __('Show the QR code at the entrance, on the phone screen or printed.', 'fluko-qr-tickets-for-woocommerce');
    }

    /**
     * Sends the tickets of the order that are in force. False when the email
     * is turned off, the order has no email address or no ticket to send.
     */
    public function trigger(\WC_Order $order): bool
    {
        $this->setup_locale();

        try {
            $this->object = $order;
            $this->recipient = $order->get_billing_email();
            $created = $order->get_date_created();
            $this->placeholders['{order_date}'] = $created !== null ? wc_format_datetime($created) : '';
            $this->placeholders['{order_number}'] = $order->get_order_number();

            $live = array_values(array_filter(
                $this->tickets->forOrder($order->get_id()),
                static fn(Ticket $ticket): bool => $ticket->status !== Status::Void,
            ));

            if (! $this->is_enabled() || $this->get_recipient() === '' || $live === []) {
                return false;
            }

            $this->views = array_map(static fn(Ticket $ticket): TicketView => TicketView::of($ticket), $live);

            return (bool) $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
        } finally {
            $this->views = [];
            $this->images = [];
            $this->pdf = '';
            $this->inline = false;
            $this->sent = null;
            $this->restore_locale();
        }
    }

    /**
     * @param string   $to
     * @param string   $subject
     * @param string   $message
     * @param string   $headers
     * @param string[] $attachments
     */
    public function send($to, $subject, $message, $headers, $attachments): bool
    {
        add_filter('woocommerce_mail_content', [$this, 'remember'], PHP_INT_MAX);
        add_action('phpmailer_init', [$this, 'attachParts']);

        try {
            return (bool) parent::send($to, $subject, $message, $headers, $attachments);
        } finally {
            remove_filter('woocommerce_mail_content', [$this, 'remember'], PHP_INT_MAX);
            remove_action('phpmailer_init', [$this, 'attachParts']);
        }
    }

    /**
     * Keeps the body WooCommerce hands to wp_mail, so phpmailer_init can
     * tell this message from any other one sent meanwhile.
     *
     * @param string $message
     */
    public function remember($message): string
    {
        $this->sent ??= (string) $message;

        return (string) $message;
    }

    /**
     * Swaps the linked version for the full one with the QR images inline
     * and the PDF attached. Runs only for the body this email handed over;
     * anything else, or any failure, leaves the linked version in place.
     *
     * @param \PHPMailer\PHPMailer\PHPMailer $mailer
     */
    public function attachParts($mailer): void
    {
        if ($this->sent === null || $mailer->Body !== $this->sent) {
            return;
        }

        $plain = $this->get_email_type() === 'plain';

        try {
            // A plain text email has nothing to show the QR images in, they
            // would only hang there as stray attachments; the PDF has them.
            foreach ($plain ? [] : $this->views as $view) {
                $this->images[self::cid($view)] = PngQr::render($this->qr->encode($view->url), 6);
            }

            if (count($this->views) <= self::PDF_LIMIT && TicketPdf::available()) {
                try {
                    $this->pdf = $this->pdfs->render($this->views);
                } catch (\Throwable $error) {
                    // The email still goes out, with the PDF links instead.
                    $this->logger->error('The PDF for the tickets email could not be built.', ['error' => $error->getMessage()]);
                }
            }

            $this->inline = true;
            $body = (string) apply_filters('woocommerce_mail_content', $this->style_inline($this->get_content())); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a WooCommerce hook.
            $alt = $this->get_email_type() === 'multipart'
                ? wordwrap((string) preg_replace($this->plain_search, $this->plain_replace, wp_strip_all_tags($this->get_content_plain())))
                : null;
            // get_content() marks the email as sending; WooCommerce reads that
            // flag on the next phpmailer_init, which may be another email.
            $this->sending = false;

            foreach ($this->images as $cid => $png) {
                $mailer->addStringEmbeddedImage($png, $cid, $cid . '.png', 'base64', 'image/png');
            }

            if ($this->pdf !== '') {
                $mailer->addStringAttachment($this->pdf, $this->pdfName(), 'base64', 'application/pdf');
            }

            $mailer->Body = $body;

            if ($alt !== null) {
                $mailer->AltBody = $alt;
            }
        } catch (\Throwable $error) {
            $this->sending = false;
            $this->logger->error('The QR images or the PDF could not be added to the tickets email, it went out with links.', ['error' => $error->getMessage()]);
        }
    }

    public function get_content_html(): string
    {
        return wc_get_template_html($this->template_html, $this->args(false), '', $this->template_base);
    }

    public function get_content_plain(): string
    {
        return wc_get_template_html($this->template_plain, $this->args(true), '', $this->template_base);
    }

    /**
     * @return array<string, mixed>
     */
    private function args(bool $plain): array
    {
        $tickets = [];

        foreach ($this->views as $view) {
            $cid = self::cid($view);
            $tickets[] = [
                'view' => $view,
                'image' => $this->inline && isset($this->images[$cid]) ? 'cid:' . $cid : TicketLinks::file($view->ticket, TicketLinks::PNG),
                'pdf_url' => TicketLinks::file($view->ticket, TicketLinks::PDF),
            ];
        }

        return [
            'order' => $this->object,
            'tickets' => $tickets,
            'pdf_attached' => $this->inline && $this->pdf !== '',
            'email_heading' => $this->get_heading(),
            'additional_content' => $this->get_additional_content(),
            'sent_to_admin' => false,
            'plain_text' => $plain,
            'email' => $this,
        ];
    }

    private function pdfName(): string
    {
        $order = $this->object instanceof \WC_Order ? $this->object->get_order_number() : '';

        /* translators: %s: order number. */
        return sanitize_file_name(sprintf(__('tickets-%s', 'fluko-qr-tickets-for-woocommerce'), $order)) . '.pdf';
    }

    private static function cid(TicketView $view): string
    {
        return 'fluko-ticket-' . $view->ticket->id;
    }
}
