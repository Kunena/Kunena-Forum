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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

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
use Kunena\Forum\Libraries\Tools\KunenaUserMerge;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * The tool "Merge users" and the plugin Inbox: the private messages, the notifications, the files and the blocks of the merged account
 * go to the other one. They stayed with the merged account, which is blocked: nobody could read them any more.
 */
final class KunenaUserMergeInboxTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int FROM = 101;

    private const int INTO = 102;

    private const array TABLES = ['#__kunena_inbox', '#__kunena_inbox_attachments', '#__kunena_inbox_blocks'];

    private array $saved = [];

    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $dispatcher = new Dispatcher();
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));

        // An application of the command line (the helpers of the users load with it) and a language for the texts.
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['ratingEnabled' => 0, 'readOnly' => 0]);

        $this->saved = [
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
     * The tables of the plugin, which are no part of the schema of the component.
     */
    private function createTables(): void
    {
        $sql = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/plugins/plg_kunena_inbox/sql/install.mysql.utf8.sql');

        $this->dropTables();

        foreach (array_filter(array_map(trim(...), preg_split('/;\s*(?:\n|$)/', $sql))) as $statement) {
            $this->getDBDriver()->setQuery($statement)->execute();
        }
    }

    private function dropTables(): void
    {
        foreach (self::TABLES as $table) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS ' . $table)->execute();
        }
    }

    public function testTheInboxOfTheMergedAccountIsMoved(): void
    {
        $this->createTables();

        try {
            $db = $this->getDBDriver();
            $db->setQuery("INSERT INTO #__kunena_inbox (id, user_id, sender_id, body) VALUES (1, 101, 103, 'to'), (2, 103, 101, 'from'), (3, 103, 104, 'other')")->execute();
            $db->setQuery('INSERT INTO #__kunena_inbox_attachments (id, inbox_id, user_id) VALUES (1, 2, 101)')->execute();
            // Both accounts blocked 105, only the first one 106, and one of them the other.
            $db->setQuery('INSERT INTO #__kunena_inbox_blocks (user_id, blocked_id) VALUES (101, 105), (102, 105), (101, 106), (107, 101), (102, 101)')->execute();

            $this->assertSame(2, KunenaUserMerge::count(self::FROM)['#__kunena_inbox'] ?? 0);

            $moved = KunenaUserMerge::merge(self::FROM, self::INTO);

            $rows = fn (string $sql): array => array_map(static fn ($row): array => array_map(intval(...), array_values($row)), $this->fetchAll($sql));

            $this->assertSame(2, $moved['#__kunena_inbox'] ?? 0);
            $this->assertSame([[1, 102, 103], [2, 103, 102], [3, 103, 104]], $rows('SELECT id, user_id, sender_id FROM #__kunena_inbox ORDER BY id'));
            $this->assertSame([[102]], $rows('SELECT user_id FROM #__kunena_inbox_attachments'));
            $this->assertSame([[102, 105], [102, 106], [107, 102]], $rows('SELECT user_id, blocked_id FROM #__kunena_inbox_blocks ORDER BY user_id, blocked_id'));
        } finally {
            $this->dropTables();
        }
    }

    /**
     * The plugin Reports: the merged account stayed in the lists of the reporters, so the same person counted twice for the number of
     * reporters which holds a post.
     */
    public function testTheReportsOfTheMergedAccountAreThoseOfTheOtherOne(): void
    {
        $sql = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/plugins/plg_kunena_reports/sql/install.mysql.utf8.sql');
        $db  = $this->getDBDriver();
        $db->setQuery('DROP TABLE IF EXISTS #__kunena_reports')->execute();
        $db->setQuery(rtrim(trim($sql), ';'))->execute();

        try {
            $db->setQuery("INSERT INTO #__kunena_reports (message_id, reporters) VALUES (1, '[101]'), (2, '[103,101,102]'), (3, '[1101,103]')")->execute();

            KunenaUserMerge::merge(self::FROM, self::INTO);

            $this->assertSame(['[102]', '[103,102]', '[1101,103]'], array_column($this->fetchAll('SELECT reporters FROM #__kunena_reports ORDER BY message_id'), 'reporters'));
        } finally {
            $db->setQuery('DROP TABLE IF EXISTS #__kunena_reports')->execute();
        }
    }

    /**
     * The e-mails which wait in the queue: the merged account is blocked, so the task dropped them, and the other one was not told.
     */
    public function testTheWaitingEmailsGoToTheOtherAccount(): void
    {
        $this->insertRow('#__users', ['id' => self::INTO, 'name' => 'Into', 'username' => 'into', 'email' => 'into@example.org', 'params' => '']);
        $this->insertRow('#__kunena_users', ['userid' => self::INTO]);
        // Not the user of the tests before.
        $users = $this->replace(KunenaUserHelper::class, '_instances', []);
        $of    = static fn (int|string $id, int $moderator = 0): array => ['id' => $id, 'name' => 'x', 'username' => 'x', 'email' => "u$id@example.org", 'subscription' => 1 - $moderator, 'moderator' => $moderator, 'admin' => 0];
        $lists = [1 => [[$of(self::FROM), $of(103)], [101, 103]], 2 => [[$of(self::INTO), $of((string) self::FROM, 1)], ['101', '102']], 3 => [[$of(1011)], [1011]]];

        foreach ($lists as $id => [$list, $told]) {
            $this->insertRow('#__kunena_notifications_mailsqueue', [
                'id'        => $id, 'subject' => 'T', 'messageId' => 1, 'url' => '', 'emailListJson' => json_encode($list), 'categoryName' => '', 'once' => '1',
                'sentusers' => json_encode($told), 'send' => 0,
            ]);
        }

        KunenaUserMerge::merge(self::FROM, self::INTO);
        $this->replace(KunenaUserHelper::class, '_instances', $users);

        $found = [];

        foreach ($this->fetchAll('SELECT id, emailListJson, sentusers FROM #__kunena_notifications_mailsqueue ORDER BY id') as $row) {
            $found[(int) $row['id']] = [array_map(static fn (array $r): array => [$r['id'], $r['email'], $r['subscription'], $r['moderator']], json_decode($row['emailListJson'], true)), json_decode($row['sentusers'], true)];
        }

        $this->assertSame([
            1 => [[[102, 'into@example.org', 1, 0], [103, 'u103@example.org', 1, 0]], [102, 103]],
            2 => [[[102, 'into@example.org', 1, 1]], [102]],
            3 => [[[1011, 'u1011@example.org', 1, 0]], [1011]],
        ], $found);
    }

    /**
     * Without the plugin there are no such tables, and the merge works as before.
     */
    public function testAForumWithoutThePluginIsMerged(): void
    {
        $this->dropTables();
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => 2, 'userid' => self::FROM, 'subject' => 'Post', 'time' => 1000, 'hold' => 0]);

        KunenaUserMerge::merge(self::FROM, self::INTO);

        $this->assertSame(self::INTO, (int) $this->fetchAll('SELECT userid FROM #__kunena_messages')[0]['userid']);
    }
}
