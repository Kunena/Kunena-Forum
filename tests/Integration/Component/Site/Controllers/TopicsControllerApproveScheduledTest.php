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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * "Approve" for the selected topics leaves a topic with only a scheduled reply (its other posts were deleted) until the date of the reply, as
 * the approval of one topic does: the category showed a topic without a post.
 */
final class TopicsControllerApproveScheduledTest extends ControllerTestCase
{
    private const int MODERATOR = 10;

    protected function controller(): string
    {
        return TopicsController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::MODERATOR);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [self::MODERATOR];
    }

    /**
     * @param   array<int, int>  $messages  The state of each message by its id.
     */
    private function topic(int $id, int $hold, int $posts, array $messages, int $poll = 0): void
    {
        $ids = array_keys($messages);
        $this->insertRow('#__kunena_topics', [
            'id'            => $id, 'category_id' => self::CATEGORY, 'subject' => "Topic $id", 'hold' => $hold, 'posts' => $posts, 'language' => '*',
            'first_post_id' => min($ids), 'first_post_time' => 1000 + min($ids), 'first_post_userid' => self::MODERATOR,
            'last_post_id'  => max($ids), 'last_post_time' => 1000 + max($ids), 'last_post_userid' => self::MODERATOR, 'poll_id' => $poll,
        ]);

        foreach ($messages as $message => $state) {
            $this->insertRow('#__kunena_messages', [
                'id'      => $message, 'parent' => $message === min($ids) ? 0 : min($ids), 'thread' => $id, 'catid' => self::CATEGORY, 'userid' => self::MODERATOR,
                'subject' => "Topic $id", 'name' => 'Name', 'time' => 1000 + $message, 'hold' => $state, 'ip' => '', 'notified' => 1,
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $message, 'message' => "Message $message"]);
        }
    }

    public function testATopicWithOnlyAScheduledReplyIsNotApproved(): void
    {
        $this->topic(1, 1, 1, [1 => 1]);
        $this->topic(2, 1, 1, [2 => 1]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET scheduled_time = ' . (time() + 86400) . ' WHERE id = 1')->execute();

        $this->runTask('approve', self::MODERATOR, ['topics' => [1 => 1, 2 => 1]], 'post', 'site');

        $this->assertSame([1 => 1, 2 => 0], array_map(intval(...), $this->column('#__kunena_topics', 'hold')), json_encode($this->messages));
        $this->assertSame([1 => 1, 2 => 0], array_map(intval(...), $this->column('#__kunena_messages', 'hold')));
    }
    /**
     * The first message is a scheduled reply, and another reply waits for a moderator: the topic is approved with that one.
     */
    public function testATopicWithAWaitingReplyAfterAScheduledOneIsApproved(): void
    {
        $this->topic(1, 1, 2, [1 => 1, 2 => 1]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET scheduled_time = ' . (time() + 86400) . ' WHERE id = 1')->execute();

        $this->runTask('approve', self::MODERATOR, ['topics' => [1 => 1]], 'post', 'site');

        $this->assertSame([1 => 1, 2 => 0], array_map(intval(...), $this->column('#__kunena_messages', 'hold')), json_encode($this->messages));
        $this->assertSame([1 => 0], array_map(intval(...), $this->column('#__kunena_topics', 'hold')));
    }
    /**
     * Old data: the topic waits, its messages are published. The approval is the only way to show it.
     */
    public function testAWaitingTopicWhoseMessagesArePublishedIsApproved(): void
    {
        $this->topic(1, 1, 1, [1 => 0]);

        $this->runTask('approve', self::MODERATOR, ['topics' => [1 => 1]], 'post', 'site');

        $this->assertSame([1 => 0], array_map(intval(...), $this->column('#__kunena_topics', 'hold')), json_encode($this->messages));
    }
}
