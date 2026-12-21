<?php

declare(strict_types=1);

namespace Fluko\Tickets\Infrastructure\Storage;

defined('ABSPATH') || exit;

/**
 * The database refused a write the plugin cannot do without. The message
 * goes to the plugin log, never to a page.
 */
final class StorageError extends \RuntimeException {}
