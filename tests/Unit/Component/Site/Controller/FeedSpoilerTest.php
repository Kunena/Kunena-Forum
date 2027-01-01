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

use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The feeds leave the text of a spoiler out, also of one with a title or in capitals: [spoiler=The end]He dies[/spoiler] was given away. (The
 * feeds need a whole site: their code is read.)
 */
final class FeedSpoilerTest extends UnitTestCase
{
    public function testTheFeedsTakeOutEverySpoiler(): void
    {
        $this->requireJoomla();

        foreach (['Category/Feed/CategoryDisplay', 'Topics/Feed/TopicsDisplay'] as $file) {
            $source = Files::read("src/site/src/Controller/Application/$file.php");

            $this->assertStringContainsString("KunenaParser::removeBlocks(\$description, ['spoiler', 'code']);", $source, $file);
            $this->assertStringNotContainsString('[spoiler\]', $source, $file);
        }

        foreach (['[spoiler=The end]x[/spoiler]', '[SPOILER]x[/SPOILER]', '[code type="php"]x[/code]', '[spoiler]x[/spoiler]'] as $text) {
            $this->assertSame('a  b', KunenaParser::removeBlocks("a $text b", ['spoiler', 'code']));
        }
    }
}
