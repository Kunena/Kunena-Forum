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
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * Moves and deletes in topics which are not published (they wait for approval, or are in the trash).
 */
final class TopicStatesMoveTest extends ControllerTestCase
{
    private const int MODERATOR = 10;

    protected function controller(): string
    {
        return (new class () {
            protected ?string $redirect = null;

            public function split(): void
            {
                KunenaTopicHelper::get(1)->move(KunenaCategoryHelper::get(3), '2');
            }

            public function merge(): void
            {
                KunenaTopicHelper::get(1)->move(KunenaTopicHelper::get(2));
            }

            public function delete(): void
            {
                KunenaMessageHelper::get(1)->publish(KunenaForum::DELETED);
            }
        })::class;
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

    public function testAWaitingReplyOutOfATopicOfTheTrashStillWaits(): void
    {
        $this->topic(1, 3, 1, [1 => 3, 2 => 1, 3 => 1], 7);
        $this->insertRow('#__kunena_polls', ['id' => 7, 'title' => 'Poll', 'threadid' => 1]);

        $this->runTask('split', self::MODERATOR, [], '', 'site');

        $this->assertEquals([
            ['category_id' => self::CATEGORY, 'hold' => 3, 'posts' => 1, 'first_post_id' => 1, 'poll_id' => 7],
            ['category_id' => self::OTHER_CATEGORY, 'hold' => 1, 'posts' => 1, 'first_post_id' => 2, 'poll_id' => 0],
        ], $this->fetchAll('SELECT category_id, hold, posts, first_post_id, poll_id FROM #__kunena_topics ORDER BY id'));
        $this->assertSame(0, array_sum(array_map(intval(...), $this->column('#__kunena_categories', 'numTopics'))));
    }
    public function testTwoWaitingTopicsMergedCountTheirPosts(): void
    {
        $this->topic(1, 1, 1, [1 => 1]);
        $this->topic(2, 1, 1, [2 => 1]);

        $this->runTask('merge', self::MODERATOR, [], '', 'site');

        $this->assertEquals(
            [['hold' => 1, 'posts' => 2, 'first_post_id' => 1, 'last_post_id' => 2]],
            $this->fetchAll('SELECT hold, posts, first_post_id, last_post_id FROM #__kunena_topics WHERE id = 2'),
        );
        $this->assertSame(0, array_sum(array_map(intval(...), $this->column('#__kunena_categories', 'numPosts'))));
    }

    public function testADeletedPostOfAWaitingTopicIsNotCounted(): void
    {
        $this->topic(1, 1, 3, [1 => 1, 2 => 1, 3 => 1]);

        $this->runTask('delete', self::MODERATOR, [], '', 'site');

        $this->assertEquals([['hold' => 1, 'posts' => 2]], $this->fetchAll('SELECT hold, posts FROM #__kunena_topics'));
    }
}
