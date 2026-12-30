<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Tests\Unit\Libraries\Kunena\Log;

use Kunena\Forum\Libraries\Log\KunenaLog;
use RuntimeException;

/**
 * KunenaLog which records the shutdown functions instead of registering them, and counts (or fails) the writes.
 */
class KunenaLogSpy extends KunenaLog
{
    public static array $registered = [];

    public static int $flushes = 0;

    public static bool $failFlush = false;

    public static function reset(): void
    {
        static::clear();
        static::$flushRegistered = false;
        static::$registered      = [];
        static::$flushes         = 0;
        static::$failFlush       = false;
    }

    protected static function registerShutdown(callable $callback): void
    {
        static::$registered[] = $callback;
    }

    public static function flush(): void
    {
        static::$flushes++;

        if (static::$failFlush) {
            throw new RuntimeException('The database is gone.');
        }

        static::clear();
    }
}
