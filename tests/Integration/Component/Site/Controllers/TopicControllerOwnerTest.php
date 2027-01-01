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

use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The owner of a topic wrote its first post. When that post went into the trash, the author of the next one was the author of the topic, but
 * the topic stayed in the list of the topics which the old author started, and the new one could not change the poll.
 */
final class TopicControllerOwnerTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheAuthorOfTheFirstPostIsTheOwner(): void
    {
        $this->user(42);
        $this->user(43);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 3, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => 42, 'last_post_id' => 3, 'last_post_time' => 1200, 'last_post_userid' => 42,
        ]);

        foreach ([1 => 42, 2 => 43, 3 => 42] as $id => $userid) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $id > 1 ? 1 : 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => $userid, 'name' => "Name $userid", 'subject' => 'Topic', 'ip' => '', 'time' => 900 + 100 * $id, 'hold' => 0]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Message']);
        }

        $this->insertRow('#__kunena_user_topics', ['user_id' => 42, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'posts' => 2, 'last_post_id' => 3, 'owner' => 1]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 43, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'posts' => 1, 'last_post_id' => 2, 'owner' => 0]);

        $this->runTask('post', 0, [], 'wrong', 'site');
        KunenaMessageHelper::get(1)->publish(KunenaForum::DELETED);
        $this->assertSame([[42, 1, 0], [43, 1, 1]], $this->owners());

        $this->runTask('post', 0, [], 'wrong', 'site');
        KunenaMessageHelper::get(1)->publish(KunenaForum::PUBLISHED);
        $this->assertSame([[42, 2, 1], [43, 1, 0]], $this->owners());
    }

    private function owners(): array
    {
        return array_map(
            static fn (array $row): array => array_map(intval(...), array_values($row)),
            $this->fetchAll('SELECT user_id, posts, owner FROM #__kunena_user_topics WHERE topic_id = 1 ORDER BY user_id'),
        );
    }
}
