<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

/**
 * The secret token goes into the QR code and the ticket link: 130 random
 * bits, 26 symbols. The short code is what staff type when a QR code does
 * not scan: 50 bits, 10 symbols shown as two groups of five. It is only
 * accepted by the staff scanner, which needs a login or a staff key and
 * limits attempts, so it does not have to resist guessing on its own.
 */
final class TokenFactory
{
    public const TOKEN_LENGTH = 26;
    public const CODE_LENGTH = 10;

    /** @var \Closure(int): string */
    private readonly \Closure $bytes;

    /**
     * @param (\Closure(int): string)|null $bytes Random source, replaced in tests.
     */
    public function __construct(?\Closure $bytes = null)
    {
        $this->bytes = $bytes ?? static fn(int $length): string => random_bytes(max(1, $length));
    }

    public function token(): string
    {
        return Crockford::encode(($this->bytes)(17), self::TOKEN_LENGTH);
    }

    public function code(): string
    {
        return Crockford::encode(($this->bytes)(7), self::CODE_LENGTH);
    }

    /**
     * The short code in the form printed on tickets: XXXXX-XXXXX.
     */
    public static function formatCode(string $code): string
    {
        return substr($code, 0, 5) . '-' . substr($code, 5);
    }
}
