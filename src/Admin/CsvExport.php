<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TokenFactory;
use Fluko\Tickets\Infrastructure\Storage\ScanRepository;
use Fluko\Tickets\Infrastructure\Storage\StaffKeyRepository;
use Fluko\Tickets\Infrastructure\Storage\TicketFilter;
use Fluko\Tickets\Infrastructure\Storage\TicketRepository;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * CSV files of the admin screens: the ticket list as filtered, the attendee
 * list of a product and its check-in log. Rows are read in batches and
 * written straight to the response, so a large event fits.
 */
final class CsvExport implements Module
{
    public const ACTION = 'fluko_tickets_csv';
    public const TICKETS = 'tickets';
    public const ATTENDEES = 'attendees';
    public const CHECKINS = 'checkins';

    /** @var array<int, string> */
    private array $people = [];

    /** @var array<int, string> */
    private array $keyLabels = [];

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly TicketRepository $tickets,
        private readonly ScanRepository $scans,
        private readonly StaffKeyRepository $keys,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::ACTION, [$this, 'handle'], 10, 0);
    }

    /**
     * The download link for a kind of file with its filter.
     *
     * @param array<string, string> $args
     */
    public static function url(string $kind, array $args = []): string
    {
        return wp_nonce_url(add_query_arg(['action' => self::ACTION, 'kind' => $kind] + $args, admin_url('admin-post.php')), self::ACTION);
    }

    public function handle(): void
    {
        check_admin_referer(self::ACTION);

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to export tickets.', 'fluko-qr-tickets-for-woocommerce'), '', ['response' => 403]);
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
        $kind = isset($_GET['kind']) ? sanitize_key(wp_unslash($_GET['kind'])) : '';
        $args = map_deep(wp_unslash($_GET), 'sanitize_text_field');
        // phpcs:enable

        if (! in_array($kind, [self::TICKETS, self::ATTENDEES, self::CHECKINS], true)) {
            wp_die(esc_html__('Unknown export.', 'fluko-qr-tickets-for-woocommerce'), '', ['response' => 400]);
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $this->filename($kind, absint($args['product'] ?? 0)) . '"');
        header('X-Content-Type-Options: nosniff');

        // phpcs:disable WordPress.WP.AlternativeFunctions -- a CSV stream to the response, not a file on disk.
        $out = fopen('php://output', 'w');

        if ($out === false) {
            exit;
        }

        // The byte order mark makes spreadsheet programs read UTF-8 names right.
        fwrite($out, "\xEF\xBB\xBF");

        foreach ($this->rows($kind, is_array($args) ? $args : []) as $row) {
            fputcsv($out, $row, ',', '"', '');
        }

        fclose($out);
        // phpcs:enable
        exit;
    }

    /**
     * Header row first, then one row per ticket or scan.
     *
     * @param array<string, mixed> $args
     *
     * @return \Generator<int, list<string>>
     */
    public function rows(string $kind, array $args): \Generator
    {
        if ($kind === self::CHECKINS) {
            yield from $this->checkins(absint($args['product'] ?? 0));

            return;
        }

        $filter = $kind === self::ATTENDEES
            ? new TicketFilter('', absint($args['product'] ?? 0))
            : TicketFilter::fromArgs($args, wp_timezone());

        yield array_map([self::class, 'cell'], [
            __('Ticket number', 'fluko-qr-tickets-for-woocommerce'),
            __('Status', 'fluko-qr-tickets-for-woocommerce'),
            __('Void reason', 'fluko-qr-tickets-for-woocommerce'),
            __('Item', 'fluko-qr-tickets-for-woocommerce'),
            __('Ticket type', 'fluko-qr-tickets-for-woocommerce'),
            __('Order', 'fluko-qr-tickets-for-woocommerce'),
            __('Attendee', 'fluko-qr-tickets-for-woocommerce'),
            __('Email', 'fluko-qr-tickets-for-woocommerce'),
            __('Entries left', 'fluko-qr-tickets-for-woocommerce'),
            __('Entries in total', 'fluko-qr-tickets-for-woocommerce'),
            __('Valid from', 'fluko-qr-tickets-for-woocommerce'),
            __('Valid until', 'fluko-qr-tickets-for-woocommerce'),
            __('Issued', 'fluko-qr-tickets-for-woocommerce'),
            __('Last entry', 'fluko-qr-tickets-for-woocommerce'),
        ]);

        $batch = [];

        foreach ($this->tickets->each($filter) as $ticket) {
            // The attendee list is the people who may come: void tickets are left out.
            if ($kind === self::ATTENDEES && $ticket->status === Status::Void) {
                continue;
            }

            $batch[] = $ticket;

            if (count($batch) === 500) {
                yield from $this->ticketRows($batch);
                $batch = [];
            }
        }

        yield from $this->ticketRows($batch);
    }

    /**
     * Neutralises cells a spreadsheet would run as a formula.
     */
    public static function cell(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'" . $value : $value;
    }

    /**
     * @param list<Ticket> $tickets
     *
     * @return \Generator<int, list<string>>
     */
    private function ticketRows(array $tickets): \Generator
    {
        $last = $this->scans->lastEntries(array_map(static fn(Ticket $t): int => $t->id, $tickets));

        foreach ($tickets as $ticket) {
            yield array_map([self::class, 'cell'], [
                TokenFactory::formatCode($ticket->code),
                Labels::status($ticket->status)[1],
                $ticket->voidReason !== null ? Labels::voidReason($ticket->voidReason) : '',
                (string) ($ticket->snapshot['name'] ?? ''),
                Labels::mode($ticket->mode),
                (string) $ticket->orderId,
                $ticket->holderName,
                $ticket->isForgotten() ? '' : $ticket->holderEmail,
                (string) $ticket->usesLeft,
                (string) $ticket->usesTotal,
                self::time($ticket->validFrom),
                self::time($ticket->validTo),
                self::time($ticket->createdAt),
                self::time($last[$ticket->id] ?? null),
            ]);
        }
    }

    /**
     * @return \Generator<int, list<string>>
     */
    private function checkins(int $product): \Generator
    {
        yield array_map([self::class, 'cell'], [
            __('Time', 'fluko-qr-tickets-for-woocommerce'),
            __('Ticket number', 'fluko-qr-tickets-for-woocommerce'),
            __('Attendee', 'fluko-qr-tickets-for-woocommerce'),
            __('Result', 'fluko-qr-tickets-for-woocommerce'),
            __('Taken back', 'fluko-qr-tickets-for-woocommerce'),
            __('Checked by', 'fluko-qr-tickets-for-woocommerce'),
            __('Device', 'fluko-qr-tickets-for-woocommerce'),
        ]);

        if ($product === 0) {
            return;
        }

        foreach ($this->scans->eachForProduct($product) as $scan) {
            yield array_map([self::class, 'cell'], [
                self::time($scan['created_at']),
                TokenFactory::formatCode($scan['code']),
                $scan['holder_name'],
                Labels::result($scan['result']),
                self::time($scan['undone_at']),
                $this->who($scan['user_id'], $scan['key_id']),
                $scan['device'],
            ]);
        }
    }

    /**
     * The person or the staff link behind a scan.
     */
    public function who(int $userId, int $keyId): string
    {
        if ($keyId > 0) {
            if (! isset($this->keyLabels[$keyId])) {
                $key = $this->keys->find($keyId);
                /* translators: %d: staff link ID. */
                $this->keyLabels[$keyId] = $key !== null ? $key->label : sprintf(__('Staff link #%d', 'fluko-qr-tickets-for-woocommerce'), $keyId);
            }

            return $this->keyLabels[$keyId];
        }

        if ($userId > 0) {
            if (! isset($this->people[$userId])) {
                $user = get_userdata($userId);
                /* translators: %d: user ID. */
                $this->people[$userId] = $user instanceof \WP_User ? $user->display_name : sprintf(__('User #%d', 'fluko-qr-tickets-for-woocommerce'), $userId);
            }

            return $this->people[$userId];
        }

        return '';
    }

    private function filename(string $kind, int $product): string
    {
        $stamp = wp_date('Y-m-d-Hi') ?: gmdate('Y-m-d-Hi');

        return sanitize_file_name('tickets-' . $kind . ($product > 0 ? '-' . $product : '') . '-' . $stamp . '.csv');
    }

    private static function time(?\DateTimeImmutable $time): string
    {
        return $time !== null ? (wp_date('Y-m-d H:i', $time->getTimestamp()) ?: '') : '';
    }
}
