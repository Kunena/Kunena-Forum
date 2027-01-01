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

use Joomla\CMS\Application\ConsoleApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryMonitorInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageSchedule;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * A scheduled reply (issue #9830) is published by the scheduler task when its time has come, as if its author posted it then: it is
 * counted once and becomes the last post of the topic. A reply held for review, in a category which now requires review (unless
 * its author is a moderator of it), in a locked topic (unless its author is a moderator of it) or by a banned author is not
 * published: its schedule is cleared, it waits for a moderator.
 */
final class KunenaMessageScheduleTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int CATEGORY = 2;

    private const int TOPIC = 1;

    private const int AUTHOR = 42;

    private const int FIRST = 10;

    private const int REPLY = 11;

    /**
     * The time of the run of the task (in the past of the real clock: a message is not saved with a time in the future).
     */
    private const int NOW = 1_700_000_000;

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

        // As in KunenaMessageApproveCountTest: the library reads the database of the tests through the container of Joomla, the
        // application is a command line one without plugins and without a logged-in user, the configuration has the settings which
        // the code reads. The e-mails are off (mailonline): the notification stops before it queues anything.
        $driver      = $this->getDBDriver();
        $dispatcher  = new Dispatcher();
        $container   = new Container();
        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturnCallback(static function (int $id): User {
            $user     = new User();
            $user->id = $id;

            return $user;
        });
        $joomlaConfig = new Registry(['live_site' => 'https://forum.example', 'mailonline' => 0]);
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        $container->share(UserFactoryInterface::class, static fn (): Stub => $userFactory);
        $container->share('config', static fn (): Registry => $joomlaConfig);
        $application = $this->createStub(ConsoleApplication::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');
        $application->method('getConfig')->willReturn($joomlaConfig);
        $language = $this->createStub(Language::class);
        $language->method('transliterate')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        $language->method('_')->willReturnArgument(0);

        // askEmail is on: nobody is logged in on the command line, the publication must not ask for the e-mail address.
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, [
            'threadsPerPage'        => 20,
            'ratingEnabled'         => 0,
            'readOnly'              => 0,
            'boardOffline'          => 0,
            'askEmail'              => 1,
            'floodProtection'       => 0,
            'attachmentLimit'       => 0,
            'showNew'               => 1,
            'pubWrite'              => 0,
            'sendEmails'            => 1,
            'allowSubscriptions'    => 1,
            'categorySubscriptions' => 'post',
            'topicSubscriptions'    => 'every',
            'mailModerators'        => 0,
            'mailAdministrators'    => 0,
        ]);

        // The author may read the category; he is no moderator.
        $access = $this->createStub(KunenaAccess::class);
        $access->method('getAllowedCategories')->willReturn([self::CATEGORY => self::CATEGORY]);
        $access->method('getAllowedHold')->willReturn([0]);
        $access->method('getSubscribers')->willReturn([]);

        $this->saved = [
            'categories'  => $this->replace(KunenaCategoryHelper::class, '_instances', []),
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'config'      => $this->replace(KunenaConfig::class, 'instance', $config),
            'access'      => $this->replace(KunenaAccess::class, 'instance', $access),
            'plugins'     => $this->replace(PluginHelper::class, 'plugins', []),
            'uriBase'     => $this->replace(Uri::class, 'base', []),
            'uriRoot'     => $this->replace(Uri::class, 'root', []),
            'uris'        => $this->replace(Uri::class, 'instances', []),
            'host'        => $_SERVER['HTTP_HOST'] ?? null,
        ];

        // The console application of Joomla gives the host of the site to the request (populateHttpHost()).
        $_SERVER['HTTP_HOST'] = 'forum.example';

        Factory::$container   = $container;
        Factory::$application = $application;
        Factory::$language    = $language;

        // The task runs as a guest of the command line.
        $this->saved['me']    = $this->replace(KunenaUserHelper::class, '_me', new KunenaUser(0));
        $this->saved['users'] = $this->replace(KunenaUserHelper::class, '_instances', []);

        $columns = array_column($this->fetchAll('SHOW COLUMNS FROM #__users'), 'Field');

        foreach (['registerDate' => 'datetime NOT NULL', 'lastvisitDate' => 'datetime NULL'] as $column => $type) {
            if (!\in_array($column, $columns, true)) {
                $driver->setQuery("ALTER TABLE #__users ADD $column $type")->execute();
                $this->userColumns[] = $column;
            }
        }

        $this->insertRow('#__users', ['id' => self::AUTHOR, 'name' => 'Author', 'username' => 'author', 'params' => '', 'registerDate' => '2020-01-01 00:00:00']);

        DBTestHelper::markDirty('#__kunena_user_topics');
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setMonitor(null);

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
            $this->replace(Uri::class, 'base', $this->saved['uriBase']);
            $this->replace(Uri::class, 'root', $this->saved['uriRoot']);
            $this->replace(Uri::class, 'instances', $this->saved['uris']);

            if ($this->saved['host'] === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $this->saved['host'];
            }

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
     * A published topic (in a category, not a section) with its published first post (time 1000) by the author, and his scheduled
     * reply (posted at 1100). The category requires review when $review is 1.
     */
    private function seed(int $scheduledTime, int $scheduledReview = 0, int $locked = 0, ?string $banned = null, int $review = 0): void
    {
        $this->insertRow('#__kunena_users', ['userid' => self::AUTHOR, 'posts' => 1, 'banned' => $banned]);
        $this->insertRow('#__kunena_categories', ['id' => 1, 'parentid' => 0, 'name' => 'Section', 'alias' => '1-section', 'published' => 1]);
        $this->insertRow('#__kunena_categories', [
            'id'        => self::CATEGORY,
            'parentid'  => 1,
            'name'      => 'Category',
            'alias'     => '2-category',
            'published' => 1,
            'numTopics' => 1,
            'numPosts'  => 1,
            'review'    => $review,
        ]);
        $this->insertRow('#__kunena_aliases', ['alias' => '2-category', 'type' => 'catid', 'item' => self::CATEGORY]);
        $this->insertRow('#__kunena_topics', [
            'id'                => self::TOPIC,
            'category_id'       => self::CATEGORY,
            'subject'           => 'Topic',
            'hold'              => 0,
            'locked'            => $locked,
            'posts'             => 1,
            'first_post_id'     => self::FIRST,
            'first_post_time'   => 1000,
            'first_post_userid' => self::AUTHOR,
            'last_post_id'      => self::FIRST,
            'last_post_time'    => 1000,
            'last_post_userid'  => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'posts' => 1, 'last_post_id' => self::FIRST, 'owner' => 1]);

        foreach ([[self::FIRST, 0, KunenaForum::PUBLISHED, 1000, 0, 0], [self::REPLY, self::FIRST, KunenaForum::UNAPPROVED, 1100, $scheduledTime, $scheduledReview]] as [$id, $parent, $hold, $time, $scheduled, $review]) {
            $this->insertRow('#__kunena_messages', [
                'id'               => $id,
                'parent'           => $parent,
                'thread'           => self::TOPIC,
                'catid'            => self::CATEGORY,
                'userid'           => self::AUTHOR,
                'subject'          => 'Topic',
                'time'             => $time,
                'hold'             => $hold,
                'scheduled_time'   => $scheduled,
                'scheduled_review' => $review,
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
        }
    }

    /**
     * The reply, the counters and the last post of the topic, as they are in the database.
     */
    private function state(): array
    {
        return [
            'reply'     => $this->fetchAll('SELECT hold, time, scheduled_time, scheduled_review FROM #__kunena_messages WHERE id = ' . self::REPLY),
            'topic'     => $this->fetchAll('SELECT posts, last_post_id, last_post_time FROM #__kunena_topics WHERE id = ' . self::TOPIC),
            'category'  => $this->fetchAll('SELECT numPosts FROM #__kunena_categories WHERE id = ' . self::CATEGORY),
            'usertopic' => $this->fetchAll('SELECT posts FROM #__kunena_user_topics WHERE user_id = ' . self::AUTHOR . ' AND topic_id = ' . self::TOPIC),
            'user'      => $this->fetchAll('SELECT posts FROM #__kunena_users WHERE userid = ' . self::AUTHOR),
        ];
    }

    /**
     * The state of the seed: nothing was published.
     */
    private function unpublished(int $scheduledTime, int $scheduledReview): array
    {
        return [
            'reply'     => [['hold' => 1, 'time' => 1100, 'scheduled_time' => $scheduledTime, 'scheduled_review' => $scheduledReview]],
            'topic'     => [['posts' => 1, 'last_post_id' => self::FIRST, 'last_post_time' => 1000]],
            'category'  => [['numPosts' => 1]],
            'usertopic' => [['posts' => 1]],
            'user'      => [['posts' => 1]],
        ];
    }

    /**
     * It gets the time of the run: with the time it was planned for it was never new for who read the topic in between.
     */
    public function testADueReplyIsPublishedNowAndCountedOnce(): void
    {
        $scheduled = self::NOW - 60;
        $this->seed($scheduled);
        $me = KunenaUserHelper::getMyself();

        $this->assertSame(['published' => 1, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW));

        $this->assertEquals([
            'reply'     => [['hold' => 0, 'time' => self::NOW, 'scheduled_time' => 0, 'scheduled_review' => 0]],
            'topic'     => [['posts' => 2, 'last_post_id' => self::REPLY, 'last_post_time' => self::NOW]],
            'category'  => [['numPosts' => 2]],
            'usertopic' => [['posts' => 2]],
            'user'      => [['posts' => 2]],
        ], $this->state());

        // The user who ran the task is the current user again.
        $this->assertSame($me, KunenaUserHelper::getMyself());
    }

    /**
     * The task runs in the request of another member (the lazy scheduler): the author did not see the replies of the meantime.
     */
    public function testTheTopicStaysUnreadForItsAbsentAuthor(): void
    {
        DBTestHelper::markDirty('#__kunena_user_read');
        $member        = new User();
        $member->id    = 7;
        $member->guest = 0;
        Factory::$application->method('getIdentity')->willReturn($member);
        $this->seed(self::NOW - 60);

        $this->assertSame(['published' => 1, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW));
        $this->assertSame([], $this->fetchAll('SELECT user_id, topic_id FROM #__kunena_user_read'));
    }

    /**
     * But his own reply does not make a topic new for him which he had read to its end.
     */
    public function testHisOwnReplyDoesNotMakeTheTopicNew(): void
    {
        // The last post before the reply is of 1000.
        foreach ([1500 => ['time' => self::NOW, 'message_id' => self::REPLY], 900 => ['time' => 900, 'message_id' => self::FIRST]] as $read => $expected) {
            if ($read === 900) {
                foreach (['messages', 'messages_text', 'topics', 'user_topics', 'user_read', 'users', 'categories', 'aliases'] as $table) {
                    $this->getDBDriver()->setQuery('DELETE FROM #__kunena_' . $table)->execute();
                }

                $this->replace(KunenaMessageHelper::class, '_instances', []);
                $this->replace(KunenaTopicHelper::class, '_instances', []);
                $this->replace(KunenaTopicUserHelper::class, '_instances', []);
                $this->replace(KunenaTopicUserHelper::class, '_topics', []);
            }

            $this->seed(self::NOW - 60);
            $this->insertRow('#__kunena_user_read', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'message_id' => self::FIRST, 'time' => $read]);

            $this->assertSame(['published' => 1, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW));
            $this->assertEquals([$expected], $this->fetchAll('SELECT time, message_id FROM #__kunena_user_read'));
        }
    }

    /**
     * The reply is taken in the database for the run, only while it still waits: the run reads its list first, and a reply which
     * its author deleted in the meantime was published again (one which a moderator approved, or another run published, sent its
     * e-mails a second time).
     */
    public function testAReplyDeletedAfterTheListOfTheRunIsNotPublished(): void
    {
        $this->seed(self::NOW - 60);

        // The run has the reply (as publishDue() loads it); then its author deletes it.
        $message = KunenaMessageHelper::get(self::REPLY, true);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET hold = 2, scheduled_time = 0 WHERE id = ' . self::REPLY)->execute();

        $publishOne = new ReflectionMethod(KunenaMessageSchedule::class, 'publishOne');

        $this->assertFalse($publishOne->invoke(null, $message, self::NOW));
        $this->assertSame(2, (int) $this->fetchAll('SELECT hold FROM #__kunena_messages WHERE id = ' . self::REPLY)[0]['hold']);
    }

    /**
     * In read-only mode (maintenance) the run publishes nothing and the schedule stays: the reply was taken for the run, then the
     * right to reply (none in read-only mode) failed, and the reply stayed unapproved for good, also after the maintenance.
     */
    public function testInReadOnlyModeTheScheduleStays(): void
    {
        $this->seed(self::NOW - 60);

        $config   = KunenaConfig::getInstance();
        $property = new ReflectionProperty(KunenaConfig::class, 'config');
        $values   = $property->getValue($config);
        $values['readOnly'] = 1;
        $property->setValue($config, $values);

        $this->assertSame(['published' => 0, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW));
        $this->assertEquals($this->unpublished(self::NOW - 60, 0), $this->state());
    }

    /**
     * While the forum is offline the inbox is off: a reply which was published then notified nobody, also not after it. It waits.
     */
    public function testWhileTheForumIsOfflineTheScheduleStays(): void
    {
        $this->seed(self::NOW - 60);

        $config   = KunenaConfig::getInstance();
        $property = new ReflectionProperty(KunenaConfig::class, 'config');
        $property->setValue($config, ['boardOffline' => 1] + $property->getValue($config));

        $this->assertSame(['published' => 0, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW));
        $this->assertEquals($this->unpublished(self::NOW - 60, 0), $this->state());
    }

    public function testAReplyWhichIsNotDueIsLeftAlone(): void
    {
        $this->seed(self::NOW + 3600);

        $this->assertSame(['published' => 0, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW));

        $this->assertEquals($this->unpublished(self::NOW + 3600, 0), $this->state());
    }

    public function testAReplyHeldForReviewStaysForTheModerators(): void
    {
        $this->seed(self::NOW - 60, 1);

        $this->assertSame(['published' => 0, 'skipped' => 1], KunenaMessageSchedule::publishDue(self::NOW));

        $this->assertEquals($this->unpublished(0, 0), $this->state());
    }

    public function testAReplyInALockedTopicIsNotPublished(): void
    {
        $this->seed(self::NOW - 60, 0, 1);

        $this->assertSame(['published' => 0, 'skipped' => 1], KunenaMessageSchedule::publishDue(self::NOW));

        $this->assertEquals($this->unpublished(0, 0), $this->state());
    }

    public function testAReplyOfABannedAuthorIsNotPublished(): void
    {
        $this->seed(self::NOW - 60, 0, 0, '9999-12-31 23:59:59');

        $this->assertSame(['published' => 0, 'skipped' => 1], KunenaMessageSchedule::publishDue(self::NOW));

        $this->assertEquals($this->unpublished(0, 0), $this->state());
    }

    public function testAReplyInACategoryWhichNowRequiresReviewStaysForTheModerators(): void
    {
        // The review of the category was turned on after the reply was posted (scheduled_review 0).
        $this->seed(self::NOW - 60, 0, 0, null, 1);

        $this->assertSame(['published' => 0, 'skipped' => 1], KunenaMessageSchedule::publishDue(self::NOW));

        $this->assertEquals($this->unpublished(0, 0), $this->state());
    }

    public function testAReplyOfAModeratorInACategoryWhichRequiresReviewIsPublished(): void
    {
        $scheduled = self::NOW - 60;
        $this->seed($scheduled, 0, 0, null, 1);

        // The author is a moderator of the category.
        $access = $this->createStub(KunenaAccess::class);
        $access->method('getAllowedCategories')->willReturn([self::CATEGORY => self::CATEGORY]);
        $access->method('getAllowedHold')->willReturn([0]);
        $access->method('getSubscribers')->willReturn([]);
        $access->method('isModerator')->willReturn(true);
        $this->replace(KunenaAccess::class, 'instance', $access);

        $this->assertSame(['published' => 1, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW));

        $this->assertEquals([
            'reply'     => [['hold' => 0, 'time' => self::NOW, 'scheduled_time' => 0, 'scheduled_review' => 0]],
            'topic'     => [['posts' => 2, 'last_post_id' => self::REPLY, 'last_post_time' => self::NOW]],
            'category'  => [['numPosts' => 2]],
            'usertopic' => [['posts' => 2]],
            'user'      => [['posts' => 2]],
        ], $this->state());
    }

    /**
     * A moderator may reply in a locked topic, and his form takes a scheduled reply there: the task publishes it. The lock was checked
     * on its own, so it was never published and waited unapproved, and nobody was told.
     */
    public function testAReplyOfAModeratorInALockedTopicIsPublished(): void
    {
        $scheduled = self::NOW - 60;
        $this->seed($scheduled, 0, 1);

        // The author is a moderator of the category.
        $access = $this->createStub(KunenaAccess::class);
        $access->method('getAllowedCategories')->willReturn([self::CATEGORY => self::CATEGORY]);
        $access->method('getAllowedHold')->willReturn([0]);
        $access->method('getSubscribers')->willReturn([]);
        $access->method('isModerator')->willReturn(true);
        $this->replace(KunenaAccess::class, 'instance', $access);

        $this->assertSame(['published' => 1, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW));

        $this->assertSame(0, (int) $this->state()['reply'][0]['hold']);
    }

    public function testApprovingAScheduledReplyEarlyClearsItsSchedule(): void
    {
        $this->seed(self::NOW + 3600);

        // A logged-in user approves it (only a guest is asked for his e-mail address).
        KunenaUserHelper::setMyself(KunenaUserHelper::get(self::AUTHOR));

        $this->assertTrue(KunenaMessageHelper::get(self::REPLY)->publish(KunenaForum::PUBLISHED));

        $this->assertEquals([['hold' => 0, 'time' => 1100, 'scheduled_time' => 0, 'scheduled_review' => 0]], $this->state()['reply']);

        // Nothing is left for the task.
        $this->assertSame(['published' => 0, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW + 7200));
    }

    /**
     * The database fails once while the reply is saved: the next run publishes it. Its schedule was cleared before, so it waited
     * unapproved for good. After a day it is not tried again.
     */
    public function testAReplyWhichCouldNotBeSavedIsTriedAgain(): void
    {
        $this->seed(self::NOW - 60);
        $this->failOnce();
        $this->assertSame(['published' => 0, 'skipped' => 1], KunenaMessageSchedule::publishDue(self::NOW));
        $this->assertSame([1, self::NOW - 60], [(int) $this->state()['reply'][0]['hold'], (int) $this->state()['reply'][0]['scheduled_time']]);

        $this->assertSame(['published' => 1, 'skipped' => 0], KunenaMessageSchedule::publishDue(self::NOW + 300));
        $this->assertSame(0, (int) $this->state()['reply'][0]['hold']);
    }

    public function testAReplyWhichFailsForADayWaitsForAModerator(): void
    {
        $this->seed(self::NOW - 90000);
        $this->failOnce();
        $this->assertSame(['published' => 0, 'skipped' => 1], KunenaMessageSchedule::publishDue(self::NOW));
        $this->assertSame([1, 0], [(int) $this->state()['reply'][0]['hold'], (int) $this->state()['reply'][0]['scheduled_time']]);
    }

    /**
     * The save of the message fails once (the second change of the table: the first one takes the reply for the run).
     */
    private function failOnce(): void
    {
        $this->getDBDriver()->setMonitor(new class () implements QueryMonitorInterface {
            private int $changes = 0;

            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                if (preg_match('/^\s*UPDATE\s+`?\w*kunena_messages`?\s/i', $sql) && ++$this->changes === 2) {
                    throw new RuntimeException('Deadlock found when trying to get lock');
                }
            }

            public function stopQuery(): void
            {
            }
        });
    }
    private function another(int $id, int $scheduled, int $hold, int $time): void
    {
        $this->insertRow('#__kunena_messages', [
            'id'      => $id, 'parent' => self::FIRST, 'thread' => self::TOPIC, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR,
            'subject' => 'Topic', 'time' => $time, 'hold' => $hold, 'scheduled_time' => $scheduled, 'scheduled_review' => 0,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Message $id"]);
    }

    private function order(): array
    {
        return array_map(static fn (array $row): int => (int) $row['id'], $this->fetchAll('SELECT id FROM #__kunena_messages WHERE hold = 0 ORDER BY time, id'));
    }

    /**
     * The reply which was written last is planned first, and one run of the task publishes both.
     */
    public function testTwoRepliesOfOneRunKeepThePlannedOrder(): void
    {
        $now = time();
        $this->seed($now - 60);
        $this->another(12, $now - 3600, KunenaForum::UNAPPROVED, 1200);

        $this->assertSame(['published' => 2, 'skipped' => 0], KunenaMessageSchedule::publishDue($now));
        $this->assertSame([self::FIRST, 12, self::REPLY], $this->order());
    }

    /**
     * The command line runs all the due tasks in one process, and Joomla keeps the time of its start: somebody replied during the tasks before.
     */
    public function testAReplyPublishedAfterALongTaskIsTheLastOne(): void
    {
        $this->seed(time() - 60);
        Factory::getDate();
        sleep(2);
        $posted = time() - 1;
        $this->another(12, 0, KunenaForum::PUBLISHED, $posted);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_topics SET posts = 2, last_post_id = 12, last_post_time = $posted")->execute();

        $this->assertSame(['published' => 1, 'skipped' => 0], KunenaMessageSchedule::publishDue(time()));
        $this->assertSame([self::FIRST, 12, self::REPLY], $this->order());
        $this->assertSame(self::REPLY, (int) $this->fetchAll('SELECT last_post_id FROM #__kunena_topics')[0]['last_post_id']);
    }
}
