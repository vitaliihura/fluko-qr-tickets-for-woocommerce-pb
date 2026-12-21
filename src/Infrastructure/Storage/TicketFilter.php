<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Storage;

use Fluko\Tickets\Domain\Ticket\ScanInput;
use Fluko\Tickets\Domain\Ticket\Status;

defined('ABSPATH') || exit;

/**
 * What the ticket list shows: a search by number, link, name, email or
 * order, a product, a status and the days the tickets were issued on.
 */
final class TicketFilter
{
    public const MAX_SEARCH = 200;

    /**
     * @param \DateTimeImmutable|null $from First moment of the first day, inclusive.
     * @param \DateTimeImmutable|null $to   First moment after the last day, exclusive.
     */
    public function __construct(
        public readonly string $search = '',
        public readonly int $product = 0,
        public readonly ?Status $status = null,
        public readonly ?\DateTimeImmutable $from = null,
        public readonly ?\DateTimeImmutable $to = null,
    ) {}

    /**
     * Reads the filter from request arguments. Days are taken in the time
     * zone of the shop, as the manager sees them on the screen.
     *
     * @param array<string, mixed> $args
     */
    public static function fromArgs(array $args, \DateTimeZone $zone): self
    {
        $text = static fn(string $key): string => isset($args[$key]) && is_scalar($args[$key]) ? trim(sanitize_text_field((string) $args[$key])) : '';
        $day = static function (string $value, string $shift) use ($zone): ?\DateTimeImmutable {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);

            return $date === false || $date->format('Y-m-d') !== $value ? null : $date->modify($shift);
        };

        $from = $day($text('from'), '+0 day');
        $to = $day($text('to'), '+1 day');

        if ($from !== null && $to !== null && $to <= $from) {
            $to = null;
        }

        return new self(
            mb_substr($text('s'), 0, self::MAX_SEARCH),
            absint($args['product'] ?? 0),
            Status::tryFrom($text('status')),
            $from,
            $to,
        );
    }

    /**
     * The same filter as request arguments, for links and the export.
     *
     * @return array<string, string>
     */
    public function args(\DateTimeZone $zone): array
    {
        return array_filter([
            's' => $this->search,
            'product' => $this->product > 0 ? (string) $this->product : '',
            'status' => $this->status !== null ? $this->status->value : '',
            'from' => $this->from !== null ? $this->from->setTimezone($zone)->format('Y-m-d') : '',
            'to' => $this->to !== null ? $this->to->setTimezone($zone)->modify('-1 day')->format('Y-m-d') : '',
        ], static fn(string $value): bool => $value !== '');
    }

    public function isEmpty(): bool
    {
        return $this->search === '' && $this->product === 0 && $this->status === null && $this->from === null && $this->to === null;
    }

    /**
     * The WHERE part with its values, for the ticket table.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    public function where(): array
    {
        global $wpdb;

        $parts = ['1 = 1'];
        $values = [];

        if ($this->search !== '') {
            $scan = ScanInput::parse($this->search);
            $like = '%' . $wpdb->esc_like($this->search) . '%';
            $any = ['holder_name LIKE %s', 'holder_email LIKE %s'];
            $values[] = $like;
            $values[] = $like;

            if ($scan?->code !== null) {
                $any[] = 'code = %s';
                $values[] = $scan->code;
            }

            if ($scan?->token !== null) {
                $any[] = 'token = %s';
                $values[] = $scan->token;
            }

            // An order number with or without the hash sign.
            $order = ltrim($this->search, '#');

            if (ctype_digit($order) && strlen($order) < 20) {
                $any[] = 'order_id = %d';
                $values[] = (int) $order;
            }

            $parts[] = '(' . implode(' OR ', $any) . ')';
        }

        if ($this->product > 0) {
            $parts[] = '(product_id = %d OR variation_id = %d)';
            $values[] = $this->product;
            $values[] = $this->product;
        }

        if ($this->status !== null) {
            $parts[] = 'status = %s';
            $values[] = $this->status->value;
        }

        if ($this->from !== null) {
            $parts[] = 'created_at >= %s';
            $values[] = (string) Tables::utc($this->from);
        }

        if ($this->to !== null) {
            $parts[] = 'created_at < %s';
            $values[] = (string) Tables::utc($this->to);
        }

        return [implode(' AND ', $parts), $values];
    }
}
