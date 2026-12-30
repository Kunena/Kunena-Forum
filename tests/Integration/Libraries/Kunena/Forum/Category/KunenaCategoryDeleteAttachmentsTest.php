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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Category;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\PrepareStatementFailureException;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Integration\KunenaActivity;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;
use Joomla\Database\DatabaseDriver;
use PHPUnit\Framework\MockObject\Stub;

/**
 * A deleted category (the categories of the backend) takes the files of its messages with it. KunenaCategory::delete() removed the
 * topics, messages, texts, polls... but not the files (a note: "delete attachments"): their rows stayed without a message, and the
 * files on the disk, reachable by their address without the protection.
 */
class KunenaCategoryDeleteAttachmentsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int CATEGORY = 2;

    private const int OTHER_CATEGORY = 3;

    /**
     * The topic which the shadows point to, with its messages.
     */
    private const int TARGET = 1;

    /**
     * The objects of Joomla and of Kunena which the test replaces, put back after the test.
     */
    private array $saved = [];

    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The helper of the attachments keeps them for the request: each test has rows of its own (another test used the same ids).
        foreach (['_instances', '_messages', '_messagesLoaded'] as $cache) {
            (new ReflectionProperty(KunenaAttachmentHelper::class, $cache))->setValue(null, []);
        }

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
        $container  = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        // The Joomla user of a saved Kunena user (the flag of a moderator is saved after the delete): a user with its id.
        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturnCallback(static function (int $id): User {
            $user     = new User();
            $user->id = $id;

            return $user;
        });
        $container->share(UserFactoryInterface::class, static fn (): Stub => $userFactory);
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
            ['id' => self::CATEGORY, 'parentid' => 0, 'name' => 'Category', 'alias' => '2-category', 'published' => 1, 'numTopics' => 1, 'numPosts' => 1],
            ['id' => self::OTHER_CATEGORY, 'parentid' => 0, 'name' => 'Other', 'alias' => '3-other', 'published' => 1],
        ]);
        $this->insertRow('#__kunena_aliases', ['alias' => '2-category', 'type' => 'catid', 'item' => self::CATEGORY]);

        $this->topic(self::TARGET, 0, 0, 1);
        $this->insertRows('#__kunena_messages', [
            ['id' => 1, 'parent' => 0, 'thread' => self::TARGET, 'catid' => self::CATEGORY, 'subject' => 'Target', 'time' => 1000, 'hold' => 0],
            ['id' => 2, 'parent' => 1, 'thread' => self::TARGET, 'catid' => self::CATEGORY, 'subject' => 'Target', 'time' => 1100, 'hold' => 1],
            ['id' => 3, 'parent' => 1, 'thread' => self::TARGET, 'catid' => self::CATEGORY, 'subject' => 'Target', 'time' => 1200, 'hold' => 2],
        ]);
        $this->insertRows('#__kunena_messages_text', [
            ['mesid' => 1, 'message' => 'First'],
            ['mesid' => 2, 'message' => 'Waiting'],
            ['mesid' => 3, 'message' => 'Deleted'],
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

        // The helper of the attachments keeps them for the request: each test has rows of its own (another test used the same ids).
        foreach (['_instances', '_messages', '_messagesLoaded'] as $cache) {
            (new ReflectionProperty(KunenaAttachmentHelper::class, $cache))->setValue(null, []);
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
     * A topic. A shadow (moved_id > 0) has no messages: they were moved to the topic it points to.
     */
    private function topic(int $id, int $hold, int $movedId = 0, int $posts = 0, int $category = self::CATEGORY): void
    {
        $this->insertRow('#__kunena_topics', [
            'id'             => $id,
            'category_id'    => $category,
            'subject'        => "Topic $id",
            'hold'           => $hold,
            'moved_id'       => $movedId,
            'posts'          => $posts,
            'first_post_id'  => $movedId ? 0 : 1,
            'last_post_id'   => $movedId ? 0 : 2,
            'last_post_time' => 1000 + $id,
        ]);
    }

    public function testDeletingACategoryRemovesTheFilesOfItsMessages(): void
    {
        $this->insertRows('#__kunena_attachments', [
            ['id' => 7, 'mesid' => 1, 'userid' => 42, 'folder' => 'media/kunena/attachments/42', 'filename' => 'a.txt', 'filename_real' => 'a.txt'],
            ['id' => 8, 'mesid' => 3, 'userid' => 42, 'folder' => 'media/kunena/attachments/42', 'filename' => 'b.txt', 'filename_real' => 'b.txt'],
            // A file of a message of another category, and an upload which waits for its message.
            ['id' => 9, 'mesid' => 99, 'userid' => 42, 'folder' => 'media/kunena/attachments/42', 'filename' => 'c.txt', 'filename_real' => 'c.txt'],
            ['id' => 10, 'mesid' => 0, 'userid' => 42, 'folder' => 'media/kunena/attachments/42', 'filename' => 'd.txt', 'filename_real' => 'd.txt'],
        ]);

        $this->insertRow('#__kunena_messages', ['id' => 99, 'parent' => 0, 'thread' => 50, 'catid' => self::OTHER_CATEGORY, 'subject' => 'Other', 'time' => 1000, 'hold' => 0]);

        // The delete removes the Joomla tags of the topics: the table is in an installation of Joomla, not in the schema of the
        // tests. It is there for this test only.
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        try {
            $this->assertTrue(KunenaCategoryHelper::get(self::CATEGORY)->delete());
        } finally {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }

        $this->assertSame([9, 10], array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_attachments ORDER BY id'), 'id')));
    }

    /**
     * The prune of a category (delete for good the topics without a post for a time) deletes the thank yous of their messages:
     * the counter of the author kept them, until the recount of the tools.
     */
    public function testThePruneCountsTheThanksOfTheAuthorsAgain(): void
    {
        $this->topic(60, 0, 0, 1);
        $this->insertRow('#__kunena_messages', ['id' => 61, 'parent' => 0, 'thread' => 60, 'catid' => self::CATEGORY, 'userid' => 42, 'subject' => 'Old', 'time' => 1000, 'hold' => 0]);
        $this->insertRow('#__kunena_thankyou', ['postid' => 61, 'userid' => 43, 'targetuserid' => 42, 'time' => '2020-01-01 00:00:00']);
        $this->insertRow('#__kunena_users', ['userid' => 42, 'thankyou' => 1]);

        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        try {
            $this->assertGreaterThan(0, KunenaCategoryHelper::get(self::CATEGORY)->purge(time()));
        } finally {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }

        $this->assertSame([], $this->fetchAll('SELECT postid FROM #__kunena_thankyou'));
        $this->assertSame(0, (int) $this->fetchAll('SELECT thankyou FROM #__kunena_users WHERE userid = 42')[0]['thankyou']);
    }

    /**
     * Delete the category (with the table of the Joomla tags, which is not in the schema of the tests).
     */
    private function deleteCategory(): void
    {
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        try {
            $this->assertTrue(KunenaCategoryHelper::get(self::CATEGORY)->delete());
        } finally {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }
    }

    /**
     * The messages of the subcategories of a deleted category which was not published are shown again: Smart Search is told of them.
     */
    public function testTheSubcategoriesOfADeletedHiddenCategoryAreIndexedAgain(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET published = 0 WHERE id = ' . self::CATEGORY)->execute();
        $this->insertRows('#__kunena_categories', [
            ['id' => 4, 'parentid' => self::CATEGORY, 'name' => 'Below', 'alias' => '4-below', 'published' => 1],
            ['id' => 5, 'parentid' => 4, 'name' => 'Deeper', 'alias' => '5-deeper', 'published' => 1],
        ]);

        foreach ([self::OTHER_CATEGORY, 4, 5] as $catid) {
            $this->insertRow('#__kunena_messages', ['id' => 100 + $catid, 'parent' => 0, 'thread' => 50, 'catid' => $catid, 'subject' => 'Other', 'time' => 1000, 'hold' => 0]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => 100 + $catid, 'message' => 'Other']);
        }

        $told = [];
        Factory::getContainer()->get(DispatcherInterface::class)->addListener('onKunenaAfterSave', static function ($event) use (&$told): void {
            if ($event->getArgument(0) === 'com_kunena.message') {
                $told[(int) $event->getArgument(1)->id] = (int) KunenaCategoryHelper::get(4)->parentid;
            }
        });

        KunenaCategoryHelper::get(4);
        $this->deleteCategory();

        ksort($told);
        $this->assertSame([104 => 0, 105 => 0], $told, 'the messages, with the new parent of their category');
    }

    /**
     * A deleted category takes the private messages of its posts with it. They stayed in the database, with their text, their
     * recipients and their links, shown nowhere.
     */
    public function testDeletingACategoryTakesThePrivateMessagesOfItsPosts(): void
    {
        $this->insertRow('#__kunena_messages', ['id' => 99, 'parent' => 0, 'thread' => 50, 'catid' => self::OTHER_CATEGORY, 'subject' => 'Other', 'time' => 1000, 'hold' => 0]);

        foreach ([1 => 1, 2 => 99] as $id => $message) {
            $this->insertRow('#__kunena_private', ['id' => $id, 'author_id' => 42, 'created_at' => '2026-01-01 00:00:00', 'subject' => 'Private', 'body' => "Secret $id", 'params' => '']);
            $this->insertRow('#__kunena_private_post_map', ['private_id' => $id, 'message_id' => $message]);
            $this->insertRow('#__kunena_private_user_map', ['private_id' => $id, 'user_id' => 42]);
        }

        $this->deleteCategory();

        $ids = fn (string $table, string $column): array => array_map(intval(...), array_column($this->fetchAll("SELECT $column FROM $table ORDER BY $column"), $column));

        $this->assertSame([2], $ids('#__kunena_private', 'id'));
        $this->assertSame([2], $ids('#__kunena_private_post_map', 'private_id'));
        $this->assertSame([2], $ids('#__kunena_private_user_map', 'private_id'));
    }

    /**
     * The subcategories of a deleted category go to its parent. They kept the deleted category as their parent: no list of the
     * forum showed them any more, and a post in one of them ended in an error.
     */
    public function testTheSubcategoriesOfADeletedCategoryGoToItsParent(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET parentid = ' . self::OTHER_CATEGORY . ' WHERE id = ' . self::CATEGORY)->execute();
        $this->insertRows('#__kunena_categories', [
            ['id' => 8, 'parentid' => self::CATEGORY, 'name' => 'Child', 'alias' => '8-child', 'published' => 1],
            ['id' => 9, 'parentid' => 8, 'name' => 'Grandchild', 'alias' => '9-grandchild', 'published' => 1],
        ]);

        $this->deleteCategory();

        $this->assertEquals(
            [self::OTHER_CATEGORY => 0, 8 => self::OTHER_CATEGORY, 9 => 8],
            array_column($this->fetchAll('SELECT id, parentid FROM #__kunena_categories ORDER BY id'), 'parentid', 'id'),
        );
    }

    /**
     * A category and its subcategory deleted together (the list of the backend deletes the parent first): the subcategories of the
     * second one go to the parent which it has then. They went to the parent which its object had loaded, the first deleted
     * category, and were in no list of the forum any more.
     */
    public function testACategoryDeletedAfterItsParentGivesItsSubcategoriesToTheNewParent(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET parentid = ' . self::OTHER_CATEGORY . ' WHERE id = ' . self::CATEGORY)->execute();
        $this->insertRows('#__kunena_categories', [
            ['id' => 8, 'parentid' => self::CATEGORY, 'name' => 'Child', 'alias' => '8-child', 'published' => 1],
            ['id' => 9, 'parentid' => 8, 'name' => 'Grandchild', 'alias' => '9-grandchild', 'published' => 1],
        ]);

        // Both loaded first, as the list of the backend does.
        $child = KunenaCategoryHelper::get(8);
        $child->exists();

        $this->deleteCategory();

        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        try {
            $this->assertTrue($child->delete());
        } finally {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }

        $this->assertEquals(
            [self::OTHER_CATEGORY => 0, 9 => self::OTHER_CATEGORY],
            array_column($this->fetchAll('SELECT id, parentid FROM #__kunena_categories ORDER BY id'), 'parentid', 'id'),
        );
    }

    /**
     * A user who moderated only the deleted category is no moderator any more: the flag of his profile stayed set (the user page of
     * the backend then offered him the right of a global moderator). (The access is a stub here: it has no moderator left.)
     */
    public function testTheModeratorOfTheDeletedCategoryIsNoModeratorAnyMore(): void
    {
        $this->insertRow('#__users', ['id' => 42, 'name' => 'Moderator', 'username' => 'moderator', 'email' => 'm@example.invalid', 'params' => '']);
        $this->insertRow('#__kunena_users', ['userid' => 42, 'moderator' => 1]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 42, 'category_id' => self::CATEGORY, 'role' => 1]);

        $this->deleteCategory();

        $this->assertSame(0, (int) $this->fetchAll('SELECT moderator FROM #__kunena_users WHERE userid = 42')[0]['moderator']);
    }

    /**
     * The shadows which the topics of the category left in other categories go with them: they stayed in the lists, as links to a page which
     * is gone.
     */
    public function testTheShadowsOfTheTopicsOfADeletedCategoryGo(): void
    {
        $this->topic(60, 0, 0, 1);
        $this->topic(61, 0, 60, 1, self::OTHER_CATEGORY);
        $this->topic(62, 0, 63, 1, self::OTHER_CATEGORY);
        $this->topic(63, 0, 0, 1, self::OTHER_CATEGORY);

        $this->deleteCategory();

        $this->assertSame([62, 63], array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_topics WHERE id >= 60 ORDER BY id'), 'id')));
    }

    /**
     * The prune tells the number of the topics, without the shadows which go with them.
     */
    public function testThePruneCountsNoShadows(): void
    {
        $this->topic(60, 0, 0, 1);
        $this->topic(61, 0, 60, 1, self::OTHER_CATEGORY);
        $this->topic(62, 0, 60, 1, self::OTHER_CATEGORY);
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        try {
            $this->assertSame(1, (int) KunenaTopicHelper::delete([60]));
        } finally {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_topics WHERE id IN (60, 61, 62)'));
    }

    /**
     * The integrations are told about the topics which a query deletes (a category, the prune): their entries stayed in the activity streams.
     */
    public function testTheIntegrationsAreToldAboutTheTopics(): void
    {
        foreach ([60, 62] as $id) {
            $this->topic($id, 0, 0, 1);
        }

        $this->topic(61, 0, 60, 1, self::OTHER_CATEGORY);
        $activity = new class () extends KunenaActivity {
            public array $topics = [];

            public function __construct()
            {
            }

            public function __call(string $method, array $arguments)
            {
                $method === 'onAfterDeleteTopic' && $this->topics[] = (int) $arguments[0]->id;

                return null;
            }
        };
        $instance = new ReflectionProperty(KunenaActivity::class, 'instance');
        $saved    = $instance->getValue();
        $instance->setValue(null, $activity);
        $this->getDBDriver()->setQuery("CREATE TABLE IF NOT EXISTS #__contentitem_tag_map (type_alias varchar(255) NOT NULL DEFAULT '', content_item_id int NOT NULL DEFAULT 0, tag_id int NOT NULL DEFAULT 0)")->execute();

        try {
            KunenaTopicHelper::delete([60, 61]);
            $this->assertSame([60], $activity->topics);

            $this->deleteCategory();
            $this->assertContains(62, $activity->topics);
            $this->assertNotContains(61, $activity->topics);
        } finally {
            $instance->setValue(null, $saved);
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }
    }
    /**
     * The delete is stopped after the category itself (here by an error of the database): its subcategory has a parent. It had none, and
     * Diagnostics could only delete it, with its topics.
     */
    public function testAStoppedDeleteLeavesNoSubcategoryWithoutAParent(): void
    {
        $this->insertRow('#__kunena_categories', ['id' => 8, 'parentid' => self::CATEGORY, 'name' => 'Child', 'alias' => '8-child', 'published' => 1]);
        $category = KunenaCategoryHelper::get(self::CATEGORY);
        $db       = $this->getDBDriver();
        $db->setQuery('RENAME TABLE #__kunena_user_categories TO #__kunena_user_categories_away')->execute();

        try {
            $category->delete();
            $this->fail('The delete is stopped.');
        } catch (PrepareStatementFailureException) {
            $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_categories WHERE id = ' . self::CATEGORY));
            $this->assertSame(0, (int) $this->fetchAll('SELECT parentid FROM #__kunena_categories WHERE id = 8')[0]['parentid']);
        } finally {
            $db->setQuery('RENAME TABLE #__kunena_user_categories_away TO #__kunena_user_categories')->execute();
        }
    }
    /**
     * The merge of the category into another one was stopped while a topic moved: the topic is in the other category, the subscription and
     * the read mark still name this one. They stay with the topic.
     */
    public function testTheSubscriptionsOfATopicWhichMovedStay(): void
    {
        $this->topic(60, 0, 0, 1, self::OTHER_CATEGORY);

        foreach ([self::TARGET, 60] as $topic) {
            $this->insertRow('#__kunena_user_topics', ['user_id' => 42, 'topic_id' => $topic, 'category_id' => self::CATEGORY, 'subscribed' => 1]);
            $this->insertRow('#__kunena_user_read', ['user_id' => 42, 'topic_id' => $topic, 'category_id' => self::CATEGORY, 'message_id' => 1, 'time' => 1000]);
        }

        $this->deleteCategory();

        foreach (['#__kunena_user_topics', '#__kunena_user_read'] as $table) {
            $this->assertEquals([['topic_id' => 60, 'category_id' => self::OTHER_CATEGORY]], $this->fetchAll("SELECT topic_id, category_id FROM $table"));
        }
    }
}
