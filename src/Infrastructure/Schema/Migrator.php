<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Schema;

use Fluko\Tickets\Infrastructure\CheckIn\CheckInRoles;
use Fluko\Tickets\Infrastructure\Storage\Tables;
use Fluko\Tickets\Kernel\Log\Logger;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Schema versioning.
 *
 * Migrations run on plugins_loaded rather than on activation: the activation
 * hook does not fire when a plugin is updated, so activation based migrations
 * silently skip every release after the first. An update that lands under
 * traffic must not run the steps in every request at once: one request takes
 * a database lock and migrates, the others go on with the schema they find.
 * Every step is safe to run again.
 */
final class Migrator implements Module
{
    private const OPTION = 'fluko_tickets_schema_version';
    private const CURRENT = 4;
    /**
     * A failed step waits this long before the next try, so a broken
     * migration runs once a minute instead of in every request. It is still
     * an error of the plugin: one that keeps failing turns on safe mode.
     */
    private const RETRY_AFTER = MINUTE_IN_SECONDS;
    private const FAILED = 'fluko_tickets_migration_failed';
    public const LOCK = 'fluko_tickets_migrate';

    public function __construct(private readonly Logger $logger) {}

    public function register(): void
    {
        // Called straight away rather than hooked: modules register from within
        // plugins_loaded, so any hook on that same action has already fired.
        // The check below is a single option read on requests that need nothing.
        $this->migrate();
    }

    public function migrate(): void
    {
        $installed = (int) get_option(self::OPTION, 0);

        if ($installed >= self::CURRENT || get_transient(self::FAILED) !== false) {
            return;
        }

        global $wpdb;
        // A named lock belongs to the whole database server. Another site
        // migrating at the same second only moves this one to its next request.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named lock is not data.
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', self::LOCK));

        // Only 0 means that another request holds the lock. A database without
        // named locks answers something else, SQLite says '1=1'. The steps are
        // safe to repeat, so they run there without a lock.
        if ((string) $acquired === '0') {
            return;
        }

        try {
            $this->runSteps($installed);
        } catch (\Throwable $error) {
            set_transient(self::FAILED, 1, self::RETRY_AFTER);

            throw $error;
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named lock is not data.
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::LOCK));
        }
    }

    private function runSteps(int $installed): void
    {
        $this->logger->info('Schema migration started.', ['from_version' => $installed, 'to_version' => self::CURRENT]);

        foreach ($this->steps() as $version => $step) {
            if ($version <= $installed) {
                continue;
            }

            try {
                $step();
            } catch (\Throwable $error) {
                // The version stays at the last finished step, so the next
                // request retries from here instead of skipping it.
                $this->logger->error('Schema migration step failed.', ['step' => $version, 'exception' => $error]);

                throw $error;
            }

            update_option(self::OPTION, $version, true);
        }

        $this->logger->info('Schema migration finished.', ['to_version' => self::CURRENT]);
    }

    /**
     * @return array<int, callable(): void>
     */
    private function steps(): array
    {
        return [
            1 => static function (): void {
                // Safe mode is read on every request: an empty autoloaded
                // record while it is off costs no query, a missing one does.
                add_option(SafeMode::OPTION, [], '', true);
            },
            2 => static function (): void {
                // Tickets, the scan log and staff keys. dbDelta only adds
                // what is missing, so the step is safe to run again.
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                dbDelta(Tables::schema());

                global $wpdb;

                foreach ([Tables::tickets(), Tables::scans(), Tables::keys()] as $table) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- checks the schema just written.
                    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- goes to the plugin log, never to a page.
                        throw new \RuntimeException('Table ' . $table . ' was not created: ' . $wpdb->last_error);
                    }
                }
            },
            3 => static function (): void {
                // The Ticket checker role and the check-in capability for the
                // roles that run the shop. Both checks make the step repeatable.
                CheckInRoles::install();
            },
            4 => static function (): void {
                // Indexes for the privacy export and erasure by email and for
                // removing attendee data after the event. dbDelta adds only
                // the missing keys.
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                dbDelta(Tables::schema());
            },
        ];
    }
}
