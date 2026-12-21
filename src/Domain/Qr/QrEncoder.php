<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Qr;

defined('ABSPATH') || exit;

interface QrEncoder
{
    /**
     * @throws \InvalidArgumentException When the value does not fit a symbol.
     */
    public function encode(string $value): QrMatrix;
}
