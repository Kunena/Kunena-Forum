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

declare(strict_types=1);

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The status of a member and the text of his status have the rule of his profile: a banned member, who may not edit his profile,
 * still set a text which is shown with his posts (the tooltip of his status), and a guest got "Status saved". (The tasks need a
 * whole site: their code is read.)
 */
final class UserStatusRightsTest extends UnitTestCase
{
    public function testBothTasksNeedTheRightToEditTheProfile(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/UserController.php'));

        foreach (['status', 'statusText'] as $task) {
            $this->assertSame(1, preg_match('/public function ' . $task . '\(\).*?\n    \}\n/s', $source, $method), $task);

            $check = strpos($method[0], "\$refused = \$me->tryAuthorise('edit', null, false);");
            $save  = strpos($method[0], '$saved = $me->save();');

            $this->assertNotFalse($check, $task);
            $this->assertLessThan($save, $check, $task);
        }
    }
}
