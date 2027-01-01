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

namespace Kunena\Tests\Unit\Component\Site\Controller\Topic\Item;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The description of a topic: the lines of the first post were joined before its Markdown was read, so a quote at the start took the whole text
 * (KunenaParserStripBBCodeTest has the texts). The code is read: the page needs a whole site.
 */
final class TopicItemDisplayDescriptionTest extends UnitTestCase
{
    public function testTheTextIsReadWithItsLines(): void
    {
        $code = Files::read('src/site/src/Controller/Topic/Item/TopicItemDisplay.php');

        $this->assertStringNotContainsString("preg_replace('/\\s+/', ' ', \$this->topic->first_post_message)", $code);
        $this->assertSame(2, preg_match_all('/preg_replace\(\'\/\\\\s\+\/u\', \' \', \(string\) KunenaParser::stripBBCode\(\$firstPost, 1[36]0, false\)\)/', $code));
    }
}
