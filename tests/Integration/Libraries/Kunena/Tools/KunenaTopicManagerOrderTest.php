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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaTopicManager;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The topics of the backend which have the same time (an import) are in the order of their ids: without an order of their own one could be
 * on two pages and another on none.
 */
final class KunenaTopicManagerOrderTest extends LibraryTestCase
{
    public function testTopicsOfTheSameSecondAreOnOnePageEach(): void
    {
        for ($id = 1; $id <= 6; $id++) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => 'Topic', 'last_post_time' => 1000]);
        }

        $found = [];

        foreach ([1, 2, 3] as $page) {
            $list  = KunenaTopicManager::findOnSite(['page' => $page, 'limit' => 2] + KunenaTopicManager::filters([]), 2000);
            $found = array_merge($found, array_map(intval(...), array_column($list['items'], 'id')));
        }

        $this->assertSame([6, 5, 4, 3, 2, 1], $found);
    }
}
