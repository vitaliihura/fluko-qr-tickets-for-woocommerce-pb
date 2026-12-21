<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Kernel\Admin\AdminUi;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Script and styles of the QR tickets box on the order screen, on top of
 * the Fluko kit.
 */
final class OrderAssets
{
    public const HANDLE = 'fluko-tickets-order';

    public static function enqueue(PluginInfo $info): void
    {
        $file = $info->dir() . 'assets/dist/order.asset.php';
        $asset = is_readable($file) ? require $file : [];
        $dependencies = is_array($asset) && isset($asset['dependencies']) ? array_values(array_filter(array_map('strval', (array) $asset['dependencies']), static fn(string $d): bool => $d !== '')) : [];
        $version = is_array($asset) && isset($asset['version']) ? (string) $asset['version'] : $info->version;

        if (is_readable($info->dir() . 'assets/dist/order.css')) {
            wp_enqueue_style(self::HANDLE, $info->url() . 'assets/dist/order.css', [AdminUi::HANDLE], $version);
        }

        wp_enqueue_script(self::HANDLE, $info->url() . 'assets/dist/order.js', $dependencies, $version, ['in_footer' => true]);
    }
}
