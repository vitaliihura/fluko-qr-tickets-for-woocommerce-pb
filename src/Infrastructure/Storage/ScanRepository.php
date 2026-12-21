<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Storage;

use Fluko\Tickets\Domain\CheckIn\Actor;
use Fluko\Tickets\Domain\CheckIn\Result;
use Fluko\Tickets\Domain\CheckIn\ScanLog;

defined('ABSPATH') || exit;

// The scan log is written at the entrance and read right after; a cached
// read would hide the scan that was just made.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Every scan attempt in its own table.
 */
final class ScanRepository implements ScanLog
{
    /**
     * @throws StorageError When the database refuses the row.
     */
    public function record(?int $ticketId, Result $result, Actor $actor, \DateTimeImmutable $at): int
    {
        global $wpdb;

        $written = $wpdb->insert(
            Tables::scans(),
            [
                'ticket_id' => $ticketId ?? 0,
                'result' => $result->value,
                'user_id' => $actor->userId,
                'key_id' => $actor->keyId,
                'device' => mb_substr($actor->device, 0, 64),
                'created_at' => Tables::utc($at),
            ],
            ['%d', '%s', '%d', '%d', '%s', '%s'],
        );

        if ($written === false) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- goes to the plugin log, never to a page.
            throw new StorageError('Could not write the scan: ' . $wpdb->last_error);
        }

        return (int) $wpdb->insert_id;
    }

    public function lastUndoable(int $ticketId): ?int
    {
        global $wpdb;

        $id = $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM %i WHERE ticket_id = %d AND result = %s AND undone_at IS NULL ORDER BY id DESC LIMIT 1',
            Tables::scans(),
            $ticketId,
            Result::Ok->value,
        ));

        return $id === null ? null : (int) $id;
    }

    public function markUndone(int $scanId, \DateTimeImmutable $at): bool
    {
        global $wpdb;

        $changed = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET undone_at = %s WHERE id = %d AND undone_at IS NULL',
            Tables::scans(),
            Tables::utc($at),
            $scanId,
        ));

        return $changed === 1;
    }

    /**
     * Scans of one ticket, the latest first.
     *
     * @return list<array{id: int, result: Result, user_id: int, key_id: int, device: string, undone_at: ?\DateTimeImmutable, created_at: ?\DateTimeImmutable}>
     */
    public function forTicket(int $ticketId, int $limit = 100): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE ticket_id = %d ORDER BY id DESC LIMIT %d',
            Tables::scans(),
            $ticketId,
            max(1, min($limit, 1000)),
        ), ARRAY_A);

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $result = Result::tryFrom((string) $row['result']);

            if ($result === null) {
                continue;
            }

            $out[] = [
                'id' => (int) $row['id'],
                'result' => $result,
                'user_id' => (int) $row['user_id'],
                'key_id' => (int) $row['key_id'],
                'device' => (string) $row['device'],
                'undone_at' => Tables::time($row['undone_at']),
                'created_at' => Tables::time($row['created_at']),
            ];
        }

        return $out;
    }

    /**
     * The last entry that still counts for each ticket: admitted scans that
     * were not taken back.
     *
     * @param list<int> $ticketIds
     *
     * @return array<int, \DateTimeImmutable> Keyed by ticket id.
     */
    public function lastEntries(array $ticketIds): array
    {
        global $wpdb;

        $ticketIds = array_values(array_unique(array_filter(array_map('intval', $ticketIds))));

        if ($ticketIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ticketIds), '%d'));

        // One %d placeholder per ticket id, built above.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ticket_id, MAX(created_at) AS last_at FROM %i WHERE result = %s AND undone_at IS NULL AND ticket_id IN ({$placeholders}) GROUP BY ticket_id",
            Tables::scans(),
            Result::Ok->value,
            ...$ticketIds,
        ), ARRAY_A);
        // phpcs:enable
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $time = Tables::time($row['last_at']);

            if ($time !== null) {
                $out[(int) $row['ticket_id']] = $time;
            }
        }

        return $out;
    }

    /**
     * Every scan of the tickets of one product, oldest first, in batches,
     * with the number and name of the ticket.
     *
     * @return \Generator<int, array{id: int, result: Result, user_id: int, key_id: int, device: string, undone_at: ?\DateTimeImmutable, created_at: ?\DateTimeImmutable, code: string, holder_name: string}>
     */
    public function eachForProduct(int $product, int $batch = 500): \Generator
    {
        global $wpdb;

        $after = 0;

        do {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT s.*, t.code, t.holder_name FROM %i s INNER JOIN %i t ON t.id = s.ticket_id WHERE (t.product_id = %d OR t.variation_id = %d) AND s.id > %d ORDER BY s.id LIMIT %d',
                Tables::scans(),
                Tables::tickets(),
                $product,
                $product,
                $after,
                $batch,
            ), ARRAY_A);
            $rows = is_array($rows) ? $rows : [];

            foreach ($rows as $row) {
                $after = (int) $row['id'];
                $result = Result::tryFrom((string) $row['result']);

                if ($result === null) {
                    continue;
                }

                yield [
                    'id' => (int) $row['id'],
                    'result' => $result,
                    'user_id' => (int) $row['user_id'],
                    'key_id' => (int) $row['key_id'],
                    'device' => (string) $row['device'],
                    'undone_at' => Tables::time($row['undone_at']),
                    'created_at' => Tables::time($row['created_at']),
                    'code' => (string) $row['code'],
                    'holder_name' => (string) $row['holder_name'],
                ];
            }
        } while (count($rows) === $batch);
    }

    /**
     * Whether anyone was ever let in, for the first steps on the tickets
     * screen.
     */
    public function anyAdmitted(): bool
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE result = %s LIMIT 1', Tables::scans(), Result::Ok->value)) !== null;
    }
}
