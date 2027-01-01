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

namespace Kunena\Tests\Unit\Component\Site\Controller\Application\Topics\Feed;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The name of the forum is the generator of its feeds, and Joomla does not escape that one: a forum "Tom & Jerry" had feeds which no
 * reader could open. (The feed needs a whole site: its code is read.)
 */
final class FeedGeneratorTest extends UnitTestCase
{
    public function testTheNameOfTheForumIsEscaped(): void
    {
        $code = Files::read('src/site/src/Controller/Application/Topics/Feed/TopicsDisplay.php');

        preg_match_all('/setGenerator\((.*)\);/', $code, $calls);
        $this->assertNotSame([], $calls[1]);

        foreach ($calls[1] as $call) {
            $this->assertStringStartsWith('htmlspecialchars(', $call);
            $this->assertStringContainsString('ENT_XML1', $call);
        }
    }
}
