<?php

declare(strict_types=1);

namespace Fluko\Tickets\Frontend;

use Fluko\Tickets\Domain\CheckIn\Outcome;
use Fluko\Tickets\Domain\CheckIn\Result;
use Fluko\Tickets\Domain\Qr\QrEncoder;
use Fluko\Tickets\Domain\Qr\SvgQr;
use Fluko\Tickets\Domain\Ticket\Crockford;
use Fluko\Tickets\Domain\Ticket\Ics;
use Fluko\Tickets\Domain\Ticket\ScanInput;
use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TokenFactory;
use Fluko\Tickets\Infrastructure\CheckIn\Access;
use Fluko\Tickets\Infrastructure\CheckIn\AccessResolver;
use Fluko\Tickets\Infrastructure\CheckIn\Gate;
use Fluko\Tickets\Infrastructure\CheckIn\ScanLimiter;
use Fluko\Tickets\Infrastructure\CheckIn\ScanReport;
use Fluko\Tickets\Infrastructure\Delivery\Throttle;
use Fluko\Tickets\Infrastructure\Delivery\Brand;
use Fluko\Tickets\Infrastructure\Delivery\TicketLinks;
use Fluko\Tickets\Infrastructure\Delivery\TicketPdf;
use Fluko\Tickets\Infrastructure\Delivery\TicketView;
use Fluko\Tickets\Infrastructure\Qr\PngQr;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The ticket by its link: the page the buyer shows at the entrance, and the
 * QR image, calendar file and PDF behind the same token. The token is the
 * whole key, so a wrong token and a token of another ticket get the same
 * answer, failed lookups are counted per visitor, and nothing on these
 * responses may be cached, indexed or sent on as a referrer.
 *
 * Staff who may check tickets see a check-in box on the page, so a phone
 * camera that opens the link is enough at a small door.
 */
