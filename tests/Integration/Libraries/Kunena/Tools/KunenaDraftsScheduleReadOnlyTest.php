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

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Tools\KunenaDraftsSchedule;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * "Publish now" of the scheduled replies (Tools, Drafts and scheduled replies) changes nothing in read-only mode, where nothing is
 * published: the time of the chosen replies was set to now first, so their own time was lost, the tool said "0 published", and the
 * task published them as soon as the read-only mode ended, not at their time.
 */
final class KunenaDraftsScheduleReadOnlyTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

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

        // The forum in read-only mode.
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['readOnly' => 1, 'boardOffline' => 0]);

        $instance    = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->saved = ['container' => Factory::$container, 'config' => $instance->getValue()];

        Factory::$container = $container;
        $instance->setValue(null, $config);

        // A reply scheduled for later.
        $this->insertRow('#__kunena_messages', [
            'id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => 2, 'userid' => 42, 'subject' => 'Later', 'time' => 1000, 'hold' => 1,
            'scheduled_time' => 2100000000, 'scheduled_review' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container = $this->saved['container'];
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        }

        parent::tearDown();
    }

    public function testNothingChangesInReadOnlyMode(): void
    {
        $result = KunenaDraftsSchedule::publishNowOnSite([1], 2000000000);

        $this->assertSame(0, $result['published']);
        $this->assertSame(2100000000, (int) $this->fetchAll('SELECT scheduled_time FROM #__kunena_messages WHERE id = 1')[0]['scheduled_time']);
    }

    /**
     * Nor while the forum is offline: the task waits then too.
     */
    public function testNothingChangesWhileTheForumIsOffline(): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['readOnly' => 0, 'boardOffline' => 1]);

        $this->assertSame(['published' => 0, 'skipped' => 1], KunenaDraftsSchedule::publishNowOnSite([1], 2000000000));
        $this->assertSame(2100000000, (int) $this->fetchAll('SELECT scheduled_time FROM #__kunena_messages WHERE id = 1')[0]['scheduled_time']);
    }
}
