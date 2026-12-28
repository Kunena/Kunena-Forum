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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicFinder;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A category where the users see only their own topics, with review: the starter edits his first post after the answer, and it waits for
 * approval again. The answer is the first post of the topic then, and he was shut out of his own topic.
 */
class OwnTopicWaitingTest extends ControllerTestCase
{
    private const STAFF = 10;

    private const STARTER = 20;

    private const OTHER = 30;

    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheStarterKeepsHisTopicWhileHisFirstPostWaits(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_categories SET review = 1, params = '{\"ownTopicsOnly\":1}' WHERE id = " . self::CATEGORY)->execute();
        array_map($this->user(...), [self::STAFF, self::STARTER, self::OTHER]);

        foreach ([1 => [self::STARTER, 1], 2 => [self::STAFF, 0]] as $id => [$userid, $hold]) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id - 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => $userid, 'name' => 'Name', 'subject' => 'Topic', 'time' => 1000 + $id, 'hold' => $hold, 'ip' => '', 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Message']);
        }

        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 2, 'first_post_time' => 1002, 'first_post_userid' => self::STAFF,
            'last_post_id'  => 2, 'last_post_time' => 1002, 'last_post_userid' => self::STAFF,
        ]);

        foreach ([self::STARTER => true, self::OTHER => false] as $userid => $expected) {
            // The application and the user of a task.
            $this->runTask('post', $userid, [], 'wrong', 'site');
            $user = KunenaUserHelper::get($userid);

            $this->assertSame($expected, KunenaTopicHelper::get(1)->isAuthorised('read', $user), "User $userid");
            $this->assertSame($expected ? 1 : 0, (new KunenaTopicFinder())->filterByCategories([self::CATEGORY])->filterByUserAccess($user)->count(), "User $userid");
        }
    }
}
