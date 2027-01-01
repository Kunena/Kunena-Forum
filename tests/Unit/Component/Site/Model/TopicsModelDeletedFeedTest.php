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

namespace Kunena\Tests\Unit\Component\Site\Model;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The deleted topics of the model of the lists (the feed of view=topics&mode=deleted) are those of the page of the list: the
 * topics deleted in the backend (2) and in the forum (3, the delete of a topic). The feed had the first ones only, so a topic
 * deleted in the forum was in no feed. (The model needs the database of a site: its code is read.)
 */
final class TopicsModelDeletedFeedTest extends UnitTestCase
{
    public function testTheDeletedTopicsAreBothStates(): void
    {
        $model = str_replace("\r\n", "\n", Files::read('src/site/src/Model/TopicsModel.php'));
        $page  = Files::read('src/site/src/Controller/Topic/Listing/Recent/TopicListingRecentDisplay.php');

        $this->assertStringContainsString('->filterByHold([2, 3])', $page);
        $this->assertSame(1, preg_match("/protected function getRecentTopics\(\).*?case 'deleted':(.*?)break;/s", $model, $case));
        $this->assertStringContainsString("\$hold    = '2,3';", $case[0]);
    }
}
