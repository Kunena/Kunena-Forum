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
 * The link to the last post of a moved topic, in its old category, opened the first post of the topic.
 */
final class KunenaTopicMovedLinkTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheLinkToTheLastPostGoesToTheNewPlace(): void
    {
        $this->user(10);
        $this->setting(['messagesPerPage' => 1, 'topicLayout' => 'flat', 'defaultSort' => 'asc']);
        $times = ['first_post_time' => 1000, 'last_post_time' => 1001, 'first_post_id' => 71, 'last_post_id' => 72, 'subject' => 'Topic', 'posts' => 2];
        $this->insertRow('#__kunena_topics', ['id' => 71, 'category_id' => self::OTHER_CATEGORY] + $times);
        $this->insertRow('#__kunena_topics', ['id' => 73, 'category_id' => self::CATEGORY, 'moved_id' => 71] + $times);

        foreach ([71, 72] as $id) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => 71, 'catid' => self::OTHER_CATEGORY, 'userid' => 10, 'name' => 'Name 10', 'subject' => 'Topic', 'time' => 930 + $id, 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Text']);
        }

        // A refused task: the application of a request.
        $this->runTask('post', 10, [], 'wrong', 'site');

        $uri = KunenaTopicHelper::get(73)->getUri(null, 'last');

        $this->assertSame(['71', (string) self::OTHER_CATEGORY, '1', '72'], array_map(strval(...), [$uri->getVar('id'), $uri->getVar('catid'), $uri->getVar('limitstart'), $uri->getFragment()]));
        // The page "first unread" gives the message itself.
        $uri = KunenaTopicHelper::get(73)->getUri(null, KunenaMessageHelper::get(72));
        $this->assertSame(['71', '1', '72'], [(string) $uri->getVar('id'), (string) $uri->getVar('limitstart'), (string) $uri->getFragment()]);
        // The topic itself: its old place, which tells that it was moved.
        $this->assertSame('73', (string) KunenaTopicHelper::get(73)->getUri()->getVar('id'));
    }
}
