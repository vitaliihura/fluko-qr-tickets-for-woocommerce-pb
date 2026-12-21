<?php

declare(strict_types=1);

namespace Fluko\Tickets\Frontend;

defined('ABSPATH') || exit;

/**
 * An answer of the ticket link before it is sent, so tests read it whole.
 */
final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly array $headers = ['Content-Type' => 'text/html; charset=utf-8'],
    ) {}
}
