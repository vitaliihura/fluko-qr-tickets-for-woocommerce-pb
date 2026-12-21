<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Qr;

defined('ABSPATH') || exit;

/**
 * A QR symbol as SVG: one path for every dark module, a white field with the
 * quiet zone of four modules the standard asks for. Sharp at any size, so
 * the ticket page scales it to the screen.
 */
final class SvgQr
{
    public const QUIET = 4;

    public static function render(QrMatrix $matrix, string $label): string
    {
        $size = $matrix->size() + 2 * self::QUIET;
        $path = '';

        foreach ($matrix->rows as $y => $row) {
            $x = 0;
            $count = count($row);

            // Runs of dark modules on a row become one rectangle.
            while ($x < $count) {
                if (! $row[$x]) {
                    $x++;

                    continue;
                }

                $start = $x;

                while ($x < $count && $row[$x]) {
                    $x++;
                }

                $path .= sprintf('M%d %dh%dv1h-%dz', $start + self::QUIET, $y + self::QUIET, $x - $start, $x - $start);
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" shape-rendering="crispEdges" role="img" aria-label="%2$s"><rect width="%1$d" height="%1$d" fill="#fff"/><path fill="#000" d="%3$s"/></svg>',
            $size,
            htmlspecialchars($label, ENT_QUOTES | ENT_XML1, 'UTF-8'),
            $path,
        );
    }
}
