<?php

declare(strict_types=1);

namespace Fluko\Tickets\Admin;

use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The small script and stylesheet of the product screens. These are core
 * screens, so they keep the look of WooCommerce and get no Fluko kit.
 */
final class ProductAssets
{
    public const HANDLE = 'fluko-tickets-product';

    public static function enqueue(PluginInfo $info): void
    {
        $file = $info->dir() . 'assets/dist/product.asset.php';
        $asset = is_readable($file) ? require $file : [];
        $dependencies = is_array($asset) && isset($asset['dependencies']) ? array_values(array_filter(array_map('strval', (array) $asset['dependencies']), static fn(string $d): bool => $d !== '')) : [];
        $version = is_array($asset) && isset($asset['version']) ? (string) $asset['version'] : $info->version;

        if (is_readable($info->dir() . 'assets/dist/product.css')) {
            wp_enqueue_style(self::HANDLE, $info->url() . 'assets/dist/product.css', [], $version);
        }

        // The toggles listen to events WooCommerce fires with jQuery.
        wp_enqueue_script(self::HANDLE, $info->url() . 'assets/dist/product.js', [...$dependencies, 'jquery'], $version, ['in_footer' => true]);
    }
}
