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
 * The bans of the authors of a page of a topic are loaded in one query (KunenaBan::loadByUserids()): each user gets the ban which
 * getInstanceByUserid() loads alone (the latest active one, or an empty ban), and is not looked up again.
 */
final class KunenaBanLoadByUseridsTest extends IntegrationTestCase implements DBTestInterface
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

        // The user 101 is banned for ever, 102 had a ban which ended, 103 has two active bans (the later one counts), 104 none.
        $bans = [
            1 => [101, '9999-12-31 23:59:59'],
            2 => [102, '2020-01-01 00:00:00'],
            3 => [103, '9999-12-31 23:59:59'],
            4 => [103, '2099-01-01 00:00:00'],
        ];

        foreach ($bans as $id => [$userid, $expiration]) {
            $this->insertRow('#__kunena_users_banned', [
                'id'           => $id,
                'userid'       => $userid,
                'blocked'      => 0,
                'expiration'   => $expiration,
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

    /**
     * The ban of each user: [id, exists, enabled].
     */
    private function bans(): array
    {
        $bans = [];

        foreach ([101, 102, 103, 104] as $userid) {
            $ban           = KunenaBan::getInstanceByUserid($userid, true);
            $bans[$userid] = [(int) $ban->id, $ban->exists(), $ban->isEnabled(), (int) $ban->userid];
        }

        return $bans;
    }

    public function testEachUserGetsTheBanWhichIsLoadedForThatUserAlone(): void
    {
        $alone = $this->bans();
        $this->clearCaches();

        KunenaBan::loadByUserids([101, 102, 103, 104, 0]);

        $this->assertSame($alone, $this->bans());
        $this->assertSame([101 => [1, true, true, 101], 102 => [0, false, false, 102], 103 => [4, true, true, 103], 104 => [0, false, false, 104]], $alone);
    }

    public function testTheUsersAreLookedUpInOneQueryAndNotAgain(): void
    {
        $db     = $this->getDBDriver();
        $before = $db->getCount();

        KunenaBan::loadByUserids([101, 102, 103, 104, 101]);
        $this->bans();

        $this->assertSame(1, $db->getCount() - $before);

        // Loaded already: no query.
        KunenaBan::loadByUserids([101, 104]);

        $this->assertSame(1, $db->getCount() - $before);
    }
}
