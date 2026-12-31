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
 * The poll of a first post which waits for its approval (after an edit) is not public before it.
 */
class UnapprovedPollTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testThePollWaitsWithTheFirstPost(): void
    {
        $rule = self::method('libraries/kunena/src/Forum/Topic/KunenaTopic.php', 'authorisePoll');

        $this->assertStringContainsString('(int) $first->hold === KunenaForum::UNAPPROVED', $rule);
        $this->assertStringContainsString('(int) $first->userid !== (int) $user->userid', $rule);
        $this->assertStringContainsString('!$user->isModerator($this->getCategory())', $rule);
    }
}