final class TicketPage implements Module
{
    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly TicketRepository $tickets,
        private readonly QrEncoder $qr,
        private readonly TemplateLoader $templates,
        private readonly Throttle $throttle,
        private readonly TicketPdf $pdf,
        private readonly AccessResolver $resolver,
        private readonly Gate $gate,
        private readonly ScanLimiter $limiter,
    ) {}

    public function register(): void
    {
        // Before the theme picks a template and before caching plugins that
        // start output buffering on template_redirect.
        $this->hooks->action('template_redirect', [$this, 'serve'], 0);
    }

    public function serve(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a ticket link is opened from an email or a camera, the token is the key.
        if (! isset($_GET[ScanInput::QUERY_ARG])) {
            return;
        }

        $raw = sanitize_text_field(wp_unslash((string) $_GET[ScanInput::QUERY_ARG]));
        $format = isset($_GET[TicketLinks::FORMAT]) ? sanitize_key(wp_unslash((string) $_GET[TicketLinks::FORMAT])) : '';
        // phpcs:enable

        // The flag page caching plugins read to skip a page.
        if (! defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- a shared constant of caching plugins.
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in rename(), per ticket.
        $holder = isset($_SERVER['REQUEST_METHOD'], $_POST[self::HOLDER]) && $_SERVER['REQUEST_METHOD'] === 'POST'
            ? sanitize_text_field(wp_unslash((string) $_POST[self::HOLDER]))
            : null;
        $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash((string) $_POST['_wpnonce'])) : '';
        $staff = isset($_SERVER['REQUEST_METHOD'], $_POST[self::STAFF]) && $_SERVER['REQUEST_METHOD'] === 'POST'
            ? sanitize_key(wp_unslash((string) $_POST[self::STAFF]))
            : '';
        // phpcs:enable

        $response = match (true) {
            $staff !== '' => $this->staff($raw, $staff, $nonce),
            $holder !== null => $this->rename($raw, $holder, $nonce),
            default => $this->respond($raw, $format),
        };

        nocache_headers();
        status_header($response->status);

        foreach (self::PRIVATE_HEADERS + $response->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the templates, binary for files.
        echo $response->body;
        exit;
    }

    /** Sent with every answer of a ticket link. */
    public const PRIVATE_HEADERS = [
        'Cache-Control' => 'private, no-store, max-age=0',
        'X-Robots-Tag' => 'noindex, nofollow',
        // The token is in the address: never pass it on to another site.
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
    ];

    private const STYLE = 'fluko-tickets-ticket';

    /** Field of the attendee name form on the ticket page. */
    public const HOLDER = 'fluko_tickets_holder';

    /** Field of the staff check-in form: check or undo. */
    public const STAFF = 'fluko_tickets_staff';

    /** Device name of check-ins made on the ticket page, for the scan log. */
    private const DEVICE = 'Ticket page';

    /**
     * Checks the ticket in, or takes the entry back, for staff who opened
     * the ticket link. The answer is the page itself with the result on it,
     * never a redirect with the result in the address, which anyone could
     * fake in a link.
     */
    public function staff(string $raw, string $action, string $nonce): Response
    {
        if ($this->throttle->blocked()) {
            return $this->notFound(429);
        }

        $ticket = $this->find($raw);

        if ($ticket === null) {
            $this->throttle->failed();

            return $this->notFound(404);
        }

        $access = $this->resolver->current();

        if ($access === null || wp_verify_nonce($nonce, self::STAFF . '_' . $ticket->id) === false || ! in_array($action, ['check', 'undo'], true)) {
            return new Response(303, '', ['Location' => TicketLinks::page($ticket)]);
        }

        if ($this->limiter->take($access) > 0) {
            return new Response(429, $this->page(TicketView::of($ticket), $access, null));
        }

        $outcome = $action === 'check'
            ? $this->gate->scan($access, $ticket->token, [], self::DEVICE)
            : $this->gate->undo($access, $ticket->id, self::DEVICE);
        $fresh = $this->tickets->findById($ticket->id) ?? $ticket;

        return new Response(200, $this->page(TicketView::of($fresh), $access, $outcome));
    }

    /**
     * Saves the attendee name from the ticket page, then sends the visitor
     * back to the page, so a reload does not post the form again.
     */
    public function rename(string $raw, string $name, string $nonce): Response
    {
        if ($this->throttle->blocked()) {
            return $this->notFound(429);
        }

        $ticket = $this->find($raw);

        if ($ticket === null) {
            $this->throttle->failed();

            return $this->notFound(404);
        }

        $url = TicketLinks::page($ticket);

        if (wp_verify_nonce($nonce, self::HOLDER . '_' . $ticket->id) !== false && $ticket->nameEditable()) {
            $this->tickets->rename($ticket->id, CustomerTickets::cleanName($name));
        }

        return new Response(303, '', ['Location' => $url]);
    }

    public function respond(string $raw, string $format = ''): Response
    {
        if ($this->throttle->blocked()) {
            return $this->notFound(429);
        }

        $ticket = $this->find($raw);

        if ($ticket === null) {
            $this->throttle->failed();

            return $this->notFound(404);
        }

        $view = TicketView::of($ticket);
        $void = $ticket->status === Status::Void;

        return match (true) {
            $format === TicketLinks::PNG && ! $void => new Response(200, PngQr::render($this->qr->encode($view->url)), ['Content-Type' => 'image/png']),
            $format === TicketLinks::ICS && ! $void && $view->event !== null => new Response(200, $this->ics($ticket, $view), [
                'Content-Type' => 'text/calendar; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="ticket-' . $view->code . '.ics"',
            ]),
            $format === TicketLinks::PDF && ! $void => new Response(200, $this->pdf->render([$view]), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="ticket-' . $view->code . '.pdf"',
            ]),
            $format === '' => new Response(200, $this->page($view, $this->resolver->current())),
            default => $this->notFound(404),
        };
    }

    private function find(string $raw): ?Ticket
    {
        $token = Crockford::normalize($raw);

        if ($token === null || strlen($token) !== TokenFactory::TOKEN_LENGTH) {
            return null;
        }

        $ticket = $this->tickets->findByToken($token);

        // The lookup goes by an indexed column; the compare in constant time
        // keeps a timing difference out of the answer as well.
        return $ticket !== null && hash_equals($ticket->token, $token) ? $ticket : null;
    }

    /**
     * @param Access|null  $access  Staff who may check tickets, null for the buyer.
     * @param Outcome|null $outcome What the staff action just did.
     */
    private function page(TicketView $view, ?Access $access = null, ?Outcome $outcome = null): string
    {
        $void = $view->ticket->status === Status::Void;
        $staff = null;

        if ($access !== null) {
            // Without an action yet, the box says what a scan would answer.
            $shown = $outcome ?? $this->gate->inspect($access, $view->ticket->token);
            $last = $shown->result === Result::AlreadyUsed ? $this->gate->lastEntry($view->ticket->id) : null;
            $staff = [
                'report' => ScanReport::of($shown, $last),
                'done' => $outcome !== null,
                'can_check' => $shown->result === Result::Ok && $outcome === null,
                'can_undo' => $outcome !== null && $outcome->result === Result::Ok,
                'field' => self::STAFF,
                'nonce' => wp_create_nonce(self::STAFF . '_' . $view->ticket->id),
                'scanner' => ScannerPage::url(),
            ];
        }

        return $this->templates->render('ticket-page', [
            'view' => $view,
            'qr' => $void ? '' : SvgQr::render($this->qr->encode($view->url), $view->code),
            'style' => $this->style(),
            'shop' => get_bloginfo('name'),
            'brand' => Brand::page(),
            'pdf_url' => $void ? '' : TicketLinks::file($view->ticket, TicketLinks::PDF),
            'ics_url' => $void || $view->event === null ? '' : TicketLinks::file($view->ticket, TicketLinks::ICS),
            'name_field' => $view->ticket->nameEditable() ? self::HOLDER : '',
            'name_nonce' => $view->ticket->nameEditable() ? wp_create_nonce(self::HOLDER . '_' . $view->ticket->id) : '',
            'staff' => $staff,
        ]);
    }

    private function notFound(int $status): Response
    {
        return new Response($status, $this->templates->render('ticket-missing', [
            'style' => $this->style(),
            'shop' => get_bloginfo('name'),
            'home' => home_url('/'),
        ]));
    }

    private function ics(Ticket $ticket, TicketView $view): string
    {
        [$start, $end] = $view->event ?? [$ticket->createdAt, $ticket->createdAt];

        return Ics::event(
            'fluko-ticket-' . $ticket->id . '@' . (string) wp_parse_url(home_url(), PHP_URL_HOST),
            $view->name,
            $start,
            $end,
            $view->venue,
            $view->url,
            $ticket->createdAt,
        );
    }

    /**
     * The page is a document of its own, without the theme, so it prints
     * only its own stylesheet through the WordPress style queue.
     */
    private function style(): string
    {
        $file = $this->info->dir() . 'assets/dist/ticket.asset.php';
        $asset = is_readable($file) ? require $file : ['version' => $this->info->version];

        wp_register_style(self::STYLE, $this->info->url() . 'assets/dist/ticket.css', [], $asset['version']);

        return self::STYLE;
    }
}
