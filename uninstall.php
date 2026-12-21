<?php

/**
 * Removes plugin data when the plugin is deleted, but only if the owner asked
 * for it in the settings. Deleting a plugin to reinstall it must not wipe
 * its configuration.
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

(static function (): void {
    $options = [
        'fluko_tickets_options',
        'fluko_tickets_schema_version',
        'fluko_tickets_safe_mode',
        'fluko_tickets_debug_until',
        'fluko_tickets_recent_errors',
        'fluko_tickets_digest',
        'fluko_tickets_digest_sent',
        'fluko_tickets_boot_failure',
        'fluko_tickets_self_check',
        'fluko_tickets_rewrite',
        'woocommerce_fluko_tickets_settings',
    ];

    $cleanSite = static function () use ($options): void {
        $settings = get_option('fluko_tickets_options', []);

        if (! is_array($settings) || empty($settings['delete_data'])) {
            return;
        }

        foreach ($options as $option) {
            delete_option($option);
        }

        // Tickets, scans and staff keys go only with the explicit choice
        // above: a store that reinstalls the plugin keeps its sold tickets.
        global $wpdb;

        foreach (['fluko_tickets', 'fluko_ticket_scans', 'fluko_ticket_keys'] as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables on request.
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . $table));
        }

        // The role and capability that schema step 3 added.
        remove_role('fluko_ticket_checker');

        foreach (['administrator', 'shop_manager'] as $role) {
            get_role($role)?->remove_cap('fluko_tickets_check_in');
        }

        delete_transient('fluko_tickets_failures');
        delete_transient('fluko_tickets_migration_failed');
        wp_clear_scheduled_hook('fluko_tickets_daily');

        // The plugin is not loaded here, so a moved log directory set through
        // the fluko_tickets_log_directory filter is not seen.
        $uploads = wp_upload_dir(null, false);
        $directory = $uploads['basedir'] . '/fluko-logs';
        $found = glob($directory . '/*.log');

        foreach ($found === false ? [] : $found as $file) {
            if (preg_match('/^fluko-qr-tickets-for-woocommerce(?:\.\d+)?-\d{4}-\d{2}-\d{2}-[a-f0-9]{16}\.log$/', basename($file)) === 1) {
                wp_delete_file($file);
            }
        }

        // The directory itself stays: other Fluko plugins may log there, and
        // removing it needs rmdir, which the catalogue checks reject.
    };

    if (! is_multisite()) {
        $cleanSite();
    } else {
        // Options and uploads are per site, so each site is cleaned separately.
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
            switch_to_blog((int) $siteId);
            $cleanSite();
            restore_current_blog();
        }
    }

    delete_metadata('user', 0, 'fluko_tickets_errors_dismissed', '', true);
})();
