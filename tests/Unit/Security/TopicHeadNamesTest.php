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
 * The head of a topic names the authors with the name which the forum shows: the username is the name to log in with.
 */
class TopicHeadNamesTest extends UnitTestCase
{
    public function testNoUsernameInTheHead(): void
    {
        $code = Files::read('src/site/src/Controller/Topic/Item/TopicItemDisplay.php');

        $this->assertStringNotContainsString('->username', $code);
        $this->assertStringContainsString("getLastPostAuthor()->getName('', false)", $code);
    }
}
