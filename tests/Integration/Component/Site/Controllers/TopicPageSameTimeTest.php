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

use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionMethod;

/**
 * The page of a topic has the posts of the same second (of an import) in the order in which their places are counted (KunenaMessageHelper::getLocation()):
 * without the id they came in any order of the database, so for "newest first" in the order of their ids, and a link to one could open another page.
 */
final class TopicPageSameTimeTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheOrderIsTheOneOfThePlaces(): void
    {
        $this->user(10);

        foreach ([1, 2, 3, 4] as $id) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => 10, 'name' => 'Name', 'subject' => 'Topic', 'time' => 2000, 'hold' => 0, 'ip' => '', 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Message']);
        }

        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 4, 'language' => '*', 'first_post_id' => 1, 'last_post_id' => 4]);
        $this->runTask('post', 10, [], 'wrong', 'site');

        $load = new ReflectionMethod(KunenaMessageHelper::class, 'loadMessagesByTopic');

        foreach (['DESC' => [4, 3, 2, 1], 'ASC' => [1, 2, 3, 4]] as $order => $expected) {
            $this->assertSame($expected, array_map(static fn ($message): int => (int) $message->id, array_values($load->invoke(null, 1, 0, 10, $order, '0,1,2'))));
        }
    }
}
