<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Ticket;

defined('ABSPATH') || exit;

/**
 * Crockford base32: digits and letters without I, L, O and U, so a code read
 * aloud or typed from paper has no look-alike pairs. Input is forgiving the
 * same way: lower case, I and L for one, O for zero, spaces and hyphens.
 */
final class Crockford
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * Encodes the leading bits of the bytes into exactly $length symbols.
     */
    public static function encode(string $bytes, int $length): string
    {
        if ($length < 1 || strlen($bytes) * 8 < $length * 5) {
            throw new \InvalidArgumentException('Not enough bytes for the requested length.');
        }

        $bits = '';

        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';

        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[(int) bindec(substr($bits, $i * 5, 5))];
        }

        return $out;
    }

    /**
     * Upper case symbols only, or null when anything outside the alphabet
     * remains after the forgiving replacements.
     */
    public static function normalize(string $input): ?string
    {
        $value = strtoupper((string) preg_replace('/[\s\-]+/', '', $input));
        $value = strtr($value, ['I' => '1', 'L' => '1', 'O' => '0']);

        if ($value === '' || strspn($value, self::ALPHABET) !== strlen($value)) {
            return null;
        }

        return $value;
    }
}
