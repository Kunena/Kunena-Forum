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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Tools\KunenaModeratorActivity;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The report of the activity of the moderators (Tools) counts the posts which wait for a moderator as the moderation queue lists
 * them, which the report links to: it counted a reply of a topic in the trash (the queue leaves it out) and left out a scheduled
 * reply held for review (the queue lists it).
 */
class KunenaModeratorActivityQueueTest extends IntegrationTestCase implements DBTestInterface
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
        $container->share('DatabaseDriver', static fn () => $driver);
        $container->share(DatabaseInterface::class, static fn () => $driver);

        $config   = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['logModeration' => 1]);
        $instance = new ReflectionProperty(KunenaConfig::class, 'instance');

        $this->saved = ['container' => Factory::$container, 'config' => $instance->getValue()];

        Factory::$container = $container;
        $instance->setValue(null, $config);

        // A published topic and a topic in the trash.
        $this->insertRows('#__kunena_topics', [
            ['id' => 1, 'category_id' => 2, 'subject' => 'Open', 'hold' => 0],
            ['id' => 2, 'category_id' => 2, 'subject' => 'Trashed', 'hold' => 3],
        ]);
        $this->insertRows('#__kunena_messages', [
            // Waits for a moderator.
            ['id' => 10, 'parent' => 0, 'thread' => 1, 'catid' => 2, 'subject' => 'Waits', 'time' => 1000, 'hold' => 1],
            // In a topic of the trash: not in the queue.
            ['id' => 11, 'parent' => 0, 'thread' => 2, 'catid' => 2, 'subject' => 'Trashed', 'time' => 500, 'hold' => 1],
            // Scheduled and held for review: in the queue.
            ['id' => 12, 'parent' => 10, 'thread' => 1, 'catid' => 2, 'subject' => 'Review', 'time' => 2000, 'hold' => 1, 'scheduled_time' => 2100000000, 'scheduled_review' => 1],
            // Scheduled, waits for its date: not in the queue.
            ['id' => 13, 'parent' => 10, 'thread' => 1, 'catid' => 2, 'subject' => 'Later', 'time' => 3000, 'hold' => 1, 'scheduled_time' => 2100000000, 'scheduled_review' => 0],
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

    public function testTheQueueIsCountedAsTheModerationQueue(): void
    {
        $this->assertSame(['count' => 2, 'oldest' => 1000], KunenaModeratorActivity::reportOnSite(30, 2000000000)['queue']);
    }
}
