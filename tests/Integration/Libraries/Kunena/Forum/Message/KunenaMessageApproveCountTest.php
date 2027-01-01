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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Message;

use Exception;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Integration\KunenaActivity;
use Kunena\Forum\Libraries\Tools\KunenaModerationQueue;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * Approving a message counts it once (issue #9619): the first post of an unapproved topic, which publishes the topic, and a reply in
 * a published topic add one post to the topic, the category, the user topic of the author and the author.
 */
final class KunenaMessageApproveCountTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int CATEGORY = 2;

    private const int TOPIC = 1;

    private const int AUTHOR = 42;

    /**
     * The objects of Joomla and of Kunena which the test replaces, put back after the test.
     */
    private array $saved = [];

    /**
     * The columns which were added to the table of the users of Joomla for the test.
     */
    private array $userColumns = [];

    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The messages and the topics need the framework of Joomla.
        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        // The library reads the database of the container of Joomla: that is the database of the tests here. The application
        // gives the dispatcher of the events and is a command line one, no plugin is loaded, the configuration has the settings
        // which the code reads, the caches and the access which a saved category clears do nothing, and the Joomla user of a saved
        // Kunena user is a user with its id.
        $driver      = $this->getDBDriver();
        $dispatcher  = new Dispatcher();
        $container   = new Container();
        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturnCallback(static function (int $id): User {
            $user     = new User();
            $user->id = $id;

            return $user;
        });
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        $container->share(UserFactoryInterface::class, static fn (): Stub => $userFactory);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');
        $language = $this->createStub(Language::class);
        // The texts are their keys: a stub gave null, and an exception with a null message is deprecated in PHP 8.4.
        $language->method('_')->willReturnArgument(0);
        $language->method('transliterate')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, [
            'threadsPerPage'  => 20,
            'ratingEnabled'   => 0,
            'readOnly'        => 0,
            'askEmail'        => 0,
            'floodProtection' => 0,
            'attachmentLimit' => 0,
            'showNew'         => 1,
        ]);

        // No category is cached: the topics load their category from the database. (Done first: the helper loads all the
        // categories when it is loaded, which the replaced application could not do.)
        $this->saved = [
            'categories'  => $this->replace(KunenaCategoryHelper::class, '_instances', []),
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'config'      => $this->replace(KunenaConfig::class, 'instance', $config),
            'access'      => $this->replace(KunenaAccess::class, 'instance', $this->createStub(KunenaAccess::class)),
            'plugins'     => $this->replace(PluginHelper::class, 'plugins', []),
        ];

        Factory::$container   = $container;
        Factory::$application = $application;
        Factory::$language    = $language;

        // The approval is made by a guest of the command line: the message loads its author, and the topic is not marked read. (Done
        // after the application is replaced: the helper finds the current user with it when it is loaded.)
        $this->saved['me']    = $this->replace(KunenaUserHelper::class, '_me', new KunenaUser(0));
        $this->saved['users'] = $this->replace(KunenaUserHelper::class, '_instances', []);

        // A Kunena user is loaded with the dates of the Joomla user: the columns are in the table of an installation of Joomla, not
        // in the dataset of the tests. They are there for the test only.
        $columns = array_column($this->fetchAll('SHOW COLUMNS FROM #__users'), 'Field');

        foreach (['registerDate' => 'datetime NOT NULL', 'lastvisitDate' => 'datetime NULL'] as $column => $type) {
            if (!\in_array($column, $columns, true)) {
                $driver->setQuery("ALTER TABLE #__users ADD $column $type")->execute();
                $this->userColumns[] = $column;
            }
        }

        $this->insertRow('#__users', ['id' => self::AUTHOR, 'name' => 'Author', 'username' => 'author', 'params' => '', 'registerDate' => '2020-01-01 00:00:00']);

        // The approval writes the user topics (the recount makes the missing ones): they are emptied before the next test.
        DBTestHelper::markDirty('#__kunena_user_topics');
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            Factory::$language    = $this->saved['language'];
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(KunenaAccess::class, 'instance', $this->saved['access']);
            $this->replace(PluginHelper::class, 'plugins', $this->saved['plugins']);
            $this->replace(KunenaCategoryHelper::class, '_instances', $this->saved['categories']);
            $this->replace(KunenaUserHelper::class, '_instances', $this->saved['users']);
            $this->replace(KunenaUserHelper::class, '_me', $this->saved['me']);

            // The helpers keep the messages, the topics and the user topics for the request: the next test has rows of its own.
            $this->replace(KunenaTopicHelper::class, '_instances', []);
            $this->replace(KunenaMessageHelper::class, '_instances', []);
            $this->replace(KunenaTopicUserHelper::class, '_instances', []);
            $this->replace(KunenaTopicUserHelper::class, '_topics', []);
        }

        foreach ($this->userColumns as $column) {
            $this->getDBDriver()->setQuery("ALTER TABLE #__users DROP $column")->execute();
        }

        parent::tearDown();
    }

    /**
     * Set a static property of a class and give back the value it had.
     */
    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    /**
     * The category, the topic (its first and last posts are its messages in its state) and its messages by the author ([id, parent,
     * hold, time] each), and the author with the posts which are published.
     *
     * @param   int[][]  $messages
     */
    private function seed(int $topicHold, int $topicPosts, int $numTopics, int $numPosts, array $messages): void
    {
        $this->insertRow('#__kunena_users', [
            'userid' => self::AUTHOR,
            'posts'  => \count(array_filter($messages, static fn (array $message): bool => $message[2] == KunenaForum::PUBLISHED)),
        ]);
        $this->insertRow('#__kunena_categories', [
            'id'        => self::CATEGORY,
            'parentid'  => 0,
            'name'      => 'Category',
            'alias'     => '2-category',
            'published' => 1,
            'numTopics' => $numTopics,
            'numPosts'  => $numPosts,
        ]);
        $this->insertRow('#__kunena_aliases', ['alias' => '2-category', 'type' => 'catid', 'item' => self::CATEGORY]);

        $visible   = array_filter($messages, static fn (array $message): bool => $message[2] == $topicHold);
        $first     = reset($visible);
        $last      = end($visible);

        $this->insertRow('#__kunena_topics', [
            'id'                => self::TOPIC,
            'category_id'       => self::CATEGORY,
            'subject'           => 'Topic',
            'hold'              => $topicHold,
            'posts'             => $topicPosts,
            'first_post_id'     => $first[0],
            'first_post_time'   => $first[3],
            'first_post_userid' => self::AUTHOR,
            'last_post_id'      => $last[0],
            'last_post_time'    => $last[3],
            'last_post_userid'  => self::AUTHOR,
        ]);

        foreach ($messages as [$id, $parent, $hold, $time]) {
            $this->insertRow('#__kunena_messages', [
                'id'      => $id,
                'parent'  => $parent,
                'thread'  => self::TOPIC,
                'catid'   => self::CATEGORY,
                'userid'  => self::AUTHOR,
                'subject' => 'Topic',
                'time'    => $time,
                'hold'    => $hold,
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }
    }

    /**
     * The counters of the topic, the category, the user topic of the author and the author, as they are in the database.
     */
    private function counters(): array
    {
        return [
            'topic'     => $this->fetchAll('SELECT hold, posts FROM #__kunena_topics WHERE id = ' . self::TOPIC),
            'category'  => $this->fetchAll('SELECT numTopics, numPosts FROM #__kunena_categories WHERE id = ' . self::CATEGORY),
            'usertopic' => $this->fetchAll('SELECT posts FROM #__kunena_user_topics WHERE user_id = ' . self::AUTHOR . ' AND topic_id = ' . self::TOPIC),
            'user'      => $this->fetchAll('SELECT posts FROM #__kunena_users WHERE userid = ' . self::AUTHOR),
        ];
    }

    public function testApprovingTheFirstPostOfAnUnapprovedTopicCountsItOnce(): void
    {
        // An unapproved topic (hold 1) with its unapproved first post: the category and the author do not count it yet.
        $this->seed(KunenaForum::UNAPPROVED, 1, 3, 7, [[10, 0, KunenaForum::UNAPPROVED, 1000]]);

        $this->assertTrue(KunenaMessageHelper::get(10)->publish(KunenaForum::PUBLISHED));

        $this->assertEquals([
            'topic'     => [['hold' => 0, 'posts' => 1]],
            'category'  => [['numTopics' => 4, 'numPosts' => 8]],
            'usertopic' => [['posts' => 1]],
            'user'      => [['posts' => 1]],
        ], $this->counters());
    }

    public function testApprovingTheFirstPostOfAnUnapprovedTopicWithAnUnapprovedReplyCountsThePublishedPostOnly(): void
    {
        $this->seed(KunenaForum::UNAPPROVED, 2, 3, 7, [[10, 0, KunenaForum::UNAPPROVED, 1000], [11, 10, KunenaForum::UNAPPROVED, 1100]]);

        $this->assertTrue(KunenaMessageHelper::get(10)->publish(KunenaForum::PUBLISHED));

        $this->assertEquals([
            'topic'     => [['hold' => 0, 'posts' => 1]],
            'category'  => [['numTopics' => 4, 'numPosts' => 8]],
            'usertopic' => [['posts' => 1]],
            'user'      => [['posts' => 1]],
        ], $this->counters());
    }

    public function testApprovingAReplyInAPublishedTopicAddsOnePost(): void
    {
        // A published topic with its published first post (counted by the author's topic row) and an unapproved reply.
        $this->seed(KunenaForum::PUBLISHED, 1, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::UNAPPROVED, 1100]]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'posts' => 1, 'last_post_id' => 10, 'owner' => 1]);

        $this->assertTrue(KunenaMessageHelper::get(11)->publish(KunenaForum::PUBLISHED));

        $this->assertEquals([
            'topic'     => [['hold' => 0, 'posts' => 2]],
            'category'  => [['numTopics' => 3, 'numPosts' => 8]],
            'usertopic' => [['posts' => 2]],
            'user'      => [['posts' => 2]],
        ], $this->counters());
    }

    /**
     * Deleting the last visible post of a topic takes one post off its author. The topic without a visible post is counted again (its
     * users too, from the database), and the delta of the message was taken off after that: the author lost two posts, and his row
     * of the topic had -1.
     */
    public function testDeletingTheOnlyPostOfATopicTakesOnePostOffItsAuthor(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 1, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000]]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'posts' => 1, 'last_post_id' => 10, 'owner' => 1]);

        $this->assertTrue(KunenaMessageHelper::get(10)->publish(KunenaForum::DELETED));

        $counters = $this->counters();
        $this->assertSame([['posts' => 0]], array_map(static fn (array $row): array => ['posts' => (int) $row['posts']], $counters['user']), 'The author.');
        $this->assertSame([], array_filter($counters['usertopic'], static fn (array $row): bool => (int) $row['posts'] !== 0), 'The row of the topic.');
        $this->assertEquals([['numTopics' => 2, 'numPosts' => 6]], $counters['category']);
    }

    /**
     * The permanent delete of the only message of a published topic deletes the topic and takes it out of the counters of its
     * category. The topic was marked deleted (no visible post) before it was deleted, so it was taken for one of the trash which the
     * category counts no more: the category kept the topic, its post and its last post (a link to a page which is gone).
     */
    public function testThePermanentDeleteOfTheOnlyMessageTakesTheTopicOutOfItsCategory(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 1, 1, 1, [[10, 0, KunenaForum::PUBLISHED, 1000]]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET last_topic_id = ' . self::TOPIC . ', last_post_id = 10, last_post_time = 1000 WHERE id = ' . self::CATEGORY)->execute();
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'posts' => 1, 'last_post_id' => 10, 'owner' => 1]);
        DBTestHelper::markDirty('#__kunena_messages_text');

        $this->assertTrue(KunenaMessageHelper::get(10)->delete());

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_topics'), 'The topic is deleted.');
        $this->assertEquals(
            [['numTopics' => 0, 'numPosts' => 0, 'last_topic_id' => 0, 'last_post_id' => 0]],
            $this->fetchAll('SELECT numTopics, numPosts, last_topic_id, last_post_id FROM #__kunena_categories WHERE id = ' . self::CATEGORY),
        );
    }

    /**
     * The flood limit is for the posts of the users: a message which the forum writes for them, as the report of a post (the plugin
     * of the reports), skips it. A report which came after a post of the reporter was refused: he was not counted for the hold of
     * the reported post, and no topic of the report was made.
     */
    public function testAMessageWhichSkipsTheFloodLimitIsNotRefused(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 1, 1, 1, [[10, 0, KunenaForum::PUBLISHED, time()]]);
        $config = new ReflectionProperty(KunenaConfig::class, 'config');
        $config->setValue(KunenaConfig::getInstance(), ['floodProtection' => 30] + $config->getValue(KunenaConfig::getInstance()));

        $message          = new KunenaMessage();
        $message->userid  = self::AUTHOR;
        $message->catid   = self::CATEGORY;
        $message->thread  = self::TOPIC;
        $message->parent  = 10;
        $message->subject = 'Report';
        $message->message = 'A report of a post';

        try {
            $message->check();
            $this->fail('The flood limit refuses the message of a user who has just posted.');
        } catch (Exception $e) {
            $this->assertSame(429, $e->getCode());
        }

        $message->skipFloodCheck();

        $this->assertTrue($message->check());
    }

    /**
     * The same text within five minutes is refused as a double post, also while the first one waits for approval, but not when the first one was deleted: a
     * user who deleted his reply in the wrong topic could not post it in the right one.
     */
    public function testTheTextOfADeletedPostCanBePostedAgain(): void
    {
        foreach ([[KunenaForum::PUBLISHED, true], [KunenaForum::UNAPPROVED, true], [KunenaForum::DELETED, false], [KunenaForum::TOPIC_DELETED, false]] as $id => [$hold, $refused]) {
            if (!$id) {
                $this->seed(KunenaForum::PUBLISHED, 1, 1, 1, [[10, 0, KunenaForum::PUBLISHED, time()]]);
            }

            $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET ip = '', hold = " . $hold . ' WHERE id = 10')->execute();
            $first = $this->fetchAll('SELECT m.ip, t.message FROM #__kunena_messages AS m INNER JOIN #__kunena_messages_text AS t ON t.mesid = m.id WHERE m.id = 10')[0];

            $message          = new KunenaMessage();
            $message->userid  = self::AUTHOR;
            $message->ip      = $first['ip'];
            $message->catid   = self::CATEGORY;
            $message->thread  = self::TOPIC;
            $message->parent  = 10;
            $message->subject = 'Again';
            $message->message = $first['message'];
            $message->skipFloodCheck();

            try {
                $this->assertTrue($message->check());
                $this->assertFalse($refused, "hold $hold");
            } catch (Exception $e) {
                $this->assertSame([409, true], [$e->getCode(), $refused], "hold $hold: " . $e->getMessage());
            }
        }
    }

    private function seedThreeShownPosts(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 3, 3, 7, [
            [10, 0, KunenaForum::PUBLISHED, 1000],
            [11, 10, KunenaForum::PUBLISHED, 1100],
            [12, 10, KunenaForum::PUBLISHED, 1200],
        ]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'posts' => 3, 'last_post_id' => 12, 'owner' => 1]);
    }

    /**
     * Messages read as a list (the posts a moderator ticked, the posts of a user) are made from the rows of one query. Such a
     * message did not know the state of its row: putting it in the trash took nothing off the counters.
     */
    public function testTrashingMessagesReadAsAListTakesThemOffTheCounters(): void
    {
        $this->seedThreeShownPosts();

        foreach (KunenaMessageHelper::getMessages([11, 12], 'none') as $message) {
            $this->assertTrue($message->publish(KunenaForum::DELETED));
        }

        $this->assertEquals([
            'topic'     => [['hold' => 0, 'posts' => 1]],
            'category'  => [['numTopics' => 3, 'numPosts' => 5]],
            'usertopic' => [['posts' => 1]],
            'user'      => [['posts' => 1]],
        ], $this->counters());
    }

    public function testTrashingTheMessagesOfATopicReadAsAListTakesThemOffTheCounters(): void
    {
        $this->seedThreeShownPosts();

        $messages = KunenaMessageHelper::getMessagesByTopic(KunenaTopicHelper::get(self::TOPIC), 0, 50, 'ASC', 0);

        $this->assertCount(3, $messages);

        // Every post but the first one.
        foreach (\array_slice(array_values($messages), 1) as $message) {
            $this->assertTrue($message->publish(KunenaForum::DELETED));
        }

        $this->assertEquals([
            'topic'     => [['hold' => 0, 'posts' => 1]],
            'category'  => [['numTopics' => 3, 'numPosts' => 5]],
            'usertopic' => [['posts' => 1]],
            'user'      => [['posts' => 1]],
        ], $this->counters());
    }

    /**
     * The bulk action "delete permanently" of the moderators reads the ticked posts as a list too.
     */
    public function testDeletingMessagesReadAsAListForGoodTakesThemOffTheCounters(): void
    {
        $this->seedThreeShownPosts();

        foreach (KunenaMessageHelper::getMessages([11, 12], 'none') as $message) {
            $this->assertTrue($message->delete());
        }

        $this->assertEquals([
            'topic'     => [['hold' => 0, 'posts' => 1]],
            'category'  => [['numTopics' => 3, 'numPosts' => 5]],
            'usertopic' => [['posts' => 1]],
            'user'      => [['posts' => 1]],
        ], $this->counters());
    }

    /**
     * The tool "Moderation queue" of the backend (here: the publish needs this setup). A reply which waits for approval in a
     * topic which went to the trash afterwards: approving it published the topic again, with that reply only, while its first
     * post and the other replies stayed in the trash.
     */
    public function testTheModerationQueueLeavesTheWaitingReplyOfATrashedTopic(): void
    {
        $this->seed(KunenaForum::TOPIC_DELETED, 1, 3, 7, [[10, 0, KunenaForum::TOPIC_DELETED, 1000], [11, 10, KunenaForum::UNAPPROVED, 1100]]);

        $this->assertSame(0, KunenaModerationQueue::unapprovedOnSite()['total']);
        $this->assertSame(['done' => 0, 'failed' => 1], KunenaModerationQueue::apply([11], KunenaModerationQueue::APPROVE));

        $this->assertEquals([['hold' => 3, 'posts' => 1]], $this->counters()['topic']);
        $this->assertEquals([['numTopics' => 3, 'numPosts' => 7]], $this->counters()['category']);
    }

    /**
     * The moderation queue and a reply which waits for its date (scheduled, not held for review): it is for no moderator, and
     * approving it published it at once, before the date which its author chose. One held for review stays in the queue.
     */
    public function testTheModerationQueueLeavesAScheduledReply(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 1, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::UNAPPROVED, 1100], [12, 10, KunenaForum::UNAPPROVED, 1200]]);
        $later = time() + 7 * 86400;
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET scheduled_time = $later, scheduled_review = 0 WHERE id = 11")->execute();
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET scheduled_time = $later, scheduled_review = 1 WHERE id = 12")->execute();

        $this->assertSame([12], array_map(intval(...), array_column(KunenaModerationQueue::unapprovedOnSite()['items'], 'id')));
        $this->assertSame(['done' => 0, 'failed' => 1], KunenaModerationQueue::apply([11], KunenaModerationQueue::APPROVE));
        $this->assertEquals([['hold' => 1]], $this->fetchAll('SELECT hold FROM #__kunena_messages WHERE id = 11'));
    }

    /**
     * A split (here: the test needs the setup of the messages) makes a new topic with the state of the old one: of an unapproved
     * topic, an unapproved one, which the category does not count. It counted it as a shown topic.
     */
    public function testASplitOfAnUnapprovedTopicAddsNoTopicToTheTargetCategory(): void
    {
        $this->seed(KunenaForum::UNAPPROVED, 2, 3, 7, [[10, 0, KunenaForum::UNAPPROVED, 1000], [11, 10, KunenaForum::UNAPPROVED, 1100]]);

        // A section with the category of the topic and a second category, which is empty.
        $this->insertRow('#__kunena_categories', ['id' => 1, 'parentid' => 0, 'name' => 'Section', 'alias' => '1-section', 'published' => 1]);
        $this->insertRow('#__kunena_categories', ['id' => 9, 'parentid' => 1, 'name' => 'Other', 'alias' => '9-other', 'published' => 1]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET parentid = 1 WHERE id = ' . self::CATEGORY)->execute();

        $new = KunenaTopicHelper::get(self::TOPIC)->move(KunenaCategoryHelper::get(9), [11]);

        $this->assertSame(KunenaForum::UNAPPROVED, (int) $new->hold);
        $this->assertEquals([['numTopics' => 0, 'numPosts' => 0]], $this->fetchAll('SELECT numTopics, numPosts FROM #__kunena_categories WHERE id = 9'));
    }

    /**
     * A merge into a topic in the trash: the messages were hidden with it, while the category counted them (and again when the
     * topic was restored). It is refused, and nothing changes.
     */
    public function testATopicIsNotMergedIntoATopicInTheTrash(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->insertRow('#__kunena_topics', [
            'id' => 2, 'category_id' => self::CATEGORY, 'subject' => 'Trashed', 'hold' => KunenaForum::DELETED, 'posts' => 1,
            'first_post_id' => 20, 'first_post_time' => 2000, 'first_post_userid' => self::AUTHOR,
            'last_post_id' => 20, 'last_post_time' => 2000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', ['id' => 20, 'parent' => 0, 'thread' => 2, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'subject' => 'Trashed', 'time' => 2000, 'hold' => KunenaForum::DELETED]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 20, 'message' => 'Message 20']);

        $refused = false;

        try {
            KunenaTopicHelper::get(self::TOPIC)->move(KunenaTopicHelper::get(2));
        } catch (Exception) {
            $refused = true;
        }

        $this->assertTrue($refused, 'The merge into a topic in the trash was made.');
        $this->assertEquals([['numTopics' => 3, 'numPosts' => 7]], $this->counters()['category']);
        $this->assertEquals([['thread' => 1], ['thread' => 1]], $this->fetchAll('SELECT thread FROM #__kunena_messages WHERE id IN (10, 11)'));
    }

    /**
     * A shown message read as a list and saved as it is (an edit) is not a new post.
     */
    public function testSavingAShownMessageReadAsAListAddsNoPost(): void
    {
        $this->seedThreeShownPosts();

        foreach (KunenaMessageHelper::getMessages([11, 12], 'none') as $message) {
            $this->assertTrue($message->save());
        }

        $this->assertEquals([
            'topic'     => [['hold' => 0, 'posts' => 3]],
            'category'  => [['numTopics' => 3, 'numPosts' => 7]],
            'usertopic' => [['posts' => 3]],
            'user'      => [['posts' => 3]],
        ], $this->counters());
    }

    /**
     * The time of the delete of the messages, as it is in the database.
     */
    private function deletedTimes(): array
    {
        return array_column($this->fetchAll('SELECT id, deleted_time FROM #__kunena_messages ORDER BY id'), 'deleted_time', 'id');
    }

    /**
     * A message in the trash keeps the time of its delete when it is saved again (an edit of a moderator, a move). The save took
     * the time away from a message deleted with its topic (state 3), and from a deleted one (state 2) read from the database (its
     * state is text then): the task which empties the trash removed such a message for good at its next run, whatever the age.
     */
    public function testASavedMessageOfTheTrashKeepsTheTimeOfItsDelete(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 1, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::DELETED, 1100], [12, 10, KunenaForum::TOPIC_DELETED, 1200]]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET deleted_time = 5000 WHERE id IN (11, 12)')->execute();

        foreach ([11, 12] as $id) {
            $message          = KunenaMessageHelper::get($id);
            $message->subject = 'Changed';
            $this->assertTrue($message->save());
        }

        $this->assertEquals([10 => 0, 11 => 5000, 12 => 5000], $this->deletedTimes());
    }

    /**
     * A new topic whose first post is refused by the check of the message (the same text again within 5 minutes, the flood
     * protection) is deleted again. The topic was saved first and deleted only when the save returned false, but the check
     * throws: every refused double post left a topic without a post in the table.
     */
    public function testANewTopicWhoseFirstPostIsRefusedIsDeleted(): void
    {
        // The texts are their keys, to know the refusal.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('transliterate')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        Factory::$language = $language;

        // The post of the author a moment ago, and the same text (from the same address) as the first post of a new topic. The
        // category of the test is given: it has no category to send its new topics to, which the test cannot load.
        $this->seed(KunenaForum::PUBLISHED, 1, 1, 1, [[10, 0, KunenaForum::PUBLISHED, time()]]);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET ip = '' WHERE id = 10")->execute();

        [$topic, $message] = KunenaCategoryHelper::get(self::CATEGORY)->newTopic(['subject' => 'Again', 'message' => 'Message 10'], KunenaUserHelper::get(self::AUTHOR));
        $message->ip        = '';
        $message->catid     = self::CATEGORY;
        $topic->category_id = self::CATEGORY;

        try {
            $message->save();
            $this->fail('The same text again is refused.');
        } catch (Exception $e) {
            $this->assertSame('COM_KUNENA_POST_DUPLICATE_IGNORED', $e->getMessage());
        }

        $this->assertSame([self::TOPIC], array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_topics ORDER BY id'), 'id')));
    }

    /**
     * The name of the author which a message keeps is his name as it is. It was kept escaped for HTML ("Tom &amp; Jerry"), and
     * escaped again where the kept name is shown: the post of a user who was deleted, the API, a feed.
     */
    public function testTheNameKeptOnAMessageIsNotEscaped(): void
    {
        $name = $this->getDBDriver()->quote('Tom & "Jerry"');
        $this->getDBDriver()->setQuery("UPDATE #__users SET name = $name, username = $name WHERE id = " . self::AUTHOR)->execute();
        $this->seed(KunenaForum::PUBLISHED, 1, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000]]);

        $message          = KunenaMessageHelper::get(10);
        $message->subject = 'Changed';
        $this->assertTrue($message->save());

        $this->assertSame('Tom & "Jerry"', $this->fetchAll('SELECT name FROM #__kunena_messages WHERE id = 10')[0]['name']);
    }

    /**
     * An anonymous post of a member does not keep his name. The name of a post without an author which is the name of a user is
     * replaced, but the form gave the name of the member escaped for HTML ("Tom &amp; Jerry"): it was the name of no user, so it
     * stayed on the anonymous post and named its author. (The controller gives the name as it is now: its code is read.)
     */
    public function testAnAnonymousPostDoesNotKeepTheNameOfItsAuthor(): void
    {
        $name = $this->getDBDriver()->quote('Tom & Jerry');
        $this->getDBDriver()->setQuery("UPDATE #__users SET name = $name WHERE id = " . self::AUTHOR)->execute();
        $this->seed(KunenaForum::PUBLISHED, 1, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000]]);

        // The post of the member, made anonymous, with his name as the form gives it now.
        $message         = KunenaMessageHelper::get(10);
        $message->userid = 0;
        $message->name   = 'Tom & Jerry';
        $message->check();

        $this->assertNotSame('Tom & Jerry', $message->name);

        // What the form gave before: the escaped name, which is the name of no user and stayed.
        $message->name = 'Tom &amp; Jerry';
        $message->check();

        $this->assertSame('Tom &amp; Jerry', $message->name);

        $controller = Files::read('src/site/src/Controllers/TopicController.php');

        $this->assertSame(2, substr_count($controller, "getString('authorname', \$this->me->getName('', false))"));
        $this->assertStringNotContainsString("getString('authorname', \$this->me->getName())", $controller);
    }

    /**
     * A reply which comes back from the trash tells the integrations (points, activity streams) about a restore: it told them about
     * a new reply again, so its author got the points and its subscribers the notification once more at every restore.
     */
    public function testARestoredReplyIsNoNewReplyForTheIntegrations(): void
    {
        $this->seedThreeShownPosts();

        $activity = new class () extends KunenaActivity {
            public array $calls = [];

            public function __construct()
            {
            }

            public function __call(string $method, array $arguments)
            {
                $this->calls[] = $method;

                return null;
            }
        };
        $saved = $this->replace(KunenaActivity::class, 'instance', $activity);

        try {
            $this->assertTrue(KunenaMessageHelper::get(11)->publish(KunenaForum::DELETED));
            $this->replace(KunenaMessageHelper::class, '_instances', []);
            $this->assertTrue(KunenaMessageHelper::get(11)->publish(KunenaForum::PUBLISHED));
        } finally {
            $this->replace(KunenaActivity::class, 'instance', $saved);
        }

        $this->assertSame(['onAfterDelete', 'onAfterUndelete'], $activity->calls);
    }

    /**
     * A reply which waited for its approval again (an edit in a category with review) and is approved is no new reply either.
     */
    public function testAReplyWhichIsApprovedAgainIsNoNewReplyForTheIntegrations(): void
    {
        $this->seedThreeShownPosts();
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET notified = 1')->execute();

        $this->assertSame(['onAfterDelete', 'onAfterUndelete'], $this->activitiesOf(function (): void {
            KunenaMessageHelper::get(11)->publish(KunenaForum::UNAPPROVED);
            $this->replace(KunenaMessageHelper::class, '_instances', []);
            KunenaMessageHelper::get(11)->publish(KunenaForum::PUBLISHED);
        }));
    }

    /**
     * The approval of a whole topic gives the points and the entries of its posts, as the approval of one post does.
     */
    public function testTheApprovalOfATopicTellsTheIntegrationsItsNewPosts(): void
    {
        $this->seed(KunenaForum::UNAPPROVED, 2, 3, 7, [[10, 0, KunenaForum::UNAPPROVED, 1000], [11, 10, KunenaForum::UNAPPROVED, 1100], [12, 10, KunenaForum::UNAPPROVED, 1200]]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET notified = 1 WHERE id = 12')->execute();

        $this->assertSame(['onAfterPost', 'onAfterReply'], $this->activitiesOf(fn () => $this->assertTrue(KunenaTopicHelper::get(self::TOPIC)->publish(KunenaForum::PUBLISHED))));
    }

    /**
     * A topic which is deleted for good leaves the activity streams, wherever it is deleted: only the list of the topics told them.
     */
    public function testADeletedTopicTellsTheIntegrations(): void
    {
        $this->seedThreeShownPosts();

        $this->assertSame(['onAfterDeleteTopic'], $this->activitiesOf(fn () => $this->assertTrue(KunenaTopicHelper::get(self::TOPIC)->delete(false))));
    }

    /**
     * The number of posts of a topic in the trash follows the delete of one of them for good.
     */
    public function testAPostDeletedOutOfATrashedTopicIsNotCounted(): void
    {
        $this->seed(KunenaForum::TOPIC_DELETED, 3, 3, 7, [[10, 0, KunenaForum::TOPIC_DELETED, 1000], [11, 10, KunenaForum::TOPIC_DELETED, 1100], [12, 10, KunenaForum::TOPIC_DELETED, 1200]]);
        KunenaMessageHelper::get(12)->delete();

        $this->assertSame(2, (int) $this->fetchAll('SELECT posts FROM #__kunena_topics WHERE id = ' . self::TOPIC)[0]['posts']);
    }

    /**
     * What the integrations are told while something is done.
     */
    private function activitiesOf(callable $do): array
    {
        $activity = new class () extends KunenaActivity {
            public array $calls = [];

            public function __construct()
            {
            }

            public function __call(string $method, array $arguments)
            {
                $this->calls[] = $method;

                return null;
            }
        };
        $saved = $this->replace(KunenaActivity::class, 'instance', $activity);

        try {
            $do();
        } finally {
            $this->replace(KunenaActivity::class, 'instance', $saved);
        }

        return $activity->calls;
    }

    private function files(): int
    {
        return (int) $this->fetchAll('SELECT attachments FROM #__kunena_topics WHERE id = ' . self::TOPIC)[0]['attachments'];
    }

    /**
     * The number of the files of a topic (the paperclip of the lists) follows its visible posts: it stayed when a post went into the trash
     * and when one was approved, and the delete for good of a post of the trash took its files off once more.
     */
    public function testTheNumberOfFilesFollowsTheVisiblePosts(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET attachments = 3')->execute();
        DBTestHelper::markDirty('#__kunena_messages_text');

        foreach ([10, 11, 11] as $message) {
            $this->insertRow('#__kunena_attachments', ['mesid' => $message, 'userid' => self::AUTHOR, 'filename' => 'a.txt', 'folder' => '']);
        }

        // Each step is a request of its own.
        $message = function (): KunenaMessage {
            $this->replace(KunenaTopicHelper::class, '_instances', []);
            $this->replace(KunenaMessageHelper::class, '_instances', []);

            return KunenaMessageHelper::get(11);
        };

        $message()->publish(KunenaForum::DELETED);
        $this->assertSame(1, $this->files(), 'in the trash');
        $message()->publish(KunenaForum::PUBLISHED);
        $this->assertSame(3, $this->files(), 'restored');
        $message()->publish(KunenaForum::DELETED);
        $message()->delete();
        $this->assertSame(1, $this->files(), 'deleted for good');
    }

    /**
     * The replies which wait for their date do not go out with the approval of their topic: they were published at once, and nobody was told.
     */
    public function testTheApprovalOfATopicKeepsItsScheduledReplies(): void
    {
        $this->seed(KunenaForum::UNAPPROVED, 3, 3, 7, [[10, 0, KunenaForum::UNAPPROVED, 1000], [11, 10, KunenaForum::UNAPPROVED, 1100], [12, 10, KunenaForum::UNAPPROVED, 1200]]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET scheduled_time = 2000000000 WHERE id = 11')->execute();

        KunenaTopicHelper::get(self::TOPIC)->publish(KunenaForum::PUBLISHED);

        $this->assertEquals([['id' => 10, 'hold' => 0], ['id' => 11, 'hold' => 1], ['id' => 12, 'hold' => 0]], $this->fetchAll('SELECT id, hold FROM #__kunena_messages ORDER BY id'));
    }

    /**
     * The post of a deleted user keeps the name of its author when a moderator deletes or restores it: the name was gone for good.
     */
    public function testThePostOfADeletedUserKeepsItsName(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET userid = 999999, name = 'Bob' WHERE id = 11")->execute();

        KunenaMessageHelper::get(11)->publish(KunenaForum::DELETED);

        $this->assertSame([['name' => 'Bob']], $this->fetchAll('SELECT name FROM #__kunena_messages WHERE id = 11'));
    }

    /**
     * The clean-up of a user trashes his messages, then deletes their files with their tags, which saves the same message again: each
     * save took the post off the counts.
     */
    public function testASecondSaveOfATrashedMessageCountsNothing(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'posts' => 2, 'last_post_id' => 11, 'owner' => 1]);

        $message = KunenaMessageHelper::get(11);

        $this->assertTrue($message->publish(KunenaForum::DELETED));
        $trashed = $this->counters();
        $this->assertEquals([['numTopics' => 3, 'numPosts' => 6]], $trashed['category']);

        $this->assertTrue($message->save());
        $this->assertEquals($trashed, $this->counters());

        // Its restore counts it once more, and no save after that.
        $this->assertTrue($message->publish(KunenaForum::PUBLISHED));
        $this->assertTrue($message->save());
        $this->assertEquals([['numTopics' => 3, 'numPosts' => 7]], $this->counters()['category']);
    }

    /**
     * A tool which deletes a file of a post takes it off the topic and its tag out of the text; a post which is nothing but the file stays.
     */
    public function testAToolDeletesAFileWithItsTag(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->insertRows('#__kunena_attachments', [
            ['id' => 5, 'mesid' => 10, 'userid' => self::AUTHOR, 'filename' => 'a.txt', 'folder' => '', 'inline' => 1],
            ['id' => 6, 'mesid' => 11, 'userid' => self::AUTHOR, 'filename' => 'b.txt', 'folder' => '', 'inline' => 1],
        ]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET attachments = 2')->execute();
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages_text SET message = 'See [attachment=5]a.txt[/attachment] here' WHERE mesid = 10")->execute();
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages_text SET message = '[attachment=6]b.txt[/attachment]' WHERE mesid = 11")->execute();

        $this->replace(KunenaUserHelper::class, '_me', KunenaUserHelper::get(self::AUTHOR));

        $this->assertTrue(KunenaAttachmentHelper::deleteWithTag(KunenaAttachmentHelper::get(5)));
        $this->assertSame(1, $this->files());
        $this->assertStringNotContainsString('attachment', $this->fetchAll('SELECT message FROM #__kunena_messages_text WHERE mesid = 10')[0]['message']);

        KunenaAttachmentHelper::deleteWithTag(KunenaAttachmentHelper::get(6));
        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_attachments'));
        $this->assertCount(2, $this->fetchAll('SELECT id FROM #__kunena_messages'));
    }

    /**
     * The clean-up of a user loads him, deletes his posts for good (with their thank yous), then empties his profile or bans him: that
     * save wrote the old number of thank yous back.
     */
    public function testTheThankYousOfADeletedPostDoNotComeBackWithASaveOfItsAuthor(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->insertRow('#__kunena_thankyou', ['postid' => 11, 'userid' => 7, 'targetuserid' => self::AUTHOR, 'time' => '2026-01-01 00:00:00']);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_users SET thankyou = 1')->execute();

        $author = KunenaUserHelper::get(self::AUTHOR);
        $this->assertSame(1, (int) $author->thankyou);

        $this->assertTrue(KunenaMessageHelper::get(11)->delete());

        $this->assertSame([['thankyou' => 0]], array_map(static fn (array $row): array => ['thankyou' => (int) $row['thankyou']], $this->fetchAll('SELECT thankyou FROM #__kunena_users')));
        $this->assertSame(0, (int) $author->thankyou, 'The next save of the author writes this number.');
    }

    /**
     * A reply which was approved with its topic, and waits for its approval again after an edit, is no new reply: its author got the points twice.
     */
    public function testAReplyWhichWasApprovedWithItsTopicIsNoNewReplyLater(): void
    {
        $this->seed(KunenaForum::UNAPPROVED, 2, 3, 7, [[10, 0, KunenaForum::UNAPPROVED, 1000], [11, 10, KunenaForum::UNAPPROVED, 1100]]);
        $this->assertTrue(KunenaTopicHelper::get(self::TOPIC)->publish(KunenaForum::PUBLISHED));
        $this->replace(KunenaMessageHelper::class, '_instances', []);

        $this->assertSame(['onAfterDelete', 'onAfterUndelete'], $this->activitiesOf(function (): void {
            KunenaMessageHelper::get(11)->publish(KunenaForum::UNAPPROVED);
            $this->replace(KunenaMessageHelper::class, '_instances', []);
            KunenaMessageHelper::get(11)->publish(KunenaForum::PUBLISHED);
        }));
        $this->assertSame(['0', '1'], array_map(strval(...), array_column($this->fetchAll('SELECT notified FROM #__kunena_messages ORDER BY id'), 'notified')), 'The mail of the new topic is still to be sent.');
    }
    /**
     * The post of a guest whose name was registered later keeps it when a moderator saves the post: its author was "Anonymous" for good.
     */
    public function testThePostOfAGuestKeepsItsNameWhenTheNameIsRegisteredLater(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 1, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000]]);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET userid = 0, name = 'Author' WHERE id = 10")->execute();
        KunenaMessageHelper::cleanup();

        $message = KunenaMessageHelper::get(10);
        $message->check();
        $this->assertSame('Author', $message->name);

        // Another name of a member is refused as before.
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET name = 'Visitor' WHERE id = 10")->execute();
        $message->load();
        $message->name = 'Author';
        $message->check();
        $this->assertNotSame('Author', $message->name);
    }

    /**
     * Deleted for good by two requests at once (a double click on a list of posts): the second one took the post off the topic again, and a
     * topic without a post in its count was deleted, with the posts which nobody had chosen.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testAPostWhichAnotherRequestDeletedIsNotTakenOffAgain(bool $forGood): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 3, 7, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'posts' => 2, 'last_post_id' => 11, 'owner' => 1]);

        // This request has read the post and its topic, then the other one is made.
        $second = KunenaMessageHelper::get(11);
        $second->getTopic()->getCategory();
        $caches = [];

        foreach ([KunenaCategoryHelper::class, KunenaTopicHelper::class, KunenaMessageHelper::class, KunenaTopicUserHelper::class] as $class) {
            $caches[$class] = $this->replace($class, '_instances', []);
        }

        $first = KunenaMessageHelper::get(11);
        $this->assertNotSame($second, $first);
        $this->assertTrue($forGood ? $first->delete() : $first->publish(KunenaForum::DELETED));

        foreach ($caches as $class => $instances) {
            $this->replace($class, '_instances', $instances);
        }

        $this->assertTrue($second->delete());

        $this->assertSame([['id' => 10]], array_map(static fn (array $row): array => ['id' => (int) $row['id']], $this->fetchAll('SELECT id FROM #__kunena_messages')));
        $this->assertEquals([['hold' => 0, 'posts' => 1]], $this->counters()['topic']);
        $this->assertEquals([['numTopics' => 3, 'numPosts' => 6]], $this->counters()['category']);
    }
}
