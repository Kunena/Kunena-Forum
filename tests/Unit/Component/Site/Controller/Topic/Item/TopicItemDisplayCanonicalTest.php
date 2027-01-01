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
 * A topic which is opened under another category (a channel) has one original address: its first page named the category of the topic, the
 * other pages the one of the request. (The page needs a whole site: its code is read.)
 */
final class TopicItemDisplayCanonicalTest extends UnitTestCase
{
    public function testEveryPageNamesTheCategoryOfTheTopic(): void
    {
        $code = Files::read('src/site/src/Controller/Topic/Item/TopicItemDisplay.php');

        $this->assertStringContainsString('$canonicalUri = clone $this->topic->getUri();', $code);
        $this->assertStringNotContainsString('$this->getCanonicalUri(', $code);
    }
}
