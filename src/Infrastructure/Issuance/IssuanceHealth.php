<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Issuance;

use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Site Health test from the last daily self check: whether it runs at all
 * and whether it had to put tickets of orders right.
 */
final class IssuanceHealth implements Module
{
    public const TEST = 'fluko_tickets_issuance';
    private const LATE = 3 * DAY_IN_SECONDS;
    private const RECENT = 7 * DAY_IN_SECONDS;
    private const LINKS = 5;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('site_status_tests', [$this, 'addTests']);
    }

    /**
     * @param array<string, mixed> $tests
     *
     * @return array<string, mixed>
     */
    public function addTests(array $tests): array
    {
        $tests['direct'][self::TEST] = [
            'label' => __('QR tickets match their orders', 'fluko-qr-tickets-for-woocommerce'),
            'test' => [$this, 'test'],
        ];

        return $tests;
    }

    /**
     * @return array<string, mixed>
     */
    public function test(): array
    {
        $last = get_option(SelfCheck::OPTION);
        $last = is_array($last) ? $last : [];
        $at = (int) ($last['at'] ?? 0);
        $count = (int) ($last['count'] ?? 0);
        $repaired = array_map('intval', is_array($last['repaired'] ?? null) ? $last['repaired'] : []);

        $base = [
            'badge' => ['label' => $this->info->name, 'color' => 'blue'],
            'test' => self::TEST,
            'actions' => '',
        ];

        if ($at === 0) {
            return $base + [
                'status' => 'good',
                'label' => __('QR tickets match their orders', 'fluko-qr-tickets-for-woocommerce'),
                'description' => '<p>' . esc_html__('The plugin compares the tickets with their orders once a day. The first check has not run yet.', 'fluko-qr-tickets-for-woocommerce') . '</p>',
            ];
        }

        if ($at < time() - self::LATE) {
            return [
                'status' => 'recommended',
                'label' => __('The daily check of QR tickets does not run', 'fluko-qr-tickets-for-woocommerce'),
                'description' => '<p>' . esc_html(sprintf(
                    /* translators: %s: date and time of the last check. */
                    __('The last check ran on %s. Scheduled tasks of WordPress may be turned off or blocked on this site.', 'fluko-qr-tickets-for-woocommerce'),
                    wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $at),
                )) . '</p>',
            ] + $base;
        }

        if ($count > 0 && $at >= time() - self::RECENT) {
            $links = array_map(
                static function (int $id): string {
                    $order = wc_get_order($id);
                    $url = $order instanceof \WC_Order ? $order->get_edit_order_url() : '';

                    return $url === '' ? '#' . $id : sprintf('<a href="%s">#%d</a>', esc_url($url), $id);
                },
                array_slice($repaired, 0, self::LINKS),
            );

            return [
                'status' => 'recommended',
                'label' => __('The daily check put QR tickets of orders right', 'fluko-qr-tickets-for-woocommerce'),
                'description' => '<p>' . esc_html(sprintf(
                    /* translators: %d: number of orders. */
                    _n(
                        '%d order had tickets that did not match it, and the check fixed them. Some code on the site changes orders without the usual WooCommerce events.',
                        '%d orders had tickets that did not match them, and the check fixed them. Some code on the site changes orders without the usual WooCommerce events.',
                        $count,
                        'fluko-qr-tickets-for-woocommerce',
                    ),
                    $count,
                )) . '</p><p>' . implode(', ', $links) . '</p>',
                'actions' => sprintf(
                    '<p><a href="%s">%s</a></p>',
                    esc_url($this->info->settingsUrl('diagnostics')),
                    esc_html__('Open diagnostics', 'fluko-qr-tickets-for-woocommerce'),
                ),
            ] + $base;
        }

        return [
            'status' => 'good',
            'label' => __('QR tickets match their orders', 'fluko-qr-tickets-for-woocommerce'),
            'description' => '<p>' . esc_html__('The daily check found no paid order without tickets and no tickets left on an unpaid order.', 'fluko-qr-tickets-for-woocommerce') . '</p>',
        ] + $base;
    }
}
