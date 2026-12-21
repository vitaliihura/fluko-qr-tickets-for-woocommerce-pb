<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\CheckIn;

use Fluko\Tickets\Domain\Ticket\Ticket;

defined('ABSPATH') || exit;

/**
 * The answer to one scan or undo. The ticket is read after the change, so a
 * pass shows the entries it has left; it is null when no ticket matched.
 */
final class Outcome
{
    public function __construct(
        public readonly Result $result,
        public readonly ?Ticket $ticket,
    ) {}
}
