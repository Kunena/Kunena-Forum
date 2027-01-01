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
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Joomla\Utilities\IpHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * What others do while a reply is being sent (its uploads, the spam check): another reply was not counted, and the lock or the move of a
 * moderator was undone, because the save of the topic wrote the values which it had read before.
 */
final class TopicControllerMeanwhileTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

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
            'UPDATE #__kunena_categories SET numPosts = 2 WHERE id = ' . self::CATEGORY,
        );

        $this->assertSame([1 => 3], array_map(intval(...), $this->column('#__kunena_topics', 'posts')));
        $this->assertSame(3, (int) $this->column('#__kunena_categories', 'numPosts')[self::CATEGORY]);
    }

    /**
     * Another post is deleted while the reply is sent: the number is the one which was loaded again, and it was not saved.
     */
    public function testAReplyAndADeleteOfTheSameMomentAreBothCounted(): void
    {
        $this->sql('UPDATE #__kunena_topics SET posts = 2 WHERE id = 1');
        $this->sql('UPDATE #__kunena_categories SET numPosts = 2 WHERE id = ' . self::CATEGORY);
        $this->replyWhile(
            'UPDATE #__kunena_topics SET posts = 1 WHERE id = 1',
            'UPDATE #__kunena_categories SET numPosts = 1 WHERE id = ' . self::CATEGORY,
        );

        $this->assertSame([1 => 2], array_map(intval(...), $this->column('#__kunena_topics', 'posts')));
        $this->assertSame(2, (int) $this->column('#__kunena_categories', 'numPosts')[self::CATEGORY]);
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
            $this->fetchAll('SELECT banned, posts, thankyou, karma FROM #__kunena_users WHERE userid = ' . self::AUTHOR)[0],
        );
    }

    /**
     * A moderator empties the profile of a spammer and changes the rank while the user posts: the save of the IP address wrote them back.
     */
    public function testTheProfileWhichAModeratorEmptiedStaysEmpty(): void
    {
        $this->sql("UPDATE #__kunena_users SET signature = 'Buy this', avatar = 'users/a.png', ip = '' WHERE userid = " . self::AUTHOR);
        $this->replace(IpHelper::class, 'ip', '192.0.2.7');
        $this->replyWhile("UPDATE #__kunena_users SET signature = '', avatar = '', `rank` = 5 WHERE userid = " . self::AUTHOR);

        $this->assertEquals(['signature' => '', 'avatar' => '', 'rank' => 5, 'ip' => '192.0.2.7'], $this->fetchAll('SELECT signature, avatar, `rank`, ip FROM #__kunena_users WHERE userid = ' . self::AUTHOR)[0]);
    }

    public function testTheLockOfAModeratorStays(): void
    {
        $this->replyWhile('UPDATE #__kunena_topics SET locked = 1, ordering = 1 WHERE id = 1');

        $this->assertSame(['posts' => 2, 'locked' => 1, 'ordering' => 1], array_map(intval(...), $this->fetchAll('SELECT posts, locked, ordering FROM #__kunena_topics')[0]));
    }

    public function testAMovedTopicStaysInItsNewCategory(): void
    {
        $this->replyWhile(
            'UPDATE #__kunena_topics SET category_id = ' . self::OTHER_CATEGORY,
            'UPDATE #__kunena_messages SET catid = ' . self::OTHER_CATEGORY . ' WHERE id = 1',
            'UPDATE #__kunena_categories SET numTopics = 0, numPosts = 0 WHERE id = ' . self::CATEGORY,
            'UPDATE #__kunena_categories SET numTopics = 1, numPosts = 1 WHERE id = ' . self::OTHER_CATEGORY,
        );

        $this->assertSame([1 => self::OTHER_CATEGORY], array_map(intval(...), $this->column('#__kunena_topics', 'category_id')));
        $this->assertSame([self::OTHER_CATEGORY], array_values(array_unique(array_map(intval(...), $this->column('#__kunena_messages', 'catid')))));
        $posts = array_map(intval(...), $this->column('#__kunena_categories', 'numPosts'));
        $this->assertSame([0, 2], [$posts[self::CATEGORY], $posts[self::OTHER_CATEGORY]]);
    }

    /**
     * Edit the first post; the queries run while the plugins look at it, before it is stored.
     */
    private function editWhile(string ...$queries): void
    {
        $done = false;
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaBeforeSave', function () use ($queries, &$done): void {
            $done || array_map($this->sql(...), $queries);
            $done = true;
        });
        $this->runTask('edit', self::AUTHOR, ['catid' => self::CATEGORY, 'id' => 1, 'mesid' => 1, 'subject' => 'Topic', 'message' => 'My edit'], 'post', 'site');
        $this->assertTrue($done, json_encode($this->messages));
        $this->assertSame('My edit', $this->fetchAll('SELECT message FROM #__kunena_messages_text WHERE mesid = 1')[0]['message']);
    }

    /**
     * The post which a moderator deletes while its author edits it stays deleted.
     */
    public function testAnEditDoesNotBringBackADeletedPost(): void
    {
        $this->editWhile('UPDATE #__kunena_messages SET hold = 2, deleted_time = 5000 WHERE id = 1', 'UPDATE #__kunena_topics SET hold = 2, locked = 1, posts = 7, hits = 9 WHERE id = 1');

        $this->assertEquals(['hold' => 2, 'deleted_time' => 5000], $this->fetchAll('SELECT hold, deleted_time FROM #__kunena_messages WHERE id = 1')[0]);
        $this->assertEquals(['hold' => 2, 'locked' => 1, 'posts' => 7, 'hits' => 9], $this->fetchAll('SELECT hold, locked, posts, hits FROM #__kunena_topics WHERE id = 1')[0]);
    }

    /**
     * The text of an edit stays when a moderator approves the post, which was loaded before.
     */
    public function testTheApprovalOfAPostKeepsTheEditOfItsAuthor(): void
    {
        $this->sql('UPDATE #__kunena_messages SET hold = 1 WHERE id = 1');
        $post = new KunenaMessage(['id' => 1]);
        $this->assertTrue($post->load(1));
        $this->sql("UPDATE #__kunena_messages_text SET message = 'Edited' WHERE mesid = 1");
        $this->sql("UPDATE #__kunena_messages SET modified_time = 6000, subject = 'Edited' WHERE id = 1");
        $post->hold = 0;
        $table      = $post->save();

        $this->assertTrue($table);
        $this->assertEquals(
            ['hold' => 0, 'modified_time' => 6000, 'subject' => 'Edited', 'message' => 'Edited'],
            $this->fetchAll('SELECT m.hold, m.modified_time, m.subject, t.message FROM #__kunena_messages AS m INNER JOIN #__kunena_messages_text AS t ON t.mesid = m.id WHERE m.id = 1')[0],
        );
    }

    /**
     * What a moderator or an administrator does with the topic and the category while a reply is sent.
     */
    public function testAReplyKeepsTheStatesOfItsTopicAndItsCategory(): void
    {
        $this->replyWhile(
            "UPDATE #__kunena_topics SET answer_id = 1, icon_id = 8, lock_reason = 'Done', hits = 50 WHERE id = 1",
            "UPDATE #__kunena_categories SET name = 'Renamed', locked = 1, access = 3 WHERE id = " . self::CATEGORY,
        );

        $this->assertEquals(
            ['answer_id' => 1, 'icon_id' => 8, 'lock_reason' => 'Done', 'hits' => 50, 'posts' => 2],
            $this->fetchAll('SELECT answer_id, icon_id, lock_reason, hits, posts FROM #__kunena_topics WHERE id = 1')[0],
        );
        $this->assertEquals(
            ['name' => 'Renamed', 'locked' => 1, 'access' => 3, 'numPosts' => 2],
            $this->fetchAll('SELECT name, locked, access, numPosts FROM #__kunena_categories WHERE id = ' . self::CATEGORY)[0],
        );
    }

    /**
     * A moderator deletes the topic, for good or not, or merges it into another one while a reply is sent: the reply was stored where nobody
     * sees it, and counted, and its author read that it was posted.
     */
    #[TestWith(['UPDATE #__kunena_topics SET hold = 2 WHERE id = 1', 2])]
    #[TestWith(['UPDATE #__kunena_topics SET hold = 3 WHERE id = 1', 3])]
    #[TestWith(['UPDATE #__kunena_topics SET moved_id = 7 WHERE id = 1', 0])]
    #[TestWith(['DELETE FROM #__kunena_topics WHERE id = 1', null])]
    public function testNoReplyIsStoredInATopicWhichIsGone(string $query, ?int $hold): void
    {
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaCheckSpam', function () use ($query): void {
            $this->sql($query);
        });
        $this->runTask('post', self::AUTHOR, ['catid' => self::CATEGORY, 'parentid' => 1, 'subject' => 'Re: Topic', 'message' => 'My answer'], 'post', 'site');

        $this->assertContains(['COM_KUNENA_LIB_TOPIC_NOT_EXISTS', 'error'], $this->messages);
        $this->assertCount(1, $this->fetchAll('SELECT id FROM #__kunena_messages'));
        $this->assertSame(1, (int) $this->column('#__kunena_categories', 'numPosts')[self::CATEGORY]);
        $this->assertEquals($hold, $this->column('#__kunena_topics', 'hold')[1] ?? null);
        // The text is back in the form.
        $this->assertSame('My answer', $this->userState['com_kunena.postfields']['message'] ?? null);
    }

    /**
     * A text of braces, a quote or an ampersand is a text: the edit to it deleted the post.
     */
    public function testAnEditToATextInBracesKeepsThePost(): void
    {
        $this->sql('UPDATE #__kunena_users SET moderator = 1 WHERE userid = ' . self::AUTHOR);

        foreach (['{"id": 5}', "{hello}\n{again}", '&', '"', '0'] as $text) {
            $this->runTask('edit', self::AUTHOR, ['catid' => self::CATEGORY, 'id' => 1, 'mesid' => 1, 'subject' => 'Topic', 'message' => $text], 'post', 'site');

            $this->assertEquals(
                ['hold' => 0, 'message' => $text],
                $this->fetchAll('SELECT m.hold, t.message FROM #__kunena_messages AS m INNER JOIN #__kunena_messages_text AS t ON t.mesid = m.id WHERE m.id = 1')[0],
                json_encode($this->messages),
            );
        }
    }

    public function testWhatShowsNothingIsNoText(): void
    {
        foreach (['', '&nbsp;', '<b> </b>', "\u{A0}<br />", "<script>alert(1)</script>"] as $html) {
            $this->assertFalse((new ReflectionMethod(TopicController::class, 'isVisible'))->invoke(null, $html), $html);
        }
    }

    /**
     * An edit which leaves nothing visible deletes the post, as the delete button does: it was not in the moderation log, and the author
     * was sent to a topic which he could no longer read.
     */
    public function testAPostDeletedByAnEditIsLoggedAndNotOpened(): void
    {
        // The entries are written at the end of the request.
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        $this->setting(['userDeleteMessage' => 2, 'logModeration' => 1]);
        $this->runTask('edit', self::AUTHOR, ['catid' => self::CATEGORY, 'id' => 1, 'mesid' => 1, 'subject' => 'Topic', 'message' => '[b] [/b]'], 'post', 'site');

        $this->assertSame(3, (int) $this->column('#__kunena_messages', 'hold')[1], json_encode($this->messages));
        $this->assertSame(['LOG_POST_DELETE'], array_map(static fn ($entry) => $entry->getData()['operation'], (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue()));
        $this->assertStringContainsString('view=category', (string) $this->redirect);
    }

    /**
     * A post with only a video, which shows nothing with "Video" off in the template: an edit of its subject deleted the post.
     */
    public function testAnEditOfTheSubjectKeepsAPostWhichShowsNothing(): void
    {
        $this->setting(['userDeleteMessage' => 2]);
        $text = "[b]\n[/b]";
        $this->sql("UPDATE #__kunena_messages_text SET message = '$text' WHERE mesid = 1");
        $this->runTask('edit', self::AUTHOR, ['catid' => self::CATEGORY, 'id' => 1, 'mesid' => 1, 'subject' => 'Better', 'message' => str_replace("\n", "\r\n", $text)], 'post', 'site');

        $this->assertEquals(['hold' => 0, 'subject' => 'Better'], $this->fetchAll('SELECT hold, subject FROM #__kunena_messages WHERE id = 1')[0], json_encode($this->messages));
    }

    /**
     * A moderator empties a post which is in the trash: it was "deleted" and logged a second time.
     */
    public function testAPostInTheTrashIsNotDeletedAgain(): void
    {
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        $this->setting(['logModeration' => 1, 'modSeeDeleted' => 1]);
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);

        foreach ([2, 3] as $hold) {
            $this->sql("UPDATE #__kunena_messages SET hold = $hold");
            $this->sql("UPDATE #__kunena_topics SET hold = $hold");
            $this->runTask('edit', 10, ['catid' => self::CATEGORY, 'id' => 1, 'mesid' => 1, 'subject' => 'Topic', 'message' => ''], 'post', 'site');

            $this->assertSame($hold, (int) $this->column('#__kunena_messages', 'hold')[1]);
            $this->assertContains(['COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE', 'error'], $this->messages);
        }

        $this->assertSame([], (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue());
    }
    /**
     * A plugin fails after a reply was stored (a deadlock in the index of Smart Search): the reply was in the topic but not in its counts, and
     * its author read an error.
     */
    public function testAReplyIsWholeWhenAPluginFailsAfterItsSave(): void
    {
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaAfterSave', static function (): never {
            throw new RuntimeException('Deadlock found when trying to get lock');
        });
        $this->runTask('post', self::AUTHOR, ['catid' => self::CATEGORY, 'parentid' => 1, 'subject' => 'Re: Topic', 'message' => 'My answer'], 'post', 'site');

        $this->assertCount(2, $this->fetchAll('SELECT id FROM #__kunena_messages WHERE hold = 0'), json_encode($this->messages));
        $this->assertSame(2, (int) $this->column('#__kunena_topics', 'posts')[1]);
        $this->assertSame([], array_filter($this->messages, static fn (array $message): bool => $message[1] === 'error'));
    }
}
