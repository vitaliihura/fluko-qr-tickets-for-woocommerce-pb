<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Storage;

use Fluko\Tickets\Domain\CheckIn\TicketStore;
use Fluko\Tickets\Domain\Ticket\Mode;
use Fluko\Tickets\Domain\Ticket\Status;
use Fluko\Tickets\Domain\Ticket\Ticket;
use Fluko\Tickets\Domain\Ticket\TicketDraft;
use Fluko\Tickets\Domain\Ticket\TokenFactory;
use Fluko\Tickets\Domain\Ticket\VoidReason;

defined('ABSPATH') || exit;

// Every query here reads or changes the ticket table itself. Results are not
// cached on purpose: a stale ticket at the entrance would admit it twice.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Tickets in their own table.
 */
final class TicketRepository implements TicketStore
{
    /** New token and code pairs tried when the random ones are taken. */
    private const ATTEMPTS = 3;

    public function __construct(private readonly TokenFactory $tokens) {}

    /**
     * Issues the ticket of one unit, or returns the one issued before: the
     * unique key on the order line and unit makes a repeated call, from a
     * retried payment notice or two hooks of the same order, harmless.
     *
     * @throws StorageError When the database refuses the row.
     */
    public function issue(TicketDraft $draft): Ticket
    {
        global $wpdb;

        $now = Tables::utc(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $snapshot = wp_json_encode($draft->snapshot);

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $inserted = $wpdb->query($wpdb->prepare(
                'INSERT IGNORE INTO %i (token, code, order_id, order_item_id, unit, product_id, variation_id, mode, valid_from, valid_to, uses_total, uses_left, status, holder_name, holder_email, snapshot, created_at, updated_at)'
                // prepare() has no NULL: an empty string stands for no limit.
                . " VALUES (%s, %s, %d, %d, %d, %d, %d, %s, NULLIF(%s, ''), NULLIF(%s, ''), %d, %d, %s, %s, %s, %s, %s, %s)",
                Tables::tickets(),
                $this->tokens->token(),
                $this->tokens->code(),
                $draft->orderId,
                $draft->orderItemId,
                $draft->unit,
                $draft->productId,
                $draft->variationId,
                $draft->mode->value,
                (string) Tables::utc($draft->validFrom),
                (string) Tables::utc($draft->validTo),
                $draft->uses,
                $draft->uses,
                Status::Valid->value,
                mb_substr($draft->holderName, 0, 200),
                mb_substr($draft->holderEmail, 0, 200),
                $snapshot === false ? '{}' : $snapshot,
                $now,
                $now,
            ));

            // INSERT IGNORE skips a duplicate key, but a missing table or a
            // lock wait timeout still fail: that is not a duplicate.
            if ($inserted === false) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- goes to the plugin log, never to a page.
                throw new StorageError('Could not write the ticket: ' . $wpdb->last_error);
            }

            if ($inserted === 1) {
                $ticket = $this->findById((int) $wpdb->insert_id);

                if ($ticket !== null) {
                    return $ticket;
                }
            }

            $existing = $this->findByOrderUnit($draft->orderItemId, $draft->unit);

            if ($existing !== null) {
                return $existing;
            }

            // Neither inserted nor issued before: the random token or code
            // collided with another ticket. Draw again.
        }

