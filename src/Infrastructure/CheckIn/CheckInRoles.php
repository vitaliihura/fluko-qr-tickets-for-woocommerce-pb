<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\CheckIn;

defined('ABSPATH') || exit;

/**
 * The Ticket checker role, which can only check tickets, and the check-in
 * capability for the roles that run the shop. Installed by a schema step,
 * so it runs once per site and again only when the step is new.
 */
final class CheckInRoles
{
    public const ROLE = 'fluko_ticket_checker';

    /** Roles that get the capability next to their own. */
    public const MANAGERS = ['administrator', 'shop_manager'];

    public static function install(): void
    {
        if (get_role(self::ROLE) === null) {
            add_role(self::ROLE, 'Ticket checker', ['read' => true, AccessResolver::CAPABILITY => true]);
        }

        foreach (self::MANAGERS as $name) {
            get_role($name)?->add_cap(AccessResolver::CAPABILITY);
        }
    }
}
