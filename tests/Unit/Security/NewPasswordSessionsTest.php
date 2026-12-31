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

namespace Kunena\Tests\Unit\Security;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A new password ends the other sessions of the user: a session with a stolen cookie stayed logged in.
 */
class NewPasswordSessionsTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testTheOtherSessionsEndWhenThePasswordIsSaved(): void
    {
        $save = self::method('site/src/Controllers/UserController.php', 'saveUser');
        $end  = strpos($save, 'UserHelper::destroyUserSessions((int) $user->id, true);');

        $this->assertIsInt($end);
        $this->assertGreaterThan(strpos($save, '$user->save(true)'), $end);
        $this->assertStringContainsString("if (\$saved && !empty(\$post['password'])) {", $save);
    }
}
