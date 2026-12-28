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

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Tools\KunenaModerationQueue;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The states of a topic and of its posts (public, waits for approval, deleted) when one of them changes.
 */
class TopicControllerTrashStatesTest extends ControllerTestCase
{
    private const MODERATOR = 10;

    private const AUTHOR = 20;

    protected array $superUsers = [self::MODERATOR];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        array_map($this->user(...), [self::MODERATOR, self::AUTHOR]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => 0, 'role' => 2, 'params' => '']);
    }

    /**
     * A topic with a post for each of the states.
     */
    private function topic(int $hold, array $posts): void
    {
        $first = array_search($hold, $posts, true) + 1;

        foreach ($posts as $i => $state) {
            $id = $i + 1;
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $i ? 1 : 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author', 'subject' => 'Topic', 'time' => 1000 + $id, 'hold' => $state, 'ip' => '', 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Message ' . $id]);
        }

        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => $hold, 'posts' => \count(array_keys($posts, $hold, true)), 'language' => '*',
            'first_post_id' => $first, 'first_post_time' => 1000 + $first, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => $first, 'last_post_time' => 1000 + $first, 'last_post_userid' => self::AUTHOR,
        ]);
    }

    private function holds(): array
    {
        return array_map('intval', $this->column('#__kunena_messages', 'hold'));
    }

    /**
     * The topic goes into the trash with its last visible post: its restore published the spam too, which was deleted before.
     */
    public function testTheRestoreOfATopicLeavesThePostsWhichWereDeletedBefore(): void
    {
        $this->topic(0, [0, 2]);
        // The application and the moderator of a task.
        $this->runTask('undelete', self::MODERATOR, ['id' => 99999999], 'wrong', 'site');

        $this->assertTrue(KunenaMessageHelper::get(1)->publish(KunenaForum::DELETED));
        $this->assertSame(['3'], array_values(array_map('strval', $this->column('#__kunena_topics', 'hold'))));
        $this->assertTrue(KunenaTopicHelper::get(1)->publish(KunenaForum::PUBLISHED));

        $this->assertSame([1 => 0, 2 => 2], $this->holds());
        $topic = $this->fetchAll('SELECT hold, posts, first_post_id FROM #__kunena_topics')[0];
        $this->assertSame(['0', '1', '1'], array_map('strval', array_values($topic)));
    }
    /**
     * The author edited his first post, so the topic waits, and a reply waits too: the approval of the reply published the topic.
     */
    public function testAReplyOfATopicWhichWaitsIsNotApprovedBeforeTheFirstMessage(): void
    {
        $this->topic(1, [1, 1]);

        $this->runTask('approve', self::MODERATOR, ['mesid' => 2], 'get', 'site');
        $this->assertSame([1 => 1, 2 => 1], $this->holds(), json_encode($this->messages));
        $this->assertSame([1 => 1], $this->column('#__kunena_topics', 'hold'));

        // The backend approves both when both are chosen, in any order.
        $this->assertSame(['done' => 0, 'failed' => 1], KunenaModerationQueue::apply([2], KunenaModerationQueue::APPROVE));
        $this->assertSame(['done' => 2, 'failed' => 0], KunenaModerationQueue::apply([2, 1], KunenaModerationQueue::APPROVE));
        $this->assertSame([1 => 0, 2 => 0], $this->holds());
    }
    public function testADeletedReplyOfATopicWhichWaitsIsNotRestoredBeforeTheFirstMessage(): void
    {
        $this->topic(1, [1, 2]);

        $this->runTask('undelete', self::MODERATOR, ['mesid' => 2], 'get', 'site');

        $this->assertSame([1 => 1, 2 => 2], $this->holds());
        $this->assertSame([1 => 1], $this->column('#__kunena_topics', 'hold'));
        $this->assertSame('COM_KUNENA_MODERATE_APPROVE_FIRST_MESSAGE', $this->messages[0][0]);
    }
}
