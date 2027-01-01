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

use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Session\KunenaSession;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A reply which waited for approval is new for a member who opened the topic while it waited: he was marked as having read the topic up to
 * that moment, and the reply is older. Not for its author, who knows his own reply.
 */
final class ApprovedReplyIsNewTest extends ControllerTestCase
{
    private const int MODERATOR = 10;

    private const int READER = 42;

    private const int AUTHOR = 43;

    protected array $settings = ['showNew' => 1, 'pubWrite' => 1];

    private string $class = TopicController::class;

    protected function controller(): string
    {
        return $this->class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::MODERATOR);
        $this->user(self::READER);
        $this->user(self::AUTHOR);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MODERATOR, 'category_id' => 0, 'role' => 2, 'params' => '']);

        $now = time();
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => $now - 300, 'first_post_userid' => self::MODERATOR,
            'last_post_id'  => 1, 'last_post_time' => $now - 300, 'last_post_userid' => self::MODERATOR,
        ]);

        foreach ([1 => [0, 0, self::MODERATOR, 300], 2 => [1, 1, self::AUTHOR, 100]] as $id => [$parent, $hold, $user, $ago]) {
            $this->insertRow('#__kunena_messages', [
                'id'   => $id, 'parent' => $parent, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => $user, 'name' => 'Name', 'subject' => 'Topic',
                'time' => $now - $ago, 'hold' => $hold, 'ip' => '', 'notified' => 1,
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }
    }

    /**
     * A page of the topic: it is marked as read, or its number of new posts is counted.
     */
    private function page(string $task, int $userid): int
    {
        $this->class = (new class () {
            public static int $unread = 0;

            protected ?string $redirect = null;

            public function open(): void
            {
                Factory::getApplication()->getIdentity()->guest = 0;
                KunenaTopicHelper::get(1)->markRead();
            }

            public function count(): void
            {
                $topic = KunenaTopicHelper::get(1);
                KunenaTopicHelper::fetchNewStatus([1 => $topic]);
                self::$unread = (int) $topic->unread;
            }
        })::class;

        $session = $this->createStub(KunenaSession::class);
        $session->method('getAllReadTime')->willReturn(time() - 86400);
        $this->replace(KunenaFactory::class, 'session', $session);
        $this->runTask($task, $userid, [], '', 'site');
        $unread      = $this->class::$unread;
        $this->class = TopicController::class;

        return $unread;
    }

    public function testTheReplyIsNewForTheReaderAndNotForItsAuthor(): void
    {
        foreach ([self::READER, self::AUTHOR] as $userid) {
            $this->page('open', $userid);
            $this->assertSame(0, $this->page('count', $userid));
        }

        $this->runTask('approve', self::MODERATOR, ['catid' => self::CATEGORY, 'id' => 1, 'mesid' => 2], 'get', 'site');
        $this->assertSame([1 => 0, 2 => 0], array_map(intval(...), $this->column('#__kunena_messages', 'hold')), json_encode($this->messages));

        $this->assertSame([1, 0], [$this->page('count', self::READER), $this->page('count', self::AUTHOR)]);

        // The page with the reply was opened.
        $this->page('open', self::READER);
        $this->assertSame(0, $this->page('count', self::READER));
    }
}
