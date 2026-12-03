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

namespace Kunena\Tests\Unit\Plugin\Kunena\Community;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Plugin\Kunena\Community\Helper\KunenaActivityCommunity;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The stream of JomSocial keeps the text of a post with the access of its category at that time: a topic which was moved into a
 * closed category stayed in the stream for everybody. (JomSocial is not there: the removal is recorded.)
 */
class KunenaActivityCommunityMoveTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
    }

    /**
     * The topics whose entries are removed by a move.
     */
    private function removed(int $topicId, int $targetId, int $from, int $to): array
    {
        $activity = new class (new Registry()) extends KunenaActivityCommunity {
            public array $removed = [];

            public array $access = [];

            protected function getAccess($category): int
            {
                return $this->access[spl_object_id($category)];
            }

            protected function removeTopicFromStream(int $topicId): void
            {
                $this->removed[] = $topicId;
            }
        };

        $old    = $this->createStub(KunenaCategory::class);
        $new    = $this->createStub(KunenaCategory::class);
        $topic  = $this->createStub(KunenaTopic::class);
        $target = $this->createStub(KunenaTopic::class);
        $target->method('getCategory')->willReturn($new);
        $topic->id        = $topicId;
        $target->id       = $targetId;
        $activity->access = [spl_object_id($old) => $from, spl_object_id($new) => $to];

        $activity->onAfterMove($topic, $old, $target);

        return $activity->removed;
    }

    public function testATopicMovedIntoAMoreClosedCategoryLeavesTheStream(): void
    {
        $this->assertSame([5], $this->removed(5, 5, 0, 40), 'Public to private.');
        $this->assertSame([5], $this->removed(5, 5, 0, 20), 'Public to registered.');
        $this->assertSame([5], $this->removed(5, 5, 20, 40), 'Registered to private.');
    }

    public function testATopicMovedIntoAnOpenCategoryStaysInTheStream(): void
    {
        $this->assertSame([], $this->removed(5, 5, 0, 0));
        $this->assertSame([], $this->removed(5, 5, 20, 20));
        $this->assertSame([], $this->removed(5, 5, 20, 0));
    }

    /**
     * The entries have the id of the old topic: a later delete of the posts in their new topic would not find them.
     */
    public function testPostsMovedIntoAnotherTopicLeaveTheStream(): void
    {
        $this->assertSame([5], $this->removed(5, 9, 0, 0));
    }
}
