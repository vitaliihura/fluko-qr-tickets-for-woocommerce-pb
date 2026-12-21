<?php

declare(strict_types=1);

namespace Fluko\Tickets\Frontend;

use Fluko\Tickets\Extension\PublicHooks;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Storefront markup lives in templates/ and a theme can replace any file by
 * copying it to <theme>/fluko-qr-tickets-for-woocommerce/<name>.php, the same way WooCommerce
 * templates are overridden.
 */
final class TemplateLoader
{
    public function __construct(private readonly PluginInfo $info) {}

    /**
     * @param array<string, mixed> $args Variables the template receives.
     */
    public function render(string $name, array $args = []): string
    {
        $file = $this->locate($name);

        if ($file === '') {
            return '';
        }

        ob_start();
        (static function (string $__file, array $__args): void {
            // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- templates read their arguments as variables, as in WooCommerce.
            extract($__args, EXTR_SKIP);
            include $__file;
        })($file, $args);

        return (string) ob_get_clean();
    }

    /**
     * Renders a template from the plugin folder only. For documents a theme
     * must not change, such as the PDF: its markup goes to a renderer that
     * reads files and has to see nothing but the plugin's own code.
     *
     * @param array<string, mixed> $args
     */
    public function renderOwn(string $name, array $args = []): string
    {
        $file = $this->info->dir() . 'templates/' . sanitize_file_name($name) . '.php';

        if (! is_readable($file)) {
            return '';
        }

        ob_start();
        (static function (string $__file, array $__args): void {
            // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- templates read their arguments as variables, as in WooCommerce.
            extract($__args, EXTR_SKIP);
            include $__file;
        })($file, $args);

        return (string) ob_get_clean();
    }

    public function locate(string $name): string
    {
        $name = sanitize_file_name($name) . '.php';
        $theme = locate_template(['fluko-qr-tickets-for-woocommerce/' . $name]);
        $file = $theme !== '' ? $theme : $this->info->dir() . 'templates/' . $name;

        $file = PublicHooks::string(PublicHooks::TEMPLATE, $file, null, $name);

        return is_readable($file) ? $file : '';
    }
}
