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

namespace Kunena\Tests\Integration;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Integration\KunenaActivity;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use ReflectionClass;
use ReflectionProperty;

/**
 * A test of a class of the library with the database of the tests: the container and the application of Joomla are the ones of the test,
 * no plugin is loaded, the current user is a guest and nothing is in memory. All of it is put back after the test.
 */
abstract class LibraryTestCase extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    /**
     * [class, property, value] which were replaced.
     */
    private array $replaced = [];

    /**
     * The container, the application and the language of Joomla.
     */
    private ?array $joomla = null;

    /**
     * The settings of Kunena which the test needs.
     */
    protected array $settings = [];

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
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        $application->method('getLanguage')->willReturn($language);

        $this->joomla         = [Factory::$container, Factory::$application, Factory::$language];
        Factory::$container   = $container;
        Factory::$application = $application;
        Factory::$language    = $language;

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, $this->settings);

        $this->replace(KunenaConfig::class, 'instance', $config);
        $this->replace(PluginHelper::class, 'plugins', []);
        $this->replace(KunenaAvatar::class, 'instance', new KunenaAvatar());
        $this->replace(KunenaActivity::class, 'instance', false);
        $this->replace(KunenaUserHelper::class, '_instances', []);
        $this->replace(KunenaUserHelper::class, '_me', KunenaUserHelper::get(0));
        $this->replace(KunenaTopicHelper::class, '_instances', []);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->replaced) as [$class, $name, $value]) {
            (new ReflectionProperty($class, $name))->setValue(null, $value);
        }

        $this->replaced = [];

        if ($this->joomla) {
            [Factory::$container, Factory::$application, Factory::$language] = $this->joomla;
        }

        parent::tearDown();
    }

    /**
     * Give a static property a value until the end of the test.
     */
    protected function replace(string $class, string $name, mixed $value): void
    {
        $property         = new ReflectionProperty($class, $name);
        $this->replaced[] = [$class, $name, $property->getValue()];
        $property->setValue(null, $value);
    }

    /**
     * A user of Joomla, with a profile of Kunena unless $profile is null.
     */
    protected function user(int $id, ?array $profile = []): void
    {
        $this->insertRow('#__users', ['id' => $id, 'name' => "Name $id", 'username' => "user$id", 'email' => "user$id@example.org", 'params' => '{"timezone":"Europe/Amsterdam"}']);

        if ($profile !== null) {
            $this->insertRow('#__kunena_users', $profile + ['userid' => $id, 'posts' => 0]);
        }
    }
}
