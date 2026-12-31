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
 * A topic is shown in the category of the address too when it is in a channel of it: the moderators of that category are not the
 * moderators of the channel, but saw its private parts and the posts which wait for approval.
 */
class ChannelModeratorTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testTheRightsAreTheOnesInTheCategoryOfTheTopic(): void
    {
        $before = self::method('site/src/Controller/Topic/Item/TopicItemDisplay.php', 'before');

        $this->assertStringContainsString('getAllowedHold($this->me, $this->topic->category_id, false)', $before);
        $this->assertStringContainsString('isModerator($this->topic->getCategory())', $before);
        $this->assertStringNotContainsString('isModerator($this->category)', $before);
    }
}