        throw new StorageError('Could not draw a free ticket token.');
    }

    public function findById(int $id): ?Ticket
    {
        global $wpdb;

        return self::row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Tables::tickets(), $id));
    }

    public function findByToken(string $token): ?Ticket
    {
        global $wpdb;

        return self::row($wpdb->prepare('SELECT * FROM %i WHERE token = %s', Tables::tickets(), $token));
    }

    public function findByCode(string $code): ?Ticket
    {
        global $wpdb;

        return self::row($wpdb->prepare('SELECT * FROM %i WHERE code = %s', Tables::tickets(), $code));
    }

    public function findByOrderUnit(int $orderItemId, int $unit): ?Ticket
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE order_item_id = %d AND unit = %d', Tables::tickets(), $orderItemId, $unit), ARRAY_A);

        return is_array($row) ? self::hydrate($row) : null;
    }

    /**
     * @return list<Ticket>
     */
    public function forOrder(int $orderId): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE order_id = %d ORDER BY order_item_id, unit', Tables::tickets(), $orderId), ARRAY_A);

        return array_values(array_map(self::hydrate(...), is_array($rows) ? $rows : []));
    }

    public function claimUse(int $id): bool
    {
        global $wpdb;

        // MySQL and MariaDB apply the assignments left to right: status has to
        // be set while uses_left still holds the value before the decrement.
        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = IF(uses_left = 1, %s, status), uses_left = uses_left - 1, updated_at = %s WHERE id = %d AND status = %s AND uses_left > 0",
            Tables::tickets(),
            Status::Used->value,
            self::now(),
            $id,
            Status::Valid->value,
        ));

        return $changed === 1;
    }

    public function releaseUse(int $id): bool
    {
        global $wpdb;

        $changed = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET uses_left = uses_left + 1, status = %s, updated_at = %s WHERE id = %d AND status <> %s AND uses_left < uses_total',
            Tables::tickets(),
            Status::Valid->value,
            self::now(),
            $id,
            Status::Void->value,
        ));

        return $changed === 1;
    }

    /**
     * Voids a ticket that is not void yet. False when it already was.
     */
    /**
     * Sets the name of the attendee while the ticket is valid and not used
     * yet: after the first entry the name at the door must stay the one
     * that was checked.
     */
    public function rename(int $id, string $name): bool
    {
        global $wpdb;

        $changed = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET holder_name = %s, updated_at = %s WHERE id = %d AND status = %s AND uses_left = uses_total AND holder_name <> %s',
            Tables::tickets(),
            $name,
            self::now(),
            $id,
            Status::Valid->value,
            $name,
        ));

        return $changed === 1;
    }

    /**
     * Tickets of several orders at once, newest order first.
     *
     * @param list<int> $orderIds
     * @return list<Ticket>
     */
    public function forOrders(array $orderIds): array
    {
        global $wpdb;

        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds))));

        if ($orderIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($orderIds), '%d'));

        // One %d placeholder per order id, built above.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE order_id IN ({$placeholders}) ORDER BY order_id DESC, order_item_id, unit",
                Tables::tickets(),
                ...$orderIds,
            ),
            ARRAY_A,
        );
        // phpcs:enable

        return array_values(array_map(self::hydrate(...), is_array($rows) ? $rows : []));
    }

    /**
     * Tickets in force and how many of them came at least once, for the
     * products a scanner checks; all products when the list is empty.
     *
     * @param list<int> $products
     *
     * @return array{sold: int, arrived: int}
     */
    public function attendance(array $products): array
    {
        global $wpdb;

        $products = array_values(array_unique(array_filter(array_map('intval', $products))));
        $where = '';
        $args = [Tables::tickets(), Status::Void->value];

        if ($products !== []) {
            $placeholders = implode(',', array_fill(0, count($products), '%d'));
            $where = " AND (product_id IN ({$placeholders}) OR variation_id IN ({$placeholders}))";
            $args = [...$args, ...$products, ...$products];
        }

        // One %d placeholder per product id, built above.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT COUNT(*) AS sold, COALESCE(SUM(uses_left < uses_total), 0) AS arrived FROM %i WHERE status <> %s{$where}", ...$args),
            ARRAY_A,
        );
        // phpcs:enable

        return ['sold' => (int) ($row['sold'] ?? 0), 'arrived' => (int) ($row['arrived'] ?? 0)];
    }

    /**
     * Products that have tickets in force, with the item name of their
     * latest ticket, the newest products first.
     *
     * @return array<int, string> Names keyed by product id.
     */
    public function products(int $limit = 200): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT product_id, MAX(id) AS latest FROM %i WHERE status <> %s GROUP BY product_id ORDER BY product_id DESC LIMIT %d',
            Tables::tickets(),
            Status::Void->value,
            max(1, min($limit, 1000)),
        ), ARRAY_A);
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $ticket = $this->findById((int) $row['latest']);
            $out[(int) $row['product_id']] = $ticket !== null ? (string) ($ticket->snapshot['name'] ?? '') : '';
        }

        return $out;
    }

    /**
     * One page of the ticket list, the newest first.
     *
     * @return list<Ticket>
     */
    public function search(TicketFilter $filter, int $limit, int $offset = 0): array
    {
        global $wpdb;

        [$where, $values] = $filter->where();

        // The WHERE part comes from TicketFilter with a placeholder per value.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM %i WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", Tables::tickets(), ...[...$values, max(1, min($limit, 1000)), max(0, $offset)]),
            ARRAY_A,
        );
        // phpcs:enable

        return array_values(array_map(self::hydrate(...), is_array($rows) ? $rows : []));
    }

    /**
     * Tickets the filter finds, counted up to the cap: past it the pager
     * says "more than" and a narrower filter helps.
     */
    public function count(TicketFilter $filter, int $cap = 10000): int
    {
        global $wpdb;

        [$where, $values] = $filter->where();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $count = $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM (SELECT id FROM %i WHERE {$where} LIMIT %d) AS found", Tables::tickets(), ...[...$values, max(1, $cap)]),
        );
        // phpcs:enable

        return (int) $count;
    }

    /**
     * Every ticket the filter finds, in batches, for the CSV export: a
     * large event does not have to fit in memory at once.
     *
     * @return \Generator<int, Ticket>
     */
    public function each(TicketFilter $filter, int $batch = 500): \Generator
    {
        global $wpdb;

        [$where, $values] = $filter->where();
        $after = 0;

        do {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $rows = $wpdb->get_results(
                $wpdb->prepare("SELECT * FROM %i WHERE {$where} AND id > %d ORDER BY id LIMIT %d", Tables::tickets(), ...[...$values, $after, $batch]),
                ARRAY_A,
            );
            // phpcs:enable
            $rows = is_array($rows) ? $rows : [];

            foreach ($rows as $row) {
                $ticket = self::hydrate($row);
                $after = $ticket->id;

                yield $ticket;
            }
        } while (count($rows) === $batch);
    }

    /**
     * Sold and arrived per product, counting tickets in force; the newest
     * products first.
     *
     * @return list<array{product: int, sold: int, arrived: int, latest: int}>
     */
    public function attendanceByProduct(int $limit = 200): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT product_id, COUNT(*) AS sold, COALESCE(SUM(uses_left < uses_total), 0) AS arrived, MAX(id) AS latest FROM %i WHERE status <> %s GROUP BY product_id ORDER BY latest DESC LIMIT %d',
            Tables::tickets(),
            Status::Void->value,
            max(1, min($limit, 1000)),
        ), ARRAY_A);
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[] = ['product' => (int) $row['product_id'], 'sold' => (int) $row['sold'], 'arrived' => (int) $row['arrived'], 'latest' => (int) $row['latest']];
        }

        return $out;
    }

    /**
     * Tickets issued to an email address, oldest first, for the privacy
     * export and erasure.
     *
     * @return list<Ticket>
     */
    public function forEmail(string $email, int $limit, int $offset = 0): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE holder_email = %s ORDER BY id LIMIT %d OFFSET %d',
            Tables::tickets(),
            $email,
            max(1, min($limit, 1000)),
            max(0, $offset),
        ), ARRAY_A);

        return array_values(array_map(self::hydrate(...), is_array($rows) ? $rows : []));
    }

    /**
     * Removes the attendee name and email from the tickets. The ticket, its
     * number and its check-ins stay, so the entrance and the reports still
     * add up.
     *
     * @param list<int> $ids
     *
     * @return int Tickets changed.
     */
    public function forget(array $ids): int
    {
        global $wpdb;

        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));

        if ($ids === []) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        // phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are built above.
        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET holder_name = '', holder_email = %s, updated_at = %s WHERE id IN ({$placeholders}) AND holder_email <> %s",
            Tables::tickets(),
            Ticket::FORGOTTEN_EMAIL,
            self::now(),
            ...[...$ids, Ticket::FORGOTTEN_EMAIL],
        ));
        // phpcs:enable

        return is_int($changed) ? $changed : 0;
    }

    /**
     * Removes the attendee data of tickets that stopped working before the
     * given moment. Tickets without an end keep it until their order data
     * is removed.
     *
     * @return int Tickets changed, at most the batch size.
     */
    public function forgetEndedBefore(\DateTimeImmutable $before, int $batch = 500): int
    {
        global $wpdb;

        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET holder_name = '', holder_email = %s, updated_at = %s WHERE valid_to IS NOT NULL AND valid_to < %s AND holder_email <> %s ORDER BY id LIMIT %d",
            Tables::tickets(),
            Ticket::FORGOTTEN_EMAIL,
            self::now(),
            Tables::utc($before),
            Ticket::FORGOTTEN_EMAIL,
            max(1, min($batch, 5000)),
        ));

        return is_int($changed) ? $changed : 0;
    }

    public function total(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', Tables::tickets()));
    }

    public function void(int $id, VoidReason $reason): bool
    {
        global $wpdb;

        $changed = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET status = %s, void_reason = %s, updated_at = %s WHERE id = %d AND status <> %s',
            Tables::tickets(),
            Status::Void->value,
            $reason->value,
            self::now(),
            $id,
            Status::Void->value,
        ));

        return $changed === 1;
    }

    /**
     * Brings back a ticket voided for the given reason, as used when no entry
     * is left and as valid otherwise. Tickets voided for another reason stay
     * void: an order paid again must not revive a refunded ticket.
     */
    public function restore(int $id, VoidReason $reason): bool
    {
        global $wpdb;

        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = IF(uses_left = 0, %s, %s), void_reason = '', updated_at = %s WHERE id = %d AND status = %s AND void_reason = %s",
            Tables::tickets(),
            Status::Used->value,
            Status::Valid->value,
            self::now(),
            $id,
            Status::Void->value,
            $reason->value,
        ));

        return $changed === 1;
    }

    /**
     * @param string|null $sql A statement prepared by the caller.
     */
    private static function row(?string $sql): ?Ticket
    {
        global $wpdb;

        if ($sql === null || $sql === '') {
            return null;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared by the caller.
        $row = $wpdb->get_row($sql, ARRAY_A);

        return is_array($row) ? self::hydrate($row) : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Ticket
    {
        $snapshot = json_decode((string) ($row['snapshot'] ?? ''), true);
        $reason = (string) ($row['void_reason'] ?? '');

        return new Ticket(
            id: (int) $row['id'],
            token: (string) $row['token'],
            code: (string) $row['code'],
            orderId: (int) $row['order_id'],
            orderItemId: (int) $row['order_item_id'],
            unit: (int) $row['unit'],
            productId: (int) $row['product_id'],
            variationId: (int) $row['variation_id'],
            mode: Mode::tryFrom((string) $row['mode']) ?? Mode::Event,
            validFrom: Tables::time($row['valid_from'] ?? null),
            validTo: Tables::time($row['valid_to'] ?? null),
            usesTotal: (int) $row['uses_total'],
            usesLeft: (int) $row['uses_left'],
            // An unknown status is treated as void: refusing entry is the
            // safe side of a damaged row.
            status: Status::tryFrom((string) $row['status']) ?? Status::Void,
            voidReason: $reason === '' ? null : VoidReason::tryFrom($reason),
            holderName: (string) $row['holder_name'],
            holderEmail: (string) $row['holder_email'],
            snapshot: is_array($snapshot) ? $snapshot : [],
            createdAt: Tables::time($row['created_at'] ?? null) ?? new \DateTimeImmutable('@0'),
            updatedAt: Tables::time($row['updated_at'] ?? null) ?? new \DateTimeImmutable('@0'),
        );
    }

    private static function now(): string
    {
        return (string) Tables::utc(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }
}
