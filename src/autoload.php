<?php

declare(strict_types=1);

namespace Fluko\Tickets;

defined('ABSPATH') || exit;

/**
 * Minimal PSR-4 loader for this plugin only.
 *
 * The prefixed libraries in vendor-prefixed/ are mapped here as well, so
 * the plugin still needs no Composer autoloader at runtime.
 */
spl_autoload_register(static function (string $class): void {
    // Prefixed runtime libraries, see scoper.inc.php.
    $vendor = [
        __NAMESPACE__ . '\\Vendor\\chillerlan\\QRCode\\' => 'chillerlan/php-qrcode/src/',
        __NAMESPACE__ . '\\Vendor\\chillerlan\\Settings\\' => 'chillerlan/php-settings-container/src/',
        __NAMESPACE__ . '\\Vendor\\Dompdf\\Cpdf' => 'dompdf/dompdf/lib/Cpdf',
        __NAMESPACE__ . '\\Vendor\\Dompdf\\' => 'dompdf/dompdf/src/',
        __NAMESPACE__ . '\\Vendor\\FontLib\\' => 'dompdf/php-font-lib/src/FontLib/',
        __NAMESPACE__ . '\\Vendor\\Masterminds\\' => 'masterminds/html5/src/',
    ];

    foreach ($vendor as $namespace => $dir) {
        if (str_starts_with($class, $namespace)) {
            $path = dirname(__DIR__) . '/vendor-prefixed/' . $dir . str_replace('\\', '/', substr($class, strlen($namespace))) . '.php';

            if (is_readable($path)) {
                require_once $path;
            }

            return;
        }
    }

    $prefix = __NAMESPACE__ . '\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';

    if (is_readable($path)) {
        require_once $path;
    }
});
