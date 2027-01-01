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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic;

use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A reply of a guest counted all authors of the topic again, over all their topics: seconds in a big topic, while no member has a post more.
 */
final class KunenaTopicGuestPostCountTest extends ControllerTestCase
{
    private const int MEMBER = 20;

    protected array $settings = ['pubWrite' => 1];

    protected function controller(): string
    {
        return TopicController::class;
    }

    private function message(int $id, int $userid, int $hold): void
    {
        $this->insertRow('#__kunena_messages', [
            'id'   => $id, 'parent' => $id > 1 ? 1 : 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => $userid, 'name' => 'Name', 'subject' => 'Topic',
            'time' => 1000 + $id, 'hold' => $hold, 'ip' => '',
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Message']);
    }

    /**
     * Topic 1 starts with a post of this user; the number of posts of the member in it is a wrong one (7), which a recount repairs.
     */
    private function topic(int $starter): void
    {
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 2, 'language' => '*', 'first_post_id' => 1,
            'first_post_time' => 1001, 'first_post_userid' => $starter, 'last_post_id' => 2, 'last_post_time' => 1002, 'last_post_userid' => self::MEMBER,
        ]);
        $this->message(1, $starter, 0);
        $this->message(2, self::MEMBER, 0);
        $this->message(3, 0, 1);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::MEMBER, 'topic_id' => 1, 'category_id' => self::CATEGORY, 'posts' => 7, 'last_post_id' => 2, 'owner' => 0]);
        $this->runTask('post', 0, [], 'wrong', 'site');
    }

    private function row(): array
    {
        return array_map(intval(...), $this->fetchAll('SELECT posts, owner FROM #__kunena_user_topics WHERE user_id = ' . self::MEMBER)[0]);
    }

    public function testTheReplyOfAGuestCountsNoMemberAgain(): void
    {
        $this->topic(self::MEMBER);
        KunenaMessageHelper::get(3)->publish(0);

        $this->assertSame(3, (int) $this->column('#__kunena_topics', 'posts')[1]);
        $this->assertSame(3, (int) $this->column('#__kunena_topics', 'last_post_id')[1]);
        $this->assertSame(['posts' => 7, 'owner' => 0], $this->row());
    }

    /**
     * The first post of a guest goes into the trash: the member is the owner now.
     */
    public function testTheNewOwnerOfTheTopicIsCounted(): void
    {
        $this->topic(0);
        KunenaMessageHelper::get(1)->publish(2);

        $this->assertSame(2, (int) $this->column('#__kunena_topics', 'first_post_id')[1]);
        $this->assertSame(['posts' => 1, 'owner' => 1], $this->row());
        $this->assertSame(1, (int) KunenaTopicHelper::get(1)->posts);
    }

    /**
     * A member makes his post anonymous: the topic is no longer in the lists of his profile, which told who wrote it.
     */
    public function testThePostWhichIsMadeAnonymousIsNoLongerCountedForItsAuthor(): void
    {
        $this->topic(self::MEMBER);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_users SET posts = 2 WHERE userid = ' . self::MEMBER)->execute();

        foreach ([1, 2] as $id) {
            $message = KunenaMessageHelper::get($id);
            $message->makeAnonymous(self::MEMBER);
            $message->save();
        }

        $this->assertSame([], $this->fetchAll('SELECT posts FROM #__kunena_user_topics WHERE posts > 0 OR owner = 1'));
        $this->assertSame(0, (int) $this->fetchAll('SELECT posts FROM #__kunena_users WHERE userid = ' . self::MEMBER)[0]['posts']);
    }
}
