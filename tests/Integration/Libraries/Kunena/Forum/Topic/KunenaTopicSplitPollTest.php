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

use Exception;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Tools\KunenaTopicManager;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * A split which moves the first message of a topic with a poll into a new topic: the poll goes with it, and the poll names the new
 * topic. It still named the old topic, so the diagnostics found a topic whose poll belongs to another one (and their delete removed
 * the new topic).
 */
final class KunenaTopicSplitPollTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int CATEGORY = 2;

    private const int OTHER_CATEGORY = 3;

    /**
     * The topic which the shadows point to, with its messages.
     */
    private const int TARGET = 1;

    /**
     * The topic which waits for approval.
     */
    private const int UNAPPROVED = 5;

    /**
     * The objects of Joomla and of Kunena which the test replaces, put back after the test.
     */
    private array $saved = [];

    private ?Dispatcher $dispatcher = null;

    protected function setUp(): void
    {
        parent::setUp();

        // The finder and the topics need the framework of Joomla.
        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        // The library reads the database of the container of Joomla: that is the database of the tests here. The application
        // gives the dispatcher of the events and is a command line one (the router of Kunena needs no menu then), no plugin is
        // loaded, the configuration has the settings which the code reads, and the caches and the access which a saved category
        // clears do nothing.
        $driver     = $this->getDBDriver();
        $dispatcher = new Dispatcher();
        $this->dispatcher = $dispatcher;
        $container  = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');
        $language = $this->createStub(Language::class);
        $language->method('transliterate')->willReturnArgument(0);
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['threadsPerPage' => 20, 'ratingEnabled' => 0, 'readOnly' => 0]);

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

        $this->insertRows('#__kunena_categories', [
            ['id' => 1, 'parentid' => 0, 'name' => 'Section', 'alias' => '1-section', 'published' => 1],
            ['id' => self::CATEGORY, 'parentid' => 1, 'name' => 'Category', 'alias' => '2-category', 'published' => 1, 'numTopics' => 1, 'numPosts' => 2],
            ['id' => self::OTHER_CATEGORY, 'parentid' => 1, 'name' => 'Other', 'alias' => '3-other', 'published' => 1, 'numTopics' => 0, 'numPosts' => 0],
        ]);
        $this->insertRows('#__kunena_aliases', [
            ['alias' => '2-category', 'type' => 'catid', 'item' => self::CATEGORY],
            ['alias' => '3-other', 'type' => 'catid', 'item' => self::OTHER_CATEGORY],
        ]);

        $this->insertRow('#__kunena_topics', [
            'id' => self::TARGET, 'category_id' => self::CATEGORY, 'subject' => 'Target', 'hold' => 0, 'posts' => 2,
            'first_post_id' => 1, 'first_post_time' => 1000, 'last_post_id' => 2, 'last_post_time' => 1100,
        ]);
        $this->insertRows('#__kunena_messages', [
            ['id' => 1, 'parent' => 0, 'thread' => self::TARGET, 'catid' => self::CATEGORY, 'subject' => 'Target', 'time' => 1000, 'hold' => 0],
            ['id' => 2, 'parent' => 1, 'thread' => self::TARGET, 'catid' => self::CATEGORY, 'subject' => 'Target', 'time' => 1100, 'hold' => 0],
        ]);
        $this->insertRows('#__kunena_messages_text', [
            ['mesid' => 1, 'message' => 'First'],
            ['mesid' => 2, 'message' => 'Reply'],
            ['mesid' => 10, 'message' => 'Waits'],
        ]);

        // The topic 5 waits for approval: its message 10 too. The category does not count it.
        $this->insertRow('#__kunena_topics', [
            'id' => self::UNAPPROVED, 'category_id' => self::CATEGORY, 'subject' => 'Waits', 'hold' => 1, 'posts' => 1,
            'first_post_id' => 10, 'first_post_time' => 2000, 'last_post_id' => 10, 'last_post_time' => 2000,
        ]);
        $this->insertRow('#__kunena_messages', [
            'id' => 10, 'parent' => 0, 'thread' => self::UNAPPROVED, 'catid' => self::CATEGORY, 'subject' => 'Waits', 'time' => 2000, 'hold' => 1,
        ]);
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

            // The helpers keep the topics and the categories for the request: the next test has rows of its own.
            $this->replace(KunenaTopicHelper::class, '_instances', []);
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

    public function testThePollOfASplitFirstMessageNamesTheNewTopic(): void
    {
        $this->insertRow('#__kunena_polls', ['id' => 4, 'title' => 'Poll', 'threadid' => self::TARGET]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET poll_id = 4 WHERE id = ' . self::TARGET)->execute();

        $new = KunenaTopicHelper::get(self::TARGET)->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), [1]);

        $this->assertNotSame(self::TARGET, (int) $new->id);
        $this->assertSame([['threadid' => (int) $new->id]], array_map(static fn (array $row): array => ['threadid' => (int) $row['threadid']], $this->fetchAll('SELECT threadid FROM #__kunena_polls')));
        $this->assertSame(
            [self::TARGET => 0, (int) $new->id => 4],
            array_map(intval(...), array_column($this->fetchAll('SELECT id, poll_id FROM #__kunena_topics WHERE id IN (' . self::TARGET . ', ' . (int) $new->id . ')'), 'poll_id', 'id')),
        );
    }

    /**
     * The messages of a split are given to the search of the site again (onKunenaAfterSave, which the plugin Kunena - Finder turns
     * into the update of the index), with their new topic and category: the split moves them with SQL, and only the move of a whole
     * topic indexed its messages again, so a reply split into a closed category stayed in the results of the search of everybody.
     */
    /**
     * keep_poll (no form sends it, a request by hand) is for a split: the poll stays with the old topic. It emptied the poll of the
     * target in any move: a topic moved alone lost its poll, and a merge the poll of the target topic, in a category which the
     * moderator of the source may not moderate.
     */
    public function testKeepPollTakesNoPollAwayOutsideASplit(): void
    {
        $this->insertRow('#__kunena_polls', ['id' => 4, 'title' => 'Poll', 'threadid' => self::TARGET]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET poll_id = 4 WHERE id = ' . self::TARGET)->execute();

        KunenaTopicHelper::get(self::TARGET)->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), false, false, '', false, null, 1);

        $this->assertSame(4, (int) $this->fetchAll('SELECT poll_id FROM #__kunena_topics WHERE id = ' . self::TARGET)[0]['poll_id']);
    }

    /**
     * A sticky topic moved with a shadow: the topic stays sticky in its new category, the shadow ("Moved: ...") is no sticky topic. It
     * kept the ordering of the topic and stayed pinned at the top of the old category.
     */
    public function testTheShadowOfAStickyTopicIsNotSticky(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET ordering = 1 WHERE id = ' . self::TARGET)->execute();

        $new = KunenaTopicHelper::get(self::TARGET)->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), false, true);

        $this->assertSame(
            [self::TARGET => 0, (int) $new->id => 1],
            array_map(intval(...), array_column($this->fetchAll('SELECT id, ordering FROM #__kunena_topics WHERE id IN (' . self::TARGET . ', ' . (int) $new->id . ')'), 'ordering', 'id')),
        );
    }

    /**
     * A topic which has a shadow moves on with a shadow (or is merged): the old shadow points to the topic where the messages are. It
     * pointed to the topic which became a shadow itself, and when that one was deleted for good it pointed to nothing.
     */
    public function testAnOlderShadowPointsToTheTopicOfTheMessages(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 30, 'category_id' => self::OTHER_CATEGORY, 'subject' => 'Target', 'hold' => 0, 'moved_id' => self::TARGET]);

        $new = KunenaTopicHelper::get(self::TARGET)->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), false, true);

        $this->assertSame((int) $new->id, (int) $this->fetchAll('SELECT moved_id FROM #__kunena_topics WHERE id = 30')[0]['moved_id']);
    }

    public function testTheMessagesOfASplitAreIndexedAgainWithTheirNewCategory(): void
    {
        $saved = [];
        $this->dispatcher->addListener('onKunenaAfterSave', static function ($event) use (&$saved): void {
            [$context, $table] = [$event->getArgument(0), $event->getArgument(1)];

            if ($context === 'com_kunena.message') {
                $saved[(int) $table->id] = (int) $table->catid;
            }
        });

        KunenaTopicHelper::get(self::TARGET)->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), [2]);

        $this->assertSame([2 => self::OTHER_CATEGORY], $saved);
    }

    /**
     * "Change the subject of all replies" without another category: the search of the site found the messages by the old subject.
     */
    public function testTheMessagesWithANewSubjectAreIndexedAgain(): void
    {
        $saved = [];
        $this->dispatcher->addListener('onKunenaAfterSave', static function ($event) use (&$saved): void {
            if ($event->getArgument(0) === 'com_kunena.message') {
                $saved[(int) $event->getArgument(1)->id] = $event->getArgument(1)->subject;
            }
        });

        $topic = KunenaTopicHelper::get(self::TARGET);
        $topic->move($topic->getCategory(), false, false, 'A new subject', true);

        $ids = array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_messages WHERE thread = ' . self::TARGET . ' ORDER BY id'), 'id'));

        $this->assertGreaterThan(1, \count($ids));
        $this->assertSame(array_fill_keys($ids, 'A new subject'), $saved);
    }

    /**
     * The prune deletes and trashes topics with SQL (KunenaTopicHelper::delete() and trash()): their messages leave the search of the
     * site as before the delete of one topic (onKunenaBeforeDelete of the topic, which the plugin Kunena - Finder turns into the
     * removal of its messages). Their posts stayed in the results: deleted ones as published, and leading to a page which is gone.
     * (Next to the split: both move or remove messages with SQL.)
     */
    public function testThePrunedTopicsLeaveTheSearch(): void
    {
        $removed = [];
        $this->dispatcher->addListener('onKunenaBeforeDelete', static function ($event) use (&$removed): void {
            if ($event->getArgument(0) === 'com_kunena.topic') {
                $removed[] = (int) $event->getArgument(1)->id;
            }
        });

        // The delete removes the Joomla tags of the topics: the table is in an installation of Joomla, not in the schema of the tests.
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        try {
            KunenaTopicHelper::trash([self::UNAPPROVED]);
            KunenaTopicHelper::delete([self::TARGET]);
        } finally {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }

        $this->assertSame([self::UNAPPROVED, self::TARGET], $removed);
    }

    /**
     * A move with a shadow gives the tags of the topic to the new topic, which the readers read (the shadow is hidden in every list):
     * the tags stayed on the shadow, and the topic was in the list of none of its tags.
     */
    public function testAMoveWithAShadowKeepsTheTagsOfTheTopic(): void
    {
        $db = $this->getDBDriver();
        $db->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', core_content_id int NOT NULL DEFAULT 0, content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0, tag_date datetime NULL, type_id int NOT NULL DEFAULT 0)")->execute();

        try {
            $db->setQuery("INSERT INTO #__contentitem_tag_map (type_alias, content_item_id, tag_id) VALUES ('com_kunena.topic', " . self::TARGET . ', 7)')->execute();

            $new = KunenaTopicHelper::get(self::TARGET)->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), false, true);
            $map = $this->fetchAll("SELECT content_item_id FROM #__contentitem_tag_map WHERE type_alias = 'com_kunena.topic'");
        } finally {
            $db->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }

        $this->assertNotSame(self::TARGET, (int) $new->id);
        $this->assertSame([(int) $new->id], array_map(intval(...), array_column($map, 'content_item_id')));
    }

    /**
     * A merged topic gives its tags to the topic it is merged into, which has its messages now (a tag which both have stays once):
     * the tags stayed on the merged topic, a shadow or deleted after the merge, and the discussion was in the list of none of them.
     */
    public function testAMergedTopicGivesItsTagsToTheTarget(): void
    {
        $db = $this->getDBDriver();
        $db->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', core_content_id int NOT NULL DEFAULT 0, content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0, tag_date datetime NULL, type_id int NOT NULL DEFAULT 0, UNIQUE KEY uk (type_id, content_item_id, tag_id))")->execute();
        $this->insertRow('#__kunena_topics', [
            'id' => 9, 'category_id' => self::CATEGORY, 'subject' => 'Into', 'hold' => 0, 'posts' => 1,
            'first_post_id' => 20, 'first_post_time' => 500, 'last_post_id' => 20, 'last_post_time' => 500,
        ]);
        $this->insertRow('#__kunena_messages', ['id' => 20, 'parent' => 0, 'thread' => 9, 'catid' => self::CATEGORY, 'subject' => 'Into', 'time' => 500, 'hold' => 0]);

        try {
            // The merged topic has the tags 7 and 8, the target the tag 8.
            $db->setQuery("INSERT INTO #__contentitem_tag_map (type_alias, content_item_id, tag_id) VALUES ('com_kunena.topic', " . self::TARGET . ", 7), ('com_kunena.topic', " . self::TARGET . ", 8), ('com_kunena.topic', 9, 8)")->execute();

            KunenaTopicHelper::get(self::TARGET)->move(KunenaTopicHelper::get(9));
            $map = $this->fetchAll("SELECT content_item_id, tag_id FROM #__contentitem_tag_map WHERE type_alias = 'com_kunena.topic' ORDER BY content_item_id, tag_id");
        } finally {
            $db->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }

        $this->assertSame([[9, 7], [9, 8]], array_map(static fn ($row): array => array_map(intval(...), array_values($row)), $map));
    }

    /**
     * A merged topic gives its accepted answer to the topic it is merged into, when that one has none: all its messages are there now.
     * The answer stayed on the shadow, and the answer box was gone.
     */
    public function testAMergedTopicGivesItsAnswerToTheTarget(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET answer_id = 2 WHERE id = ' . self::TARGET)->execute();
        $this->insertRow('#__kunena_topics', [
            'id' => 9, 'category_id' => self::CATEGORY, 'subject' => 'Into', 'hold' => 0, 'posts' => 1,
            'first_post_id' => 20, 'first_post_time' => 500, 'last_post_id' => 20, 'last_post_time' => 500,
        ]);
        $this->insertRow('#__kunena_messages', ['id' => 20, 'parent' => 0, 'thread' => 9, 'catid' => self::CATEGORY, 'subject' => 'Into', 'time' => 500, 'hold' => 0]);

        KunenaTopicHelper::get(self::TARGET)->move(KunenaTopicHelper::get(9));

        $this->assertSame(2, (int) $this->fetchAll('SELECT answer_id FROM #__kunena_topics WHERE id = 9')[0]['answer_id']);
    }

    /**
     * A subscription which waits for its e-mail (1) wins over one which has had its e-mail ("first new post only": 2, until the
     * user reads the topic): the merge kept the larger number, and a user who waited for the e-mail of the target got none more.
     */
    public function testAMergeKeepsTheSubscriptionWhichWaitsForItsEmail(): void
    {
        $this->insertRow('#__kunena_topics', [
            'id' => 9, 'category_id' => self::CATEGORY, 'subject' => 'Into', 'hold' => 0, 'posts' => 1,
            'first_post_id' => 20, 'first_post_time' => 500, 'last_post_id' => 20, 'last_post_time' => 500,
        ]);
        $this->insertRow('#__kunena_messages', ['id' => 20, 'parent' => 0, 'thread' => 9, 'catid' => self::CATEGORY, 'subject' => 'Into', 'time' => 500, 'hold' => 0]);

        // 7 waits for the e-mail of the target and had it of the merged topic, 8 the other way round, 9 had it of the merged one.
        foreach ([[7, self::TARGET, 2], [7, 9, 1], [8, self::TARGET, 1], [8, 9, 2], [9, self::TARGET, 2], [9, 9, 0]] as [$user, $topic, $subscribed]) {
            $this->insertRow('#__kunena_user_topics', ['user_id' => $user, 'topic_id' => $topic, 'category_id' => self::CATEGORY, 'subscribed' => $subscribed]);
        }

        KunenaTopicHelper::get(self::TARGET)->move(KunenaTopicHelper::get(9));

        $this->assertSame(
            ['7' => 1, '8' => 1, '9' => 2],
            array_map(intval(...), array_column($this->fetchAll('SELECT user_id, subscribed FROM #__kunena_user_topics WHERE topic_id = 9 ORDER BY user_id'), 'subscribed', 'user_id')),
        );
    }

    /**
     * As another request: the topics are read from the database.
     */
    private function load(int $id): KunenaTopic
    {
        $this->replace(KunenaTopicHelper::class, '_instances', []);

        return KunenaTopicHelper::get($id);
    }

    /**
     * The same move sent twice (a double click, two moderators): the second one counted the topic again in its new category, or made a second
     * topic without a message.
     */
    public function testTheSameMoveSentTwiceIsDoneOnce(): void
    {
        $state = fn (): array => [
            $this->fetchAll('SELECT id, category_id, moved_id, posts FROM #__kunena_topics ORDER BY id'),
            $this->fetchAll('SELECT id, numTopics, numPosts FROM #__kunena_categories ORDER BY id'),
        ];

        foreach ([[[2], false], [false, true]] as [$ids, $shadow]) {
            $first  = $this->load(self::TARGET);
            $second = $this->load(self::TARGET);
            $first->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), $ids, $shadow);
            $after = $state();

            try {
                $second->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), $ids, $shadow);
            } catch (Exception) {
                // It is told that nothing was changed.
            }

            $this->assertEquals($after, $state());
        }
    }

    /**
     * A reply which was posted while the page of the moderator was open: the move wrote the count and the last post from before it.
     */
    public function testAMoveKeepsAReplyOfTheMeantime(): void
    {
        $topic = $this->load(self::TARGET);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET posts = 3, last_post_id = 20, last_post_time = 1200 WHERE id = ' . self::TARGET)->execute();
        $this->insertRow('#__kunena_messages', ['id' => 20, 'parent' => 1, 'thread' => self::TARGET, 'catid' => self::CATEGORY, 'subject' => 'Target', 'time' => 1200, 'hold' => 0]);

        $topic->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY));

        $this->assertEquals(
            [['category_id' => self::OTHER_CATEGORY, 'posts' => 3, 'last_post_id' => 20]],
            $this->fetchAll('SELECT category_id, posts, last_post_id FROM #__kunena_topics WHERE id = ' . self::TARGET),
        );
    }

    /**
     * A reply split from a sticky and solved topic is a new question: it was sticky and "solved" too.
     */
    public function testASplitIsNotStickyAndSolvedWithItsAnswerOnly(): void
    {
        $solved = KunenaTopic::ICON_SOLVED;

        foreach ([1 => [0, 0], 2 => [2, $solved]] as $answer => $expected) {
            $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET thread = ' . self::TARGET . ' WHERE id = 2')->execute();
            $this->getDBDriver()->setQuery("UPDATE #__kunena_topics SET ordering = 1, icon_id = $solved, answer_id = $answer WHERE id = " . self::TARGET)->execute();

            $new = $this->load(self::TARGET)->move(KunenaCategoryHelper::get(self::OTHER_CATEGORY), [2]);

            $this->assertEquals(
                [['ordering' => 0, 'answer_id' => $expected[0], 'icon_id' => $expected[1]]],
                $this->fetchAll('SELECT ordering, answer_id, icon_id FROM #__kunena_topics WHERE id = ' . (int) $new->id),
            );
        }
    }

    /**
     * The list of the topics in the backend was opened before the topic moved with a shadow: the shadow was moved, locked or deleted.
     */
    public function testTheToolOfTheTopicsDoesNotChangeAShadow(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 30, 'category_id' => self::CATEGORY, 'subject' => 'Target', 'hold' => 0, 'moved_id' => self::TARGET]);

        foreach (['lock', 'stick', 'move', 'trash'] as $action) {
            $this->replace(KunenaTopicHelper::class, '_instances', []);
            $this->assertSame(['done' => 0, 'failed' => 1], KunenaTopicManager::apply([30], $action, self::OTHER_CATEGORY), $action);
        }
    }
}
