<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Frontend\ScannerPage;
use Fluko\Tickets\Kernel\Admin\AdminUi;
use Fluko\Tickets\Kernel\Admin\Diagnostics;
use Fluko\Tickets\Kernel\PluginInfo;
use Fluko\Tickets\Kernel\RunsInSafeMode;
use Fluko\Tickets\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * The plugin screen in WooCommerce, Fluko QR Tickets: tickets, attendance, staff
 * links, settings and diagnostics on tabs.
 *
 * Every translated string is produced on or after init: calling translation
 * functions earlier triggers the _load_textdomain_just_in_time notice.
 */
final class SettingsPage implements RunsInSafeMode
{
    public const SLUG = 'fluko-tickets';
    public const OPTION_GROUP = 'fluko_tickets_settings';
    private const HANDLE = 'fluko-tickets-admin';

    private string $hook = '';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly AdminUi $adminUi,
        private readonly SafeMode $safeMode,
        private readonly Diagnostics $diagnostics,
        private readonly TicketsTab $tickets,
        private readonly AttendanceTab $attendance,
        private readonly StaffTab $staff,
        private readonly SettingsTab $settings,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        // options.php asks for manage_options by default, a shop manager
        // saves the settings with the right of the screen instead.
        add_filter('option_page_capability_' . self::OPTION_GROUP, fn(): string => $this->info->capability);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_filter('plugin_action_links_' . plugin_basename($this->info->file), [$this, 'addActionLink']);
    }

    public function addPage(): void
    {
        $hook = add_submenu_page(
            'woocommerce',
            // The brand stays in the menu, as on every Fluko screen.
            __('Fluko QR Tickets', 'fluko-qr-tickets-for-woocommerce'),
            __('Fluko QR Tickets', 'fluko-qr-tickets-for-woocommerce'),
            $this->info->capability,
            self::SLUG,
            [$this, 'render'],
        );

        if (is_string($hook) && $hook !== '') {
            $this->hook = $hook;
        }
    }

    /**
     * @param array<string, string> $links
     *
     * @return array<string, string>
     */
    public function addActionLink(array $links): array
    {
        $settings = sprintf('<a href="%s">%s</a>', esc_url($this->info->settingsUrl('settings')), esc_html__('Settings', 'fluko-qr-tickets-for-woocommerce'));

        return ['settings' => $settings] + $links;
    }

    public function registerSettings(): void
    {
        register_setting(
            self::OPTION_GROUP,
            Settings::OPTION,
            [
                'type' => 'array',
                'sanitize_callback' => [Settings::class, 'sanitize'],
                'default' => Settings::defaults(),
            ],
        );
    }

    /**
     * Assets load on this screen only. A plugin that enqueues globally slows
     * down every other admin page for no reason.
     */
    public function enqueueAssets(string $hook): void
    {
        if ($this->hook === '' || $hook !== $this->hook) {
            return;
        }

        $this->adminUi->enqueue();
        $asset = $this->asset('admin');

        wp_enqueue_style(self::HANDLE, $this->info->url() . 'assets/dist/admin.css', [AdminUi::HANDLE], $asset['version']);

        if ($this->tab() === 'settings') {
            // The logo picker opens the media library.
            wp_enqueue_media();
        }

        wp_enqueue_script(self::HANDLE, $this->info->url() . 'assets/dist/admin.js', $asset['dependencies'], $asset['version'], ['in_footer' => true, 'strategy' => 'defer']);
        wp_add_inline_script(self::HANDLE, 'window.flukoTicketsAdmin = ' . wp_json_encode([
            'copied' => __('Copied', 'fluko-qr-tickets-for-woocommerce'),
            'logo' => __('Logo for tickets', 'fluko-qr-tickets-for-woocommerce'),
            'pick' => __('Use this image', 'fluko-qr-tickets-for-woocommerce'),
        ]) . ';', 'before');
    }

    public function render(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to open this page.', 'fluko-qr-tickets-for-woocommerce'));
        }

        $tab = $this->tab();
        ?>
        <div class="wrap fluko-admin fluko-tickets">
            <header class="fluko-admin__hero">
                <div class="fluko-admin__hero-text">
                    <span class="fluko-admin__brand">Fluko</span>
                    <span class="fluko-admin__version">
                        <?php
                        /* translators: %s: plugin version. */
                        echo esc_html(sprintf(__('version %s', 'fluko-qr-tickets-for-woocommerce'), $this->info->version));
        ?>
                    </span>
                    <h1 class="fluko-admin__title"><?php esc_html_e('QR Tickets', 'fluko-qr-tickets-for-woocommerce'); ?></h1>
                    <p class="fluko-admin__lead"><?php esc_html_e('Tickets of paid orders, check-in at the door and staff links.', 'fluko-qr-tickets-for-woocommerce'); ?></p>
                    <?php if ($this->safeMode->active()) : ?>
                        <div class="fluko-admin__hero-meta">
                            <span class="fluko-admin__hero-pill fluko-admin__hero-pill--error"><?php esc_html_e('Safe mode', 'fluko-qr-tickets-for-woocommerce'); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="fluko-admin__hero-side">
                    <a class="fluko-btn fluko-btn--line" href="<?php echo esc_url(ScannerPage::url()); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open the scanner', 'fluko-qr-tickets-for-woocommerce'); ?></a>
                </div>
            </header>
            <?php // Core moves the notices of WordPress and other plugins right after this line.?>
            <hr class="wp-header-end">
            <div class="fluko-admin__bar">
                <nav class="fluko-admin__tabs" aria-label="<?php esc_attr_e('Plugin sections', 'fluko-qr-tickets-for-woocommerce'); ?>">
                    <?php foreach (self::tabs() as $id => $label) : ?>
                        <a href="<?php echo esc_url($this->info->settingsUrl($id === 'tickets' ? '' : $id)); ?>"
                            <?php echo $id === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
            <?php Flash::render(); ?>
            <?php
            // The diagnostics forms and options.php come back with a flag, not a flash message.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only flags set by the redirects.
            if (($tab === 'diagnostics' && isset($_GET['updated'])) || ($tab === 'settings' && isset($_GET['settings-updated']))) {
                printf('<div class="fluko-admin__message fluko-admin__message--success" role="status"><p>%s</p></div>', esc_html__('Saved.', 'fluko-qr-tickets-for-woocommerce'));
            }

        match ($tab) {
            'attendance' => $this->attendance->render(),
            'staff' => $this->staff->render(),
            'settings' => $this->settings->render(),
            'diagnostics' => $this->diagnostics->render(),
            default => $this->tickets->render(),
        };
        ?>
        </div>
        <?php
    }

    /**
     * @return array<string, string>
     */
    public static function tabs(): array
    {
        return [
            'tickets' => __('Tickets', 'fluko-qr-tickets-for-woocommerce'),
            'attendance' => __('Attendance', 'fluko-qr-tickets-for-woocommerce'),
            'staff' => __('Staff links', 'fluko-qr-tickets-for-woocommerce'),
            'settings' => __('Settings', 'fluko-qr-tickets-for-woocommerce'),
            'diagnostics' => __('Diagnostics', 'fluko-qr-tickets-for-woocommerce'),
        ];
    }

    private function tab(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks the tab.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'tickets';

        return array_key_exists($tab, self::tabs()) ? $tab : 'tickets';
    }

    /**
     * Version and dependencies written by the build next to each bundle.
     *
     * @return array{dependencies: list<non-empty-string>, version: string}
     */
    private function asset(string $name): array
    {
        $file = $this->info->dir() . 'assets/dist/' . $name . '.asset.php';
        $asset = is_readable($file) ? require $file : [];

        return [
            'dependencies' => is_array($asset) && isset($asset['dependencies']) ? array_values(array_filter(array_map('strval', (array) $asset['dependencies']), static fn(string $dep): bool => $dep !== '')) : [],
            'version' => is_array($asset) && isset($asset['version']) ? (string) $asset['version'] : $this->info->version,
        ];
    }
}
