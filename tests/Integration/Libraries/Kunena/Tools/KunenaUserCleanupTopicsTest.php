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
use Kunena\Forum\Libraries\Tools\KunenaUserCleanup;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * The tool "Clean up a user" counts the topics of the user: the shadow of a moved topic (the link which stays in the old category) is
 * no topic of its own, and a topic moved with a shadow was counted twice.
 */
final class KunenaUserCleanupTopicsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int USER = 101;

    private array $userColumns = [];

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

        // The dates of the accounts are in the table of an installation of Joomla, not in the dataset of the tests.
        $columns = array_column($this->fetchAll('SHOW COLUMNS FROM #__users'), 'Field');

        foreach (['registerDate' => 'datetime NULL', 'lastvisitDate' => 'datetime NULL', 'block' => 'tinyint NOT NULL DEFAULT 0'] as $column => $type) {
            if (!\in_array($column, $columns, true)) {
                $driver->setQuery("ALTER TABLE #__users ADD $column $type")->execute();
                $this->userColumns[] = $column;
            }
        }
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

        foreach ($this->userColumns as $column) {
            $this->getDBDriver()->setQuery("ALTER TABLE #__users DROP COLUMN $column")->execute();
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

    public function testTheShadowOfAMovedTopicIsNotCounted(): void
    {
        $this->insertRow('#__users', ['id' => self::USER, 'name' => 'A user', 'username' => 'auser', 'email' => 'auser@example.invalid', 'params' => '']);
        $this->insertRows('#__kunena_topics', [
            ['id' => 1, 'category_id' => 2, 'subject' => 'Moved', 'first_post_userid' => self::USER, 'moved_id' => 2],
            ['id' => 2, 'category_id' => 3, 'subject' => 'Moved', 'first_post_userid' => self::USER],
        ]);

        $this->assertSame(1, KunenaUserCleanup::summary(self::USER)['topics']);
    }
}
