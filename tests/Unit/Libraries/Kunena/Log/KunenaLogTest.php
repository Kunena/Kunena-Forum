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

use Kunena\Forum\Libraries\Log\KunenaEntry;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Tests\Unit\UnitTestCase;
use RuntimeException;

/**
 * The entries of the Kunena log are written at the end of the request. The first entry of a request asks for that write itself:
 * it was asked only by the error handler of the frontend (KunenaError::initialize()), which does nothing on a development build
 * (-DEV, -GIT) and which a request outside the frontend (the API) never runs, so the moderation of such a site was never logged.
 */
class KunenaLogTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        KunenaLogSpy::reset();
    }

    protected function tearDown(): void
    {
        KunenaLogSpy::reset();

        parent::tearDown();
    }

    public function testTheFirstEntryAsksForTheWriteAtTheEndOfTheRequest(): void
    {
        KunenaLogSpy::addEntry($this->createStub(KunenaEntry::class));

        $this->assertSame([[KunenaLogSpy::class, 'flushAtShutdown']], KunenaLogSpy::$registered);
    }

    public function testMoreEntriesAskForItOnce(): void
    {
        KunenaLogSpy::addEntry($this->createStub(KunenaEntry::class));
        KunenaLogSpy::addEntry($this->createStub(KunenaEntry::class));
        KunenaLogSpy::addEntry($this->createStub(KunenaEntry::class));

        $this->assertCount(1, KunenaLogSpy::$registered);
    }

    public function testNoEntryAsksForNothing(): void
    {
        $this->assertSame([], KunenaLogSpy::$registered);
    }

    public function testTheWriteAtTheEndOfTheRequestNeverThrows(): void
    {
        KunenaLogSpy::$failFlush = true;

        KunenaLogSpy::flushAtShutdown();

        $this->assertSame(1, KunenaLogSpy::$flushes);
    }
}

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
