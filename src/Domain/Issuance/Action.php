<?php

declare(strict_types=1);

namespace Fluko\Tickets\Domain\Issuance;

defined('ABSPATH') || exit;

enum Action: string
{
    case Issue = 'issue';
    case Void = 'void';
    case Restore = 'restore';
}
