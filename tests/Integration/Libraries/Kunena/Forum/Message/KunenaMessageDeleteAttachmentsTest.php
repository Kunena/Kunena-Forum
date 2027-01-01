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
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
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
use ReflectionProperty;

/**
 * A message deleted for good (TrashsModel::purgeMessages(), the purge task, the frontend) removes its files and everything of it. It
 * deleted the file of each attachment itself with File::delete() at a path of its own (media/kunena/attachments/<user>/<name>): a file
 * which was missing there (an attachment of an old version in another folder, a file removed by hand) threw after the message row
 * was gone, and its text, history, attachment rows and the counts were left. It also read the attachments with the right of the
 * user who deletes, so the purge task (a guest) left the files a guest may not see.
 */
final class KunenaMessageDeleteAttachmentsTest extends IntegrationTestCase implements DBTestInterface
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

        // The helper of the attachments keeps them for the request: each test has rows of its own (another test used the same ids).
        foreach (['_instances', '_messages', '_messagesLoaded'] as $cache) {
            (new ReflectionProperty(KunenaAttachmentHelper::class, $cache))->setValue(null, []);
        }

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

    public function testAMessageWhoseFileIsMissingIsDeletedWithItsFilesAndText(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 1, 2, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        // The file of the reply is not on the disk (an attachment of an old version keeps its files in another folder).
        $this->insertRow('#__kunena_attachments', [
            'id' => 7, 'mesid' => 11, 'userid' => self::AUTHOR, 'folder' => 'media/kunena/attachments/legacy/files',
            'filename' => 'missing-' . bin2hex(random_bytes(4)) . '.txt', 'filename_real' => 'old.txt',
        ]);

        $this->assertTrue(KunenaMessageHelper::get(11)->delete());

        $this->assertSame(
            ['messages' => [], 'texts' => [], 'attachments' => []],
            [
                'messages'    => $this->fetchAll('SELECT id FROM #__kunena_messages WHERE id = 11'),
                'texts'       => $this->fetchAll('SELECT mesid FROM #__kunena_messages_text WHERE mesid = 11'),
                'attachments' => $this->fetchAll('SELECT id FROM #__kunena_attachments WHERE mesid = 11'),
            ],
        );
    }

    /**
     * A private message of each of the two posts, with its recipient and its attachment link.
     */
    private function privateMessages(int $first, int $second): void
    {
        foreach ([1 => $first, 2 => $second] as $id => $message) {
            $this->insertRow('#__kunena_private', ['id' => $id, 'author_id' => 42, 'created_at' => '2026-01-01 00:00:00', 'subject' => 'Private', 'body' => "Secret $id", 'params' => '']);
            $this->insertRow('#__kunena_private_post_map', ['private_id' => $id, 'message_id' => $message]);
            $this->insertRow('#__kunena_private_user_map', ['private_id' => $id, 'user_id' => 42]);
            $this->insertRow('#__kunena_private_attachment_map', ['private_id' => $id, 'attachment_id' => 70 + $id]);
        }
    }

    /**
     * The private messages which are left, in each of their tables.
     */
    private function privateLeft(): array
    {
        $ids = fn (string $table, string $column): array => array_map(intval(...), array_column($this->fetchAll("SELECT $column FROM $table ORDER BY $column"), $column));

        return [
            'private'     => $ids('#__kunena_private', 'id'),
            'posts'       => $ids('#__kunena_private_post_map', 'private_id'),
            'users'       => $ids('#__kunena_private_user_map', 'private_id'),
            'attachments' => $ids('#__kunena_private_attachment_map', 'private_id'),
        ];
    }

    private const array ONLY_THE_SECOND = ['private' => [2], 'posts' => [2], 'users' => [2], 'attachments' => [2]];

    /**
     * A post deleted for good takes its private message with it. The private message stayed in the database, with its text, its
     * recipients and its links, shown nowhere and never removed (Diagnostics removes the links, not the text).
     */
    public function testAMessageDeletedForGoodTakesItsPrivateMessage(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 1, 2, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->privateMessages(11, 10);

        $this->assertTrue(KunenaMessageHelper::get(11)->delete());

        $this->assertSame(self::ONLY_THE_SECOND, $this->privateLeft());
    }

    /**
     * An edit which removes a file that the user may not delete is refused as a whole. The text and the state of the post were stored
     * before the file was refused, and the save stopped there: the user read an error, the post waited for approval, and the topic,
     * the category and its author still counted it (its approval counted it once more).
     */
    public function testAnEditWhichMayNotRemoveAFileStoresNothing(): void
    {
        $this->seed(KunenaForum::PUBLISHED, 2, 1, 2, [[10, 0, KunenaForum::PUBLISHED, 1000], [11, 10, KunenaForum::PUBLISHED, 1100]]);
        $this->insertRow('#__kunena_attachments', [
            'id' => 7, 'mesid' => 11, 'userid' => 43, 'folder' => 'media/kunena/attachments/43', 'filename' => 'other.txt', 'filename_real' => 'other.txt',
        ]);

        $message = KunenaMessageHelper::get(11);
        $message->removeAttachments([7]);
        $message->message = 'Edited';
        $message->hold    = KunenaForum::UNAPPROVED;
        $refused          = false;

        try {
            $message->save();
        } catch (Exception) {
            $refused = true;
        }

        $this->assertTrue($refused);
        $this->assertSame('Message 11', $this->fetchAll('SELECT message FROM #__kunena_messages_text WHERE mesid = 11')[0]['message']);
        $this->assertSame(KunenaForum::PUBLISHED, (int) $this->fetchAll('SELECT hold FROM #__kunena_messages WHERE id = 11')[0]['hold']);
        $this->assertCount(1, $this->fetchAll('SELECT id FROM #__kunena_attachments WHERE id = 7'));

        // The file is off the list: the next save of the same message goes on.
        $this->assertTrue($message->save());
        $this->assertSame('Edited', $this->fetchAll('SELECT message FROM #__kunena_messages_text WHERE mesid = 11')[0]['message']);
    }
}
