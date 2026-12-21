<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Qr;

use Fluko\Tickets\Domain\Qr\QrEncoder;
use Fluko\Tickets\Domain\Qr\QrMatrix;
use Fluko\Tickets\Vendor\chillerlan\QRCode\Common\EccLevel;
use Fluko\Tickets\Vendor\chillerlan\QRCode\Common\MaskPattern;
use Fluko\Tickets\Vendor\chillerlan\QRCode\Data\Byte;
use Fluko\Tickets\Vendor\chillerlan\QRCode\Data\QRData;
use Fluko\Tickets\Vendor\chillerlan\QRCode\QRCodeException;
use Fluko\Tickets\Vendor\chillerlan\QRCode\QROptions;

defined('ABSPATH') || exit;

/**
 * QR through the prefixed chillerlan/php-qrcode core. The ticket link goes
 * in byte mode at level M: it survives a scratched phone screen or a worn
 * print and stays small enough for a quick scan.
 */
final class ChillerlanQrEncoder implements QrEncoder
{
    private const MAX_BYTES = 500;

    public function encode(string $value): QrMatrix
    {
        if ($value === '' || strlen($value) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('The value does not fit a ticket QR code.');
        }

        try {
            $options = new QROptions(['eccLevel' => EccLevel::M, 'addQuietzone' => false]);
            $matrix = (new QRData($options, [new Byte($value)]))->writeMatrix();
            $mask = MaskPattern::getBestPattern($matrix);
            $matrix->setFormatInfo($mask)->mask($mask);
        } catch (QRCodeException $error) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a developer message, never shown as HTML.
            throw new \InvalidArgumentException('The value does not fit a ticket QR code.', 0, $error);
        }

        $rows = [];

        foreach ($matrix->getMatrix(true) as $row) {
            $rows[] = array_values(array_map(static fn($module): bool => (bool) $module, $row));
        }

        return new QrMatrix($rows);
    }
}
