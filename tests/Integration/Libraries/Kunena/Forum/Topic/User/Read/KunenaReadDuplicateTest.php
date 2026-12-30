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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic\User\Read;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Forum\Topic\User\Read\KunenaRead;
use Kunena\Forum\Libraries\Tables\KunenaUserRead;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * A read mark which was not there when the page loaded it, and which another request of the user made since (two tabs, a double
 * click on the link of the first unread post): the insert was a duplicate of the key, and the page an error page.
 */
class KunenaReadDuplicateTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $container = null;

    private mixed $application = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver     = $this->getDBDriver();
        $dispatcher = new Dispatcher();
        $container  = new Container();
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);

        // The tables take the dispatcher of the application.
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);

        $this->container      = Factory::$container;
        $this->application    = Factory::$application;
        Factory::$container   = $container;
        Factory::$application = $application;
    }

    protected function tearDown(): void
    {
        if ($this->container !== null) {
            Factory::$container   = $this->container;
            Factory::$application = $this->application;
        }

        parent::tearDown();
    }

    public function testAMarkMadeByAnotherRequestIsUpdated(): void
    {
        // The mark as this request loaded it: none.
        $read = (new ReflectionClass(UncheckedRead::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaRead::class, '_db'))->setValue($read, $this->getDBDriver());
        (new ReflectionProperty(KunenaRead::class, '_exists'))->setValue($read, false);
        $read->user_id     = 42;
        $read->topic_id    = 5;
        $read->category_id = 2;

        // The other request.
        $this->insertRow('#__kunena_user_read', ['user_id' => 42, 'topic_id' => 5, 'category_id' => 2, 'message_id' => 7, 'time' => 1000]);

        $read->message_id = 8;
        $read->time       = 2000;

        $this->assertTrue($read->save());
        $this->assertSame([['message_id' => 8, 'time' => 2000]], $this->fetchAll('SELECT message_id, time FROM #__kunena_user_read WHERE user_id = 42 AND topic_id = 5'));
    }
}

/**
 * The mark of the test: its user and its topic are not checked (the helpers of the users and topics need a whole site).
 */
class UncheckedRead extends KunenaRead
{
    public function getTable($type = 'Kunena\\Forum\\Libraries\\Tables\\', $prefix = 'KunenaUserRead'): KunenaUserRead
    {
        return new class (Factory::getContainer()->get(DatabaseInterface::class)) extends KunenaUserRead {
            public function check(): bool
            {
                return true;
            }
        };
    }

    public function load($topic_id = null, $user = null): bool
    {
        return true;
    }
}
