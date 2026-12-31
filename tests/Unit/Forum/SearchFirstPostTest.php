<?php

/**
 * Kunena Tests
 *
 * @package        Kunena.UnitTest
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Tests\Unit\Forum;

use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\TestCase;

/**
 * With "Hide Replies For Guests" the search finds only the first post of a topic for a guest. It is the one which the topic says: after a merge
 * the first post of the merged topic is a reply without a parent, and the guests found it with its text.
 */
class SearchFirstPostTest extends TestCase
{
    public function testAGuestFindsTheFirstPostOfTheTopic(): void
    {
        $source = Files::read('src/site/src/Model/SearchModel.php');

        $this->assertStringContainsString('m.id = (SELECT tt.first_post_id FROM #__kunena_topics AS tt WHERE tt.id = m.thread)', $source);
        $this->assertStringNotContainsString('m.parent = 0', $source);
    }
}
