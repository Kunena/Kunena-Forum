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

namespace Kunena\Tests\Integration\Libraries\Kunena\User;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The first save of a user makes his profile, with the choice of the configuration for "Display Age Or Birthdate" (here 3, hidden):
 * it was always the default of the column, the full birthdate. A choice which was made before the save and an existing profile stay.
 */
final class KunenaUserSaveBirthdateChoiceTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    /**
     * @return  string[]
     */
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

        $driver     = $this->getDBDriver();
        $dispatcher = new Dispatcher();
        $container  = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['defaultDisplayAgeBirthdate' => '3']);

        $this->saved = [
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'config'      => $this->replace(KunenaConfig::class, 'instance', $config),
            'avatars'     => $this->replace(KunenaAvatar::class, 'instance', new KunenaAvatar()),
            'access'      => $this->replace(KunenaAccess::class, 'instance', $this->createStub(KunenaAccess::class)),
        ];

        Factory::$container   = $container;
        Factory::$application = $application;

        // Loading the helper makes the current user, a guest here.
        class_exists(KunenaUserHelper::class);

        // The load of a user reads the dates, which the table of an older test database does not have.
        $columns = $driver->getTableColumns('#__users');

        foreach (['registerDate', 'lastvisitDate'] as $column) {
            if (!isset($columns[$column])) {
                $driver->setQuery('ALTER TABLE ' . $driver->quoteName('#__users') . ' ADD ' . $driver->quoteName($column) . ' datetime NULL DEFAULT NULL')->execute();
            }
        }

        $this->insertRow('#__users', ['id' => 42, 'name' => 'Anna', 'username' => 'anna', 'email' => 'anna@example.com', 'params' => '{}']);

        // The save writes the profile itself (not with insertRow()).
        DBTestHelper::markDirty('#__kunena_users');
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(KunenaAvatar::class, 'instance', $this->saved['avatars']);
            $this->replace(KunenaAccess::class, 'instance', $this->saved['access']);
        }

        parent::tearDown();
    }

    /**
     * The stored choice of the user 42.
     */
    private function stored(): int
    {
        $rows = $this->fetchAll('SELECT displayAgeBirthdate FROM #__kunena_users WHERE userid = 42');
        $this->assertCount(1, $rows);

        return (int) $rows[0]['displayAgeBirthdate'];
    }

    public function testTheFirstSaveOfALoadedUser(): void
    {
        $user = new KunenaUser(42);

        $this->assertFalse($user->exists());
        $this->assertSame(3, $user->displayAgeBirthdate);
        $this->assertTrue($user->save());
        $this->assertSame(3, $this->stored());
    }

    /**
     * As KunenaUserHelper::loadUsers() makes the users of a list: without load(), so the user has no choice yet.
     */
    public function testTheFirstSaveOfAUserWithoutLoad(): void
    {
        $user = new KunenaUser(false);
        $user->bind(['userid' => 42, 'displayAgeBirthdate' => null]);
        $user->exists(false);

        $this->assertTrue($user->save());
        $this->assertSame(3, $this->stored());
    }

    public function testAChoiceMadeBeforeTheFirstSaveIsStored(): void
    {
        $user                      = new KunenaUser(42);
        $user->displayAgeBirthdate = 0;

        $this->assertTrue($user->save());
        $this->assertSame(0, $this->stored());
    }

    public function testTheSaveOfAnExistingProfileKeepsItsChoice(): void
    {
        $this->insertRow('#__kunena_users', ['userid' => 42, 'displayAgeBirthdate' => 1]);

        $user = new KunenaUser(42);

        $this->assertTrue($user->exists());
        $this->assertTrue($user->save());
        $this->assertSame(1, $this->stored());
    }

    /**
     * Put a value in a static property of a class, and give back the value it had.
     */
    /**
     * The copies of the widgets (statistics: the latest member, who is online) are emptied by the save of a profile, as by the
     * save of the other objects of the forum: a new name stayed in them until their time ended.
     */
    public function testTheSaveOfAProfileEmptiesTheCopiesOfTheWidgets(): void
    {
        $cleared = new ReflectionProperty(KunenaLayoutCache::class, 'cleared');
        $cleared->setValue(null, false);

        try {
            $this->assertTrue((new KunenaUser(42))->save());
            $this->assertTrue($cleared->getValue());
        } finally {
            $cleared->setValue(null, false);
        }
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }
}
