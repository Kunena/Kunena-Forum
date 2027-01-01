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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The lists of the recent topics, of the topics of a user and of the recent posts: rows of the same second (an import) had no order of their own,
 * so one could be on two pages of the list and another on none.
 */
final class ListsWithATieBreakerTest extends UnitTestCase
{
    public function testTheIdIsTheLastOrder(): void
    {
        foreach (['Topic/Listing/Recent/TopicListingRecentDisplay', 'Topic/Listing/User/TopicListingUserDisplay', 'Topic/Listing/Moderator/TopicListingModeratorDisplay', 'Message/Listing/Recent/MessageListingRecentDisplay'] as $file) {
            $this->assertMatchesRegularExpression(
                '/->order\((?:\$order|\'last_post_time\'), -1\)\s+(?:\/\/[^\n]*\s+)*->order\(\'id\', -1\)\s+->start\(/',
                Files::read('src/site/src/Controller/' . $file . '.php'),
                $file,
            );
        }
    }
}
