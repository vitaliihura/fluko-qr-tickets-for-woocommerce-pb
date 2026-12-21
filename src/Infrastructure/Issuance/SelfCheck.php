<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Issuance;

use Fluko\Tickets\Infrastructure\Storage\Tables;
use Fluko\Tickets\Kernel\DailyCron;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Log\Logger;
use Fluko\Tickets\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Once a day looks for orders whose tickets drifted from the order, such as
 * a paid order without tickets after a status set straight in the database
 * or by code that skipped the hooks, and puts them right. The last result
 * feeds the Site Health test.
 */
final class SelfCheck implements Module
{
    public const OPTION = 'fluko_tickets_self_check';
    private const DAYS = 30;
    private const BATCH = 100;
    private const MAX_ORDERS = 1000;
    private const KEEP_IDS = 20;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly TicketSync $sync,
        private readonly Logger $logger,
    ) {}

    public function register(): void
    {
        $this->hooks->action(DailyCron::HOOK, [$this, 'run'], 20, 0);
    }

    /**
     * @return array{at: int, checked: int, repaired: list<int>}
     */
    public function run(): array
    {
        $repaired = [];
        $checked = 0;

        foreach ($this->candidates() as $orderId) {
            $order = wc_get_order($orderId);

            if (! $order instanceof \WC_Order) {
                continue;
            }

            $checked++;

            if ($this->sync->steps($order) !== [] && $this->sync->sync($order)->changed()) {
                $repaired[] = $orderId;
            }
        }

        if ($repaired !== []) {
            $this->logger->warning('The daily check put the tickets of orders right.', [
                'orders' => array_slice($repaired, 0, self::KEEP_IDS),
                'count' => count($repaired),
            ]);
        }

        $result = ['at' => time(), 'checked' => $checked, 'repaired' => array_slice($repaired, 0, self::KEEP_IDS), 'count' => count($repaired)];
        update_option(self::OPTION, $result, false);

        return ['at' => $result['at'], 'checked' => $checked, 'repaired' => $repaired];
    }

    /**
     * Paid orders changed lately, for missing tickets, plus orders whose
     * tickets can still let someone in, for tickets left on an order that is
     * no longer paid. The newest orders go first when there are more than
     * the daily limit.
     *
     * @return list<int>
     */
    private function candidates(): array
    {
        global $wpdb;

        $since = time() - self::DAYS * DAY_IN_SECONDS;
        $ids = [];

        for ($page = 1; count($ids) < self::MAX_ORDERS; $page++) {
            $batch = wc_get_orders([
                'status' => wc_get_is_paid_statuses(),
                'date_modified' => '>' . $since,
                'limit' => self::BATCH,
                'paged' => $page,
                'return' => 'ids',
                'orderby' => 'ID',
                'order' => 'DESC',
            ]);

            if (! is_array($batch) || $batch === []) {
                break;
            }

            // With return => ids the query gives order numbers, not objects.
            $ids = [...$ids, ...array_map(static fn(mixed $id): int => $id instanceof \WC_Order ? $id->get_id() : (int) $id, $batch)];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the ticket table itself, once a day.
        $live = $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT order_id FROM %i WHERE status = %s AND (valid_to IS NULL OR valid_to >= %s) ORDER BY order_id DESC LIMIT %d',
            Tables::tickets(),
            'valid',
            gmdate('Y-m-d H:i:s'),
            self::MAX_ORDERS,
        ));

        return array_values(array_unique([...$ids, ...array_map('intval', is_array($live) ? $live : [])]));
    }
}
