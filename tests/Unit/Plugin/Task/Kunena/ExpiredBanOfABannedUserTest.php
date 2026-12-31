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

namespace Kunena\Tests\Unit\Plugin\Task\Kunena;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The task which ends the bans leaves a user alone who has another ban: an old ban which it had not handled yet lifted the newer one.
 * (The task needs the database: its code is read.)
 */
class ExpiredBanOfABannedUserTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testAnotherBanWhichHasNotEndedStays(): void
    {
        $task     = self::method('plugins/plg_task_kunena/src/Extension/Kunena.php', 'removeExpiredBans');
        $query    = strpos($task, "->where(\$db->quoteName('expiration') . ' > ' . \$db->quote(\$now->toSql()))");
        $blocking = strpos($task, 'if (!$blocking) {');
        $active   = strpos($task, 'if (!$active) {');

        $this->assertIsInt($query);
        $this->assertIsInt($blocking);
        $this->assertIsInt($active);
        $this->assertLessThan(strpos($task, '$user->block = 0;'), $blocking);
        $this->assertLessThan(strpos($task, '$profile->banned = \null;'), $active);
    }
}
