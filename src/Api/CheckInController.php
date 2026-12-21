<?php

declare(strict_types=1);

namespace Fluko\Tickets\Api;

use Fluko\Tickets\Domain\CheckIn\Outcome;
use Fluko\Tickets\Domain\CheckIn\Result;
use Fluko\Tickets\Infrastructure\CheckIn\Access;
use Fluko\Tickets\Infrastructure\CheckIn\AccessResolver;
use Fluko\Tickets\Infrastructure\CheckIn\Gate;
use Fluko\Tickets\Infrastructure\CheckIn\ScanLimiter;
use Fluko\Tickets\Infrastructure\CheckIn\ScanReport;
use Fluko\Tickets\Kernel\Log\Logger;
use Fluko\Tickets\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Check-in over REST for the scanner page and for integrations:
 *
 * - GET  /check-in/session  who is checking, their products and the counter;
 * - POST /check-in          scan a ticket link, token or short code;
 * - POST /check-in/inspect  the same answer without taking an entry;
 * - POST /check-in/undo     take back the latest entry of a ticket.
 *
 * A signed-in user needs the check-in capability and the REST nonce; staff
 * without an account send their key in the X-Fluko-Staff-Key header.
 */
final class CheckInController implements Module
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly Gate $gate,
        private readonly ScanLimiter $limiter,
        private readonly Logger $logger,
    ) {}

    /** @var array<int, Access> Access of each request, resolved once. */
    private array $access = [];

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        $products = [
            'type' => 'array',
            'items' => ['type' => 'integer', 'minimum' => 1],
            'maxItems' => 100,
            'default' => [],
        ];
        $device = ['type' => 'string', 'maxLength' => 64, 'default' => ''];
        $code = ['type' => 'string', 'required' => true, 'minLength' => 1, 'maxLength' => 2048];
        $permission = [$this, 'permission'];

        register_rest_route(StatusController::NAMESPACE, '/check-in/session', [
            'methods' => \WP_REST_Server::READABLE,
            'callback' => [$this, 'session'],
            'permission_callback' => $permission,
            'args' => ['products' => $products],
        ]);
        register_rest_route(StatusController::NAMESPACE, '/check-in', [
            'methods' => \WP_REST_Server::CREATABLE,
            'callback' => [$this, 'scan'],
            'permission_callback' => $permission,
            'args' => ['code' => $code, 'products' => $products, 'device' => $device],
        ]);
        register_rest_route(StatusController::NAMESPACE, '/check-in/inspect', [
            'methods' => \WP_REST_Server::CREATABLE,
            'callback' => [$this, 'inspect'],
            'permission_callback' => $permission,
            'args' => ['code' => $code, 'products' => $products],
        ]);
        register_rest_route(StatusController::NAMESPACE, '/check-in/undo', [
            'methods' => \WP_REST_Server::CREATABLE,
            'callback' => [$this, 'undo'],
            'permission_callback' => $permission,
            'args' => ['ticket' => ['type' => 'integer', 'required' => true, 'minimum' => 1], 'device' => $device],
        ]);
    }

    public function permission(\WP_REST_Request $request): bool|\WP_Error
    {
        $access = $this->resolver->current((string) $request->get_header(AccessResolver::HEADER));

        if ($access === null) {
            return new \WP_Error(
                'fluko_tickets_no_access',
                __('Sign in with an account that can check tickets, or open the staff link again.', 'fluko-qr-tickets-for-woocommerce'),
                ['status' => is_user_logged_in() ? 403 : 401],
            );
        }

        $this->access[spl_object_id($request)] = $access;

        return true;
    }

    public function session(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->guarded($request, fn(Access $access): \WP_REST_Response => new \WP_REST_Response([
            'who' => $access->label,
            'staff_key' => $access->keyId > 0,
            'products' => $this->gate->products($access),
            'attendance' => $this->gate->attendance($access, (array) $request['products']),
        ]));
    }

    public function scan(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->guarded($request, function (Access $access) use ($request): \WP_REST_Response {
            $outcome = $this->gate->scan($access, (string) $request['code'], (array) $request['products'], (string) $request['device']);

            return $this->answer($access, $outcome, (array) $request['products']);
        });
    }

    public function inspect(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->guarded($request, function (Access $access) use ($request): \WP_REST_Response {
            $outcome = $this->gate->inspect($access, (string) $request['code'], (array) $request['products']);

            return $this->answer($access, $outcome, (array) $request['products']);
        });
    }

    public function undo(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->guarded($request, function (Access $access) use ($request): \WP_REST_Response {
            $outcome = $this->gate->undo($access, (int) $request['ticket'], (string) $request['device']);

            return $this->answer($access, $outcome, []);
        });
    }

    /**
     * @param array<mixed> $products
     */
    private function answer(Access $access, Outcome $outcome, array $products): \WP_REST_Response
    {
        $last = $outcome->result === Result::AlreadyUsed && $outcome->ticket !== null ? $this->gate->lastEntry($outcome->ticket->id) : null;

        return new \WP_REST_Response(ScanReport::of($outcome, $last) + [
            'attendance' => $this->gate->attendance($access, $products),
        ]);
    }

    /**
     * Runs a callback within the scan limits, and turns a failure into an
     * answer the scanner can show instead of a broken page.
     *
     * @param \Closure(Access): \WP_REST_Response $callback
     */
    private function guarded(\WP_REST_Request $request, \Closure $callback): \WP_REST_Response
    {
        $access = $this->access[spl_object_id($request)] ?? null;

        if ($access === null) {
            return self::error('fluko_tickets_no_access', __('Sign in with an account that can check tickets, or open the staff link again.', 'fluko-qr-tickets-for-woocommerce'), 401);
        }

        $wait = $this->limiter->take($access);

        if ($wait > 0) {
            $response = self::error(
                'fluko_tickets_slow_down',
                /* translators: %d: seconds to wait. */
                sprintf(_n('Too many scans. Try again in %d second.', 'Too many scans. Try again in %d seconds.', $wait, 'fluko-qr-tickets-for-woocommerce'), $wait),
                429,
            );
            $response->header('Retry-After', (string) $wait);

            return $response;
        }

        try {
            $response = $callback($access);
        } catch (\Throwable $error) {
            $this->logger->error('Check-in request failed.', ['route' => $request->get_route(), 'exception' => $error]);

            return self::error('fluko_tickets_check_in_failed', __('The scan was not saved. Try again.', 'fluko-qr-tickets-for-woocommerce'), 500);
        }

        // Answers depend on the moment and the person, never on a cache.
        $response->header('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    /**
     * @param int<400, 599> $status
     */
    private static function error(string $code, string $message, int $status): \WP_REST_Response
    {
        return new \WP_REST_Response(['code' => $code, 'message' => $message, 'data' => ['status' => $status]], $status);
    }
}
