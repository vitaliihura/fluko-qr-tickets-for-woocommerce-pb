<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Qr;

use Fluko\Tickets\Domain\Qr\QrMatrix;
use Fluko\Tickets\Domain\Qr\SvgQr;

defined('ABSPATH') || exit;

/**
 * A QR symbol as PNG through GD, for email clients that show no SVG and for
 * the PDF. Whole pixels per module, so it scans sharp, and a true colour
 * image without alpha: dompdf embeds that as it is, while palette and alpha
 * images send it to Imagick, which many hosts lack.
 */
final class PngQr
{
    public const MODULE = 8;

    public static function render(QrMatrix $matrix, int $module = self::MODULE): string
    {
        $size = max(1, ($matrix->size() + 2 * SvgQr::QUIET) * max(1, $module));
        $image = imagecreatetruecolor($size, $size);

        if ($image === false) {
            throw new \RuntimeException('GD could not create the QR image.');
        }

        imagefilledrectangle($image, 0, 0, $size - 1, $size - 1, (int) imagecolorallocate($image, 255, 255, 255));
        $dark = (int) imagecolorallocate($image, 0, 0, 0);

        foreach ($matrix->rows as $y => $row) {
            foreach ($row as $x => $on) {
                if ($on) {
                    $left = ($x + SvgQr::QUIET) * $module;
                    $top = ($y + SvgQr::QUIET) * $module;
                    imagefilledrectangle($image, $left, $top, $left + $module - 1, $top + $module - 1, $dark);
                }
            }
        }

        ob_start();
        imagepng($image, null, 9);
        $png = (string) ob_get_clean();

        return $png;
    }
}
