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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tables;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\Tables\TableKunenaCategories;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

/**
 * The name of a category is a TINYTEXT (255 bytes) which the form does not limit: a longer name was an error of the database,
 * which Joomla runs in strict mode, and the category was not saved.
 */
final class TableKunenaCategoriesNameTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver      = $this->getDBDriver();
        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturnCallback(static function (int $id): User {
            $user     = new User();
            $user->id = $id;

            return $user;
        });
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(UserFactoryInterface::class, static fn (): Stub => $userFactory);

        // Loading the helper of the users makes the current user (a guest here), who reads the configuration and the avatars.
        $this->saved = [
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'config'      => $this->replace(KunenaConfig::class, 'instance', (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor()),
            'avatars'     => $this->replace(KunenaAvatar::class, 'instance', new KunenaAvatar()),
        ];

        $dispatcher  = new Dispatcher();
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);

        // The texts of the errors are their keys.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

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
            $this->replace(KunenaAvatar::class, 'instance', $this->saved['avatars']);
        }

        // The row stored by the table itself (the rows of insertRow() are removed by the trait).
        $this->getDBDriver()->setQuery("DELETE FROM #__kunena_categories WHERE alias = 'long-name'")->execute();

        parent::tearDown();
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    public function testALongNameIsCutAtACharacter(): void
    {
        $driver = $this->getDBDriver();
        $mode   = (string) $driver->setQuery('SELECT @@SESSION.sql_mode')->loadResult();
        $driver->setQuery("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'")->execute();

        try {
            $table = new TableKunenaCategories($driver);
            $table->bind(['name' => str_repeat('Ü', 200), 'alias' => 'long-name', 'icon' => '', 'class_sfx' => '', 'description' => '', 'headerdesc' => '', 'topictemplate' => '', 'params' => '{}', 'published' => 1]);

            $this->assertTrue($table->check());
            $this->assertTrue($table->store());
        } finally {
            $driver->setQuery('SET SESSION sql_mode = ' . $driver->quote($mode))->execute();
        }

        $this->assertSame(str_repeat('Ü', 127), $this->fetchAll('SELECT name FROM #__kunena_categories')[0]['name']);
    }

    /**
     * A new category is not saved under a parent which does not exist (a request by hand, or a parent deleted while the form was
     * open): only the parent of an existing category was checked, so the new one was saved and appeared in no list.
     */
    public function testANewCategoryUnderAParentWhichDoesNotExistIsRefused(): void
    {
        $table = new TableKunenaCategories($this->getDBDriver());
        $table->bind(['name' => 'Orphan', 'alias' => 'long-name', 'parentid' => 99999, 'params' => '{}', 'published' => 1]);

        $this->expectException(RuntimeException::class);
        $table->check();
    }

    public function testANewCategoryUnderAParentWhichExistsIsAccepted(): void
    {
        $this->insertRow('#__kunena_categories', ['id' => 5, 'parentid' => 0, 'name' => 'Section', 'alias' => '5-section', 'published' => 1]);

        $table = new TableKunenaCategories($this->getDBDriver());
        $table->bind(['name' => 'Child', 'alias' => 'long-name', 'parentid' => 5, 'params' => '{}', 'published' => 1]);

        $this->assertTrue($table->check());
    }

    /**
     * Categories with the same number get the order of the list (their name): the database put them in any order, another one than
     * the administrator saw, and not always the same.
     */
    public function testCategoriesWithTheSameNumberAreOrderedByName(): void
    {
        foreach ([5 => [0, 'Section', 1], 6 => [5, 'Zebra', 2], 7 => [5, 'Mole', 2], 8 => [5, 'Ant', 2], 9 => [5, 'Last', 7], 10 => [5, 'Yak', 1], 11 => [6, 'Other parent', 4]] as $id => [$parent, $name, $ordering]) {
            $this->insertRow('#__kunena_categories', ['id' => $id, 'parentid' => $parent, 'name' => $name, 'alias' => "$id-order", 'ordering' => $ordering, 'published' => 1]);
        }

        $numbers = fn (): array => array_map(intval(...), array_column($this->fetchAll('SELECT id, ordering FROM #__kunena_categories ORDER BY id'), 'ordering', 'id'));
        $table   = new TableKunenaCategories($this->getDBDriver());

        $this->assertTrue($table->reOrder('parentid = 5'));
        $this->assertSame([5 => 1, 6 => 4, 7 => 3, 8 => 2, 9 => 5, 10 => 1, 11 => 4], $numbers(), 'Only the categories of that parent.');

        $this->assertTrue($table->reOrder());
        $this->assertSame([5 => 1, 6 => 4, 7 => 3, 8 => 2, 9 => 5, 10 => 1, 11 => 1], $numbers(), 'The categories of every parent.');
    }
}
