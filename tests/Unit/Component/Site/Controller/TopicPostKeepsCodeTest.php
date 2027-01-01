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
 * A post is saved as it was written: "","" (VBA, CSV) was saved as "", "", in a [code] too. It was the way around an error of the
 * parser (#9744), which is repaired in its lexer (NbbcLexerTest), and only for new posts: an edit saved the same text as it was.
 */
final class TopicPostKeepsCodeTest extends UnitTestCase
{
    public function testTheTextOfANewPostIsNotChanged(): void
    {
        $source = Files::read('src/site/src/Controllers/TopicController.php');

        $this->assertSame(1, preg_match('/    public function post\(\).*?\n    \}\n/s', $source, $post));
        $this->assertStringContainsString("\$fields['message']", $post[0]);
        $this->assertDoesNotMatchRegularExpression('/\$fields\[\'message\'\]\s*=\s*\w*replace\w*\(/', $post[0]);
    }
}
