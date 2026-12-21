<?php

declare(strict_types=1);

namespace Fluko\Tickets\Frontend;

use Fluko\Tickets\Api\StatusController;
use Fluko\Tickets\Infrastructure\CheckIn\AccessResolver;
use Fluko\Tickets\Kernel\Hooks;
use Fluko\Tickets\Kernel\Module;
use Fluko\Tickets\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The scanner for staff at the door, a page of its own on the phone: the
 * camera, manual entry and a keyboard scanner, all on one address so the
 * camera stays on between scans. The page itself holds no ticket data; it
 * talks to the check-in REST routes as a signed-in user with the REST nonce
 * or with the staff key from the link.
 */
final class ScannerPage implements Module
{
    public const QUERY_ARG = 'fluko-scanner';

    private const HANDLE = 'fluko-tickets-scanner';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly TemplateLoader $templates,
        private readonly AccessResolver $resolver,
    ) {}

    public function register(): void
    {
        $this->hooks->action('template_redirect', [$this, 'serve'], 0);
    }

    public static function url(): string
    {
        return add_query_arg(self::QUERY_ARG, '1', home_url('/'));
    }

    /**
     * The link for a person without an account. The key sits after #, which
     * browsers never send, so it reaches no server log; the page moves it
     * into the phone's storage and drops it from the address.
     */
    public static function staffUrl(string $secret): string
    {
        return self::url() . '#key=' . rawurlencode($secret);
    }

    public function serve(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opens a page, changes nothing.
        if (! isset($_GET[self::QUERY_ARG])) {
            return;
        }

        if (! defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- a shared constant of caching plugins.
        }

        $html = $this->render();

        nocache_headers();
        status_header(200);

        foreach (TicketPage::PRIVATE_HEADERS + ['Content-Type' => 'text/html; charset=utf-8', 'Permissions-Policy' => 'camera=(self)'] as $name => $value) {
            header($name . ': ' . $value);
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
        echo $html;
        exit;
    }

    public function render(): string
    {
        $user = $this->resolver->current();

        $this->assets([
            'rest' => esc_url_raw(rest_url(StatusController::NAMESPACE . '/')),
            // Only a user who may check gets a nonce; a staff key needs none.
            'nonce' => $user !== null ? wp_create_nonce('wp_rest') : '',
            'user' => $user !== null ? $user->label : '',
            'header' => AccessResolver::HEADER,
            'dist' => $this->info->url() . 'assets/dist/',
            'wasm' => $this->info->url() . 'assets/dist/zxing_reader.wasm',
            'strings' => [
                'insecure' => __('The camera works only on a secure https address. Type the ticket number below instead.', 'fluko-qr-tickets-for-woocommerce'),
                'denied' => __('The browser did not allow the camera. Allow it in the site settings of the browser and try again, or type the number below.', 'fluko-qr-tickets-for-woocommerce'),
                'noCamera' => __('No camera was found on this device. Type the ticket number below instead.', 'fluko-qr-tickets-for-woocommerce'),
                'cameraFailed' => __('The camera did not start. Close other apps that use it and try again.', 'fluko-qr-tickets-for-woocommerce'),
                'reader' => __('The code reader did not load. Reload the page or type the ticket number below.', 'fluko-qr-tickets-for-woocommerce'),
                'offline' => __('No connection. The ticket was not checked, try again.', 'fluko-qr-tickets-for-woocommerce'),
                'failed' => __('The scan was not saved. Try again.', 'fluko-qr-tickets-for-woocommerce'),
                'noProducts' => __('No tickets have been sold yet.', 'fluko-qr-tickets-for-woocommerce'),
                'undo' => __('Take back', 'fluko-qr-tickets-for-woocommerce'),
                /* translators: %s: name of the staff link or user. */
                'who' => __('Signed in as %s', 'fluko-qr-tickets-for-woocommerce'),
                'device' => __('Scanner', 'fluko-qr-tickets-for-woocommerce'),
            ],
        ]);

        return $this->templates->renderOwn('scanner-page', [
            'shop' => get_bloginfo('name'),
            'style' => self::HANDLE,
            'script' => self::HANDLE,
            'login' => wp_login_url(self::url()),
            'signed_in' => is_user_logged_in(),
            'can_check' => $user !== null,
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function assets(array $config): void
    {
        $file = $this->info->dir() . 'assets/dist/scanner.asset.php';
        $asset = is_readable($file) ? require $file : ['dependencies' => [], 'version' => $this->info->version];

        wp_register_style(self::HANDLE, $this->info->url() . 'assets/dist/scanner.css', [], $asset['version']);
        wp_register_script(self::HANDLE, $this->info->url() . 'assets/dist/scanner.js', $asset['dependencies'], $asset['version'], ['in_footer' => true]);
        wp_add_inline_script(self::HANDLE, 'window.flukoTicketsScanner = ' . wp_json_encode($config) . ';', 'before');
    }
}
