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
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionProperty;

/**
 * The list of the banned users: a page of it is read, and every active ban is counted. Only the newest 100 bans were in the list.
 */
final class KunenaBanListTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const array CACHES = ['_instances', '_instancesByUserid', '_instancesByIP', '_useridcache'];

    /**
     * The objects of Joomla which the test replaces, put back after the test.
     */
    private array $saved = [];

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

        $this->saved = [
            'container'   => Factory::$container,
            'application' => Factory::$application,
        ];

        foreach (self::CACHES as $name) {
            $this->saved[$name] = (new ReflectionProperty(KunenaBan::class, $name))->getValue();
        }

        Factory::$container   = $container;
        Factory::$application = $application;
        $this->clearCaches();

        // 130 bans of users who exist, one which ended and one of a user who is gone.
        for ($id = 1; $id <= 132; $id++) {
            $id === 132 ?: $this->insertRow('#__users', ['id' => 100 + $id, 'name' => "User $id", 'username' => "user$id", 'params' => '']);
            $this->insertRow('#__kunena_users_banned', [
                'id'           => $id,
                'userid'       => 100 + $id,
                'blocked'      => 0,
                'expiration'   => $id === 131 ? '2020-01-01 00:00:00' : ($id % 2 ? '9999-12-31 23:59:59' : '2099-01-01 00:00:00'),
                'created_by'   => 42,
                'created_time' => '2026-01-02 03:04:05',
                'comments'     => '{}',
                'params'       => '{}',
            ]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];

            foreach (self::CACHES as $name) {
                (new ReflectionProperty(KunenaBan::class, $name))->setValue(null, $this->saved[$name]);
            }
        }

        parent::tearDown();
    }

    private function clearCaches(): void
    {
        foreach (self::CACHES as $name) {
            (new ReflectionProperty(KunenaBan::class, $name))->setValue(null, []);
        }
    }

    public function testEveryActiveBanIsCountedAndOnAPage(): void
    {
        $this->assertSame(130, KunenaBan::countBannedUsers());
        // The newest first, in a fixed order for the bans of the same second.
        $this->assertSame([110, 109, 108, 107, 106, 105, 104, 103, 102, 101], array_keys(KunenaBan::getBannedUsers(120, 30)));
        $this->assertCount(30, KunenaBan::getBannedUsers(0, 30));
    }
}
