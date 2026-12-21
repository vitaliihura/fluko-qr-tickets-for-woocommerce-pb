<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Qr;

defined('ABSPATH') || exit;

/**
 * Dark and light modules of a QR symbol, without the quiet zone.
 */
final class QrMatrix
{
    /**
     * @param list<list<bool>> $rows True for a dark module.
     */
    public function __construct(public readonly array $rows)
    {
        if ($rows === [] || count($rows) !== count($rows[0])) {
            throw new \InvalidArgumentException('A QR matrix is square and not empty.');
        }
    }

    public function size(): int
    {
        return count($this->rows);
    }
}
