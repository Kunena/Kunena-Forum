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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A row of a list of posts (the bookmarks, the posts which wait for approval) opened the first unread post of the topic, not its own.
 */
final class MessageRowLinkTest extends UnitTestCase
{
    public function testTheRowOpensItsOwnPost(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/message/row/default.php');

        $this->assertStringNotContainsString("'unread'", $code);
        $this->assertSame(4, preg_match_all('/getTopicLink\\(\\s*\\$topic,\\s*\\$this->message,/', $code));
    }
}
