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
 * A banned member may not edit his profile; his status, its text and his avatar are a part of it.
 */
class BannedMemberProfileTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testTheStatusAsksForTheRightToTheProfile(): void
    {
        $file = 'site/src/Controllers/UserController.php';

        $this->assertStringContainsString("tryAuthorise('edit', null, false)", self::method($file, 'mayEditStatus'));

        foreach (['status', 'statusText'] as $task) {
            $code  = self::method($file, $task);
            $check = strpos($code, '$this->mayEditStatus($me)');

            $this->assertIsInt($check, $task);
            $this->assertLessThan(strpos($code, '$me->save()'), $check, $task);
        }
    }

    public function testTheAvatarAsksForItToo(): void
    {
        $upload = self::method('site/src/Controllers/UserController.php', 'upload');
        $check  = strpos($upload, "\$user->tryAuthorise('edit');");

        $this->assertIsInt($check);
        $this->assertLessThan(strpos($upload, '->ajaxUpload('), $check);
    }
}
