<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\CheckIn;

defined('ABSPATH') || exit;

/**
 * Every answer the scanner can show and the scan log can hold.
 */
enum Result: string
{
    case Ok = 'ok';
    case AlreadyUsed = 'already_used';
    case Void = 'void';
    case NotStarted = 'not_started';
    case Ended = 'ended';
    case WrongProduct = 'wrong_product';
    case NotFound = 'not_found';
    /** A check-in taken back by staff. */
    case Undone = 'undone';
    case NothingToUndo = 'nothing_to_undo';

    public function admits(): bool
    {
        return $this === self::Ok;
    }
}
