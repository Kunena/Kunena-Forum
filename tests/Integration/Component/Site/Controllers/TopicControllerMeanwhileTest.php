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

use Joomla\CMS\Factory;
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * What others do while a reply is being sent (its uploads, the spam check): another reply was not counted, and the lock or the move of a
 * moderator was undone, because the save of the topic wrote the values which it had read before.
 */
class TopicControllerMeanwhileTest extends ControllerTestCase
{
    private const AUTHOR = 42;

    protected array $settings = ['pubWrite' => 1, 'quickReply' => 1, 'floodProtection' => 0];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The file of the parser loads its library.
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::AUTHOR);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', [
            'id'   => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author', 'subject' => 'Topic',
            'time' => 1000, 'hold' => 0, 'ip' => '', 'notified' => 1,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
        $this->sql('UPDATE #__kunena_categories SET numTopics = 1, numPosts = 1 WHERE id = ' . self::CATEGORY);
    }

    private function sql(string $query): void
    {
        $this->getDBDriver()->setQuery($query)->execute();
    }

    /**
     * Post a reply; the queries run while the spam check looks at it.
     */
    private function replyWhile(string ...$queries): void
    {
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaCheckSpam', function () use ($queries): void {
            array_map($this->sql(...), $queries);
        });
        $this->runTask('post', self::AUTHOR, ['catid' => self::CATEGORY, 'parentid' => 1, 'subject' => 'Re: Topic', 'message' => 'My answer'], 'post', 'site');
        $this->assertCount(1, $this->fetchAll("SELECT id FROM #__kunena_messages WHERE parent = 1 AND id > 1"), json_encode($this->messages));
    }

    public function testAnotherReplyIsCounted(): void
    {
        $this->replyWhile(
            'UPDATE #__kunena_topics SET posts = 2 WHERE id = 1',
            'UPDATE #__kunena_categories SET numPosts = 2 WHERE id = ' . self::CATEGORY
        );

        $this->assertSame([1 => 3], array_map('intval', $this->column('#__kunena_topics', 'posts')));
        $this->assertSame(3, (int) $this->column('#__kunena_categories', 'numPosts')[self::CATEGORY]);
    }

    /**
     * A ban, a thank you and another post of the author, while his reply is sent: the save of his number of posts took them back.
     */
    public function testWhatChangedForTheAuthorStays(): void
    {
        $this->sql('UPDATE #__kunena_users SET posts = 5, thankyou = 1, karma = 1 WHERE userid = ' . self::AUTHOR);
        $this->replyWhile("UPDATE #__kunena_users SET banned = '9999-12-31 23:59:59', posts = 6, thankyou = 2, karma = 2 WHERE userid = " . self::AUTHOR);

        $this->assertEquals(
            ['banned' => '9999-12-31 23:59:59', 'posts' => 7, 'thankyou' => 2, 'karma' => 2],
            $this->fetchAll('SELECT banned, posts, thankyou, karma FROM #__kunena_users WHERE userid = ' . self::AUTHOR)[0]
        );
    }

    public function testTheLockOfAModeratorStays(): void
    {
        $this->replyWhile('UPDATE #__kunena_topics SET locked = 1, ordering = 1 WHERE id = 1');

        $this->assertSame(['posts' => 2, 'locked' => 1, 'ordering' => 1], array_map('intval', $this->fetchAll('SELECT posts, locked, ordering FROM #__kunena_topics')[0]));
    }

    public function testAMovedTopicStaysInItsNewCategory(): void
    {
        $this->replyWhile(
            'UPDATE #__kunena_topics SET category_id = ' . self::OTHER_CATEGORY,
            'UPDATE #__kunena_messages SET catid = ' . self::OTHER_CATEGORY . ' WHERE id = 1',
            'UPDATE #__kunena_categories SET numTopics = 0, numPosts = 0 WHERE id = ' . self::CATEGORY,
            'UPDATE #__kunena_categories SET numTopics = 1, numPosts = 1 WHERE id = ' . self::OTHER_CATEGORY
        );

        $this->assertSame([1 => self::OTHER_CATEGORY], array_map('intval', $this->column('#__kunena_topics', 'category_id')));
        $this->assertSame([self::OTHER_CATEGORY], array_values(array_unique(array_map('intval', $this->column('#__kunena_messages', 'catid')))));
        $posts = array_map('intval', $this->column('#__kunena_categories', 'numPosts'));
        $this->assertSame([0, 2], [$posts[self::CATEGORY], $posts[self::OTHER_CATEGORY]]);
    }
}
