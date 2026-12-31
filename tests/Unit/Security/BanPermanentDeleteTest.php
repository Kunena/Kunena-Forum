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
 * The posts of a banned user are deleted for ever only with the right to it: the option "Allow moderators to permdelete" is for the
 * global moderators too, and for the ban form (they are the ones who may ban).
 */
class BanPermanentDeleteTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testAGlobalModeratorFollowsTheOption(): void
    {
        foreach (['Message/KunenaMessage.php', 'Topic/KunenaTopic.php'] as $file) {
            $rule = self::method('libraries/kunena/src/Forum/' . $file, 'authorisePermdelete');

            $this->assertStringContainsString('if ($user->isAdmin()) {', $rule);
            $this->assertStringNotContainsString('$user->isModerator()', $rule);
            $this->assertStringContainsString('moderatorPermDelete', $rule);
        }
    }

    public function testTheBanFormAsksForTheRightToEachPost(): void
    {
        $code  = Files::read('src/site/src/Controllers/UserController.php');
        $check = strpos($code, "\$mes->tryAuthorise('permdelete');");

        $this->assertIsInt($check);
        $this->assertSame(1, substr_count($code, '$mes->delete();'));
        $this->assertLessThan(strpos($code, '$mes->delete();'), $check);
    }

    /**
     * The category asked for an administrator, so the option had no effect for a post.
     */
    public function testTheCategoryLeavesItToTheOption(): void
    {
        $this->assertStringContainsString(
            "'topic.post.permdelete'             => ['Read', 'NotBanned', 'Moderate'],",
            Files::read('src/libraries/kunena/src/Forum/Category/KunenaCategory.php')
        );
    }
}
