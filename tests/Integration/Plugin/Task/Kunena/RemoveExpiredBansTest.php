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

namespace Kunena\Tests\Integration\Plugin\Task\Kunena;

use Closure;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Plugin\Task\Kunena\Extension\Kunena;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * The scheduled task "Remove the expired bans": a ban which has ended unblocks the account of Joomla and clears the ban of the
 * forum profile, unless the user is banned again. The task did not look at the other bans of the user: an old ban which it had
 * not handled yet (a forum upgraded from a version without the task, the task switched off for a while) unblocked a user who was
 * banned again since.
 */
final class RemoveExpiredBansTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    private array $userColumns = [];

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

        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_task_kunena/src/Extension/Kunena.php';

        // The library reads the database of the container of Joomla: that is the database of the tests here. The application of
        // the backend has a list limit of 2, no user state, no plugin; the caches and the access do nothing.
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

        $language = $this->createStub(Language::class);
        $language->method('transliterate')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        $language->method('_')->willReturnArgument(0);

        $application = (new ReflectionClass(AdministratorApplication::class))->newInstanceWithoutConstructor();
        $application->setDispatcher($dispatcher);
        $application->setContainer($container);
        $application->setSession($this->createStub(Session::class));
        (new ReflectionProperty(AdministratorApplication::class, 'name'))->setValue($application, 'administrator');
        (new ReflectionProperty(AdministratorApplication::class, 'config'))->setValue($application, new Registry(['list_limit' => 2, 'access' => 1]));
        (new ReflectionProperty(AdministratorApplication::class, 'input'))->setValue($application, new Input([]));
        (new ReflectionProperty(AdministratorApplication::class, 'language'))->setValue($application, $language);

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, [
            'threadsPerPage' => 20, 'messagesPerPage' => 20, 'ratingEnabled' => 0, 'readOnly' => 0, 'showNew' => 1, 'fallbackEnglish' => 0,
        ]);

        $this->saved = [
            'categories'  => $this->replace(KunenaCategoryHelper::class, '_instances', []),
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'config'      => $this->replace(KunenaConfig::class, 'instance', $config),
            'access'      => $this->replace(KunenaAccess::class, 'instance', $this->createStub(KunenaAccess::class)),
            'plugins'     => $this->replace(PluginHelper::class, 'plugins', []),
            'components'  => $this->replace(ComponentHelper::class, 'components', ['com_kunena' => (object) ['id' => 1, 'enabled' => 1]]),
            // The model of the trash is of com_kunena, and a model of Joomla boots its component: the booted one of the test,
            // which has nothing (the real one needs the whole container of a site).
            'extensions' => $this->replace(ExtensionHelper::class, 'extensions', [
                ComponentInterface::class => ['kunena' => $this->createStub(ComponentInterface::class)],
            ]),
        ];

        Factory::$container   = $container;
        Factory::$application = $application;
        Factory::$language    = $language;

        $this->saved['me']    = $this->replace(KunenaUserHelper::class, '_me', new KunenaUser(0));
        $this->saved['users'] = $this->replace(KunenaUserHelper::class, '_instances', []);

        // The columns of the tables of an installation which the schema of the tests does not have, for the test only.
        $columns = array_column($this->fetchAll('SHOW COLUMNS FROM #__users'), 'Field');

        foreach (['registerDate' => 'datetime NOT NULL', 'lastvisitDate' => 'datetime NULL'] as $column => $type) {
            if (!\in_array($column, $columns, true)) {
                $driver->setQuery("ALTER TABLE #__users ADD $column $type")->execute();
                $this->userColumns[] = $column;
            }
        }

        $this->insertRow('#__users', ['id' => 42, 'name' => 'Member', 'username' => 'member', 'params' => '', 'block' => 1, 'registerDate' => '2020-01-01 00:00:00']);
        $this->insertRow('#__kunena_users', ['userid' => 42, 'banned' => '2021-01-01 00:00:00']);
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
            $this->replace(ComponentHelper::class, 'components', $this->saved['components']);
            $this->replace(ExtensionHelper::class, 'extensions', $this->saved['extensions']);
            $this->replace(KunenaCategoryHelper::class, '_instances', $this->saved['categories']);
            $this->replace(KunenaUserHelper::class, '_instances', $this->saved['users']);
            $this->replace(KunenaUserHelper::class, '_me', $this->saved['me']);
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
     * The accounts of Joomla which the task unblocked.
     */
    private array $unblocked = [];

    /**
     * The accounts whose save Joomla refuses.
     */
    private array $refused = [];

    /**
     * The accounts whose save ends in an error.
     */
    private array $failing = [];

    /**
     * A ban of the user 42 which blocks the account.
     */
    private function ban(int $id, string $expiration): void
    {
        $this->insertRow('#__kunena_users_banned', [
            'id' => $id, 'userid' => 42, 'blocked' => 1, 'expiration' => $expiration, 'created_by' => 1, 'created_time' => '2020-01-01 00:00:00',
        ]);
    }

    /**
     * Run the task, with the user 42 blocked in Joomla.
     */
    private function run42(): void
    {
        $test        = $this;
        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturnCallback(static function (int $id) use ($test): User {
            $user = new class () extends User {
                public ?Closure $saved = null;

                public function save($updateOnly = false)
                {
                    return ($this->saved)($this);
                }
            };
            $user->id    = $id;
            $user->block = 1;
            $user->saved = static function (User $user) use ($test): bool {
                if (\in_array((int) $user->id, $test->failing, true)) {
                    throw new RuntimeException('A user plugin failed.');
                }

                if (\in_array((int) $user->id, $test->refused, true)) {
                    return false;
                }

                if (!$user->block) {
                    $test->unblocked[] = (int) $user->id;
                }

                return true;
            };

            return $user;
        });
        Factory::$container->share(UserFactoryInterface::class, static fn (): Stub => $userFactory);

        $plugin = (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor();
        $plugin->setDatabase($this->getDBDriver());
        (new ReflectionProperty(Kunena::class, 'snapshot'))->setValue($plugin, ['logCategory' => 'task']);

        $event = $this->createStub(ExecuteTaskEvent::class);
        $event->method('getRoutineId')->willReturn('remove.expiredbans');

        (new ReflectionMethod(Kunena::class, 'removeExpiredBans'))->invoke($plugin, $event);
    }

    /**
     * The end of the last ban in the forum profile (the save of the profile leaves it, it is in the past), and the bans which
     * the task marked as handled.
     */
    private function state(): array
    {
        return [
            'banned'  => $this->fetchAll('SELECT banned FROM #__kunena_users WHERE userid = 42')[0]['banned'],
            'handled' => array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_users_banned WHERE modified_time IS NOT NULL ORDER BY id'), 'id')),
        ];
    }

    public function testAUserWhoIsBannedAgainStaysBlocked(): void
    {
        $this->ban(1, '2021-01-01 00:00:00');
        $this->ban(2, '9999-12-31 23:59:59');

        $this->run42();

        $this->assertSame([], $this->unblocked);
        $this->assertSame(['banned' => '2021-01-01 00:00:00', 'handled' => [1]], $this->state());
    }

    /**
     * A ban of an older version (7.1.4, 6.4.22) which found the account blocked by the ban before it noted that somebody else blocked it. The
     * account stayed blocked for good after the end of that ban: the ban which goes on takes the block over.
     */
    public function testTheBanWhichGoesOnTakesTheBlockOver(): void
    {
        $this->ban(1, '2021-01-01 00:00:00');
        $this->ban(2, '2099-01-01 00:00:00');
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users_banned SET params = '{\"blockedByForum\":0,\"other\":5}' WHERE id = 2")->execute();

        $this->run42();

        $this->assertSame([], $this->unblocked);
        $this->assertEquals(
            ['blockedByForum' => 1, 'other' => 5],
            json_decode((string) $this->fetchAll('SELECT params FROM #__kunena_users_banned WHERE id = 2')[0]['params'], true),
        );
    }

    /**
     * An administrator had blocked the account before the first ban: the next one does not become the owner of that block.
     */
    public function testABlockOfAnAdministratorIsNotTakenOver(): void
    {
        $this->ban(1, '2021-01-01 00:00:00');
        $this->ban(2, '2099-01-01 00:00:00');
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users_banned SET params = '{\"blockedByForum\":0}'")->execute();

        $this->run42();

        $this->assertSame('{"blockedByForum":0}', $this->fetchAll('SELECT params FROM #__kunena_users_banned WHERE id = 2')[0]['params']);
    }

    /**
     * An old ban of an address (no user) is marked as handled and the next ones are done: the user of no id was loaded (a TypeError,
     * which the task did not catch), so every run stopped at it and no expired ban after it was lifted any more.
     */
    public function testABanWithoutAUserDoesNotStopTheTask(): void
    {
        $this->insertRow('#__kunena_users_banned', [
            'id' => 1, 'userid' => null, 'ip' => '192.0.2.1', 'blocked' => 1, 'expiration' => '2020-06-01 00:00:00', 'created_by' => 1, 'created_time' => '2019-01-01 00:00:00',
        ]);
        $this->ban(2, '2021-01-01 00:00:00');

        $this->run42();

        $this->assertSame([42], $this->unblocked);
        $this->assertSame([1, 2], $this->state()['handled']);
    }

    /**
     * Joomla refuses the save of an account (its table, a user plugin) with false: the ban is not marked as handled, so the next run
     * tries again. It was marked, and the account stayed blocked for good. The other bans are lifted all the same.
     */
    public function testABanWhoseAccountCannotBeUnblockedIsTriedAgain(): void
    {
        $this->insertRow('#__users', ['id' => 43, 'name' => 'Other', 'username' => 'other', 'params' => '', 'block' => 1, 'registerDate' => '2020-01-01 00:00:00']);
        $this->ban(1, '2021-01-01 00:00:00');
        $this->insertRow('#__kunena_users_banned', [
            'id' => 2, 'userid' => 43, 'blocked' => 1, 'expiration' => '2021-01-01 00:00:00', 'created_by' => 1, 'created_time' => '2020-01-01 00:00:00',
        ]);
        $this->refused = [42];

        $this->run42();

        $this->assertSame([43], $this->unblocked);
        $this->assertSame([2], $this->state()['handled']);

        $this->refused = [];
        $this->run42();

        $this->assertSame([43, 42], $this->unblocked);
        $this->assertSame([1, 2], $this->state()['handled']);
    }

    /**
     * A user plugin which throws at the save of one account: the task ended there at every run, the bans after it were never lifted.
     */
    public function testAnErrorAtOneAccountDoesNotStopTheTask(): void
    {
        $this->insertRow('#__users', ['id' => 43, 'name' => 'Other', 'username' => 'other', 'params' => '', 'block' => 1, 'registerDate' => '2020-01-01 00:00:00']);
        $this->ban(1, '2021-01-01 00:00:00');
        $this->insertRow('#__kunena_users_banned', [
            'id' => 2, 'userid' => 43, 'blocked' => 1, 'expiration' => '2021-01-01 00:00:00', 'created_by' => 1, 'created_time' => '2020-01-01 00:00:00',
        ]);
        $this->failing = [42];

        $this->run42();

        $this->assertSame([43], $this->unblocked);
        $this->assertSame([2], $this->state()['handled']);
    }

    /**
     * A user who is banned again after his ban ended and before the task lifted its block: the new ban found the account blocked, took it for
     * a block of an administrator, and the account stayed blocked for good after the end of the new ban.
     */
    public function testABanAfterAnEndedOneKnowsThatTheForumBlockedTheAccount(): void
    {
        $this->ban(1, '2021-01-01 00:00:00');
        $this->assertSame(1, $this->banAgain());

        // The task marked the ended ban: the account which is still blocked was blocked by somebody else.
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_users_banned WHERE id <> 1')->execute();
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users_banned SET modified_time = '2021-01-02 00:00:00'")->execute();
        $this->assertSame(0, $this->banAgain());
    }

    /**
     * Block the user 42, whose account is blocked already: the note of the new ban.
     */
    private function banAgain(): int
    {
        $user        = new User();
        $user->id    = 42;
        $user->block = 1;
        $factory     = $this->createStub(UserFactoryInterface::class);
        $factory->method('loadUserById')->willReturn($user);
        Factory::$container->share(UserFactoryInterface::class, static fn (): Stub => $factory);
        Factory::$application = $this->createStub(CMSApplication::class);
        Factory::$application->method('getDispatcher')->willReturn(new Dispatcher());
        Factory::$application->method('getIdentity')->willReturn(new User());

        $ban = new class () extends KunenaBan {
            public function canBan(bool $byRule = false): bool
            {
                return true;
            }
        };
        $ban->ban(42, null, 1, '2099-01-01 00:00:00');
        $ban->save();

        return (int) (json_decode((string) $this->fetchAll('SELECT params FROM #__kunena_users_banned WHERE id <> 1')[0]['params'], true)['blockedByForum'] ?? -1);
    }
}
