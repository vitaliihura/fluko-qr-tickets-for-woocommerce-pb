<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

/**
 * What a scanner sent: the text of a QR code, which is the ticket link, a
 * bare token or a short code typed by hand or read by a keyboard scanner.
 */
final class ScanInput
{
    /** Query argument of the ticket link, kept in step with the ticket page. */
    public const QUERY_ARG = 'fluko-ticket';

    private function __construct(
        public readonly ?string $token,
        public readonly ?string $code,
    ) {}

    public static function parse(string $raw): ?self
    {
        $raw = trim($raw);

        if ($raw === '' || strlen($raw) > 2048) {
            return null;
        }

        $candidate = str_contains($raw, '/') || str_contains($raw, '?') ? self::fromLink($raw) : $raw;

        if ($candidate === null) {
            return null;
        }

        $value = Crockford::normalize($candidate);

        if ($value === null) {
            return null;
        }

        return match (strlen($value)) {
            TokenFactory::TOKEN_LENGTH => new self($value, null),
            TokenFactory::CODE_LENGTH => new self(null, $value),
            default => null,
        };
    }

    /**
     * The token of a ticket link: the query argument when there is one,
     * otherwise the last segment of the path.
     */
    private static function fromLink(string $link): ?string
    {
        // The Domain layer runs without WordPress, so wp_parse_url() is not
        // there. Its fixes target PHP before 5.4.7, far below the minimum.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
        $query = (string) parse_url($link, PHP_URL_QUERY);

        if ($query !== '') {
            parse_str($query, $args);

            if (isset($args[self::QUERY_ARG]) && is_string($args[self::QUERY_ARG])) {
                return $args[self::QUERY_ARG];
            }
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- see above.
        $path = trim((string) parse_url($link, PHP_URL_PATH), '/');
        $segments = $path === '' ? [] : explode('/', $path);

        return $segments === [] ? null : (string) end($segments);
    }
}
