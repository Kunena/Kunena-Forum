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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The first and the last message of a topic in its state, which a topic looks up again when its first or last message is deleted,
 * moved or restored (KunenaTopic::update()): by time, then by id, with its text. The time is found first in the key of the topic:
 * with ORDER BY time LIMIT 1 MySQL read the key of the time of the whole forum for a big topic (0.5 s).
 */
final class KunenaTopicEdgePostTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $container = null;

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

        $this->container    = Factory::$container;
        Factory::$container = $container;

        // Topic 1: messages of three states, two of them at the same first and last times; topic 2 is another topic.
        foreach (
            [
                [1, 1, 300, 0], [2, 1, 100, 0], [3, 1, 100, 0], [4, 1, 50, 2], [5, 1, 300, 0], [6, 1, 400, 2], [7, 1, 200, 1],
                [8, 2, 10, 0], [9, 2, 900, 0],
            ] as [$id, $thread, $time, $hold]
        ) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $thread, 'catid' => 2, 'time' => $time, 'hold' => $hold, 'name' => "Author $id"]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Text $id"]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->container !== null) {
            Factory::$container = $this->container;
        }

        parent::tearDown();
    }

    public function getSchemasToLoad(): array
    {
        return ['kunena'];
    }

    /**
     * The first or last message of a topic in a state: [id, time, text], or null.
     */
    private static function edge(int $id, int $hold, bool $last): ?array
    {
        $topic       = (new ReflectionClass(KunenaTopic::class))->newInstanceWithoutConstructor();
        $topic->id   = $id;
        $topic->hold = $hold;

        $post = (new ReflectionMethod(KunenaTopic::class, 'loadEdgePost'))->invoke($topic, $last);

        return $post ? [(int) $post->id, (int) $post->time, $post->message] : null;
    }

    public function testTheFirstMessageIsTheEarliestAndTheLowestIdAtItsTime(): void
    {
        $this->assertSame([2, 100, 'Text 2'], self::edge(1, 0, false));
    }

    public function testTheLastMessageIsTheLatestAndTheHighestIdAtItsTime(): void
    {
        $this->assertSame([5, 300, 'Text 5'], self::edge(1, 0, true));
    }

    public function testOnlyTheMessagesOfTheStateOfTheTopicCount(): void
    {
        $this->assertSame([4, 50, 'Text 4'], self::edge(1, 2, false));
        $this->assertSame([6, 400, 'Text 6'], self::edge(1, 2, true));
        $this->assertSame([7, 200, 'Text 7'], self::edge(1, 1, true));
    }

    public function testAMessageWithoutTextIsPassedOver(): void
    {
        $this->insertRow('#__kunena_messages', ['id' => 10, 'thread' => 1, 'catid' => 2, 'time' => 20, 'hold' => 0]);
        $this->insertRow('#__kunena_messages', ['id' => 11, 'thread' => 1, 'catid' => 2, 'time' => 999, 'hold' => 0]);

        $this->assertSame([2, 100, 'Text 2'], self::edge(1, 0, false));
        $this->assertSame([5, 300, 'Text 5'], self::edge(1, 0, true));
    }

    public function testATopicWithoutMessageInItsStateHasNone(): void
    {
        $this->assertNull(self::edge(1, 3, false));
        $this->assertNull(self::edge(2, 1, true));
    }
    /**
     * A query which fails is no topic without posts: the restore of a topic deleted it with all its posts.
     */
    public function testAFailedQueryIsNoTopicWithoutPosts(): void
    {
        $driver = $this->getDBDriver();
        $db     = $this->createStub(DatabaseDriver::class);
        $db->method('createQuery')->willReturnCallback(static fn (): object => $driver->createQuery());
        $db->method('quoteName')->willReturnCallback(static fn (string|array $name, mixed $as = null): string|array => $driver->quoteName($name, $as));
        $db->method('setQuery')->willThrowException(new ExecutionFailureException('SELECT', 'Deadlock found when trying to get lock', 1213));
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $db);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $db);
        Factory::$container = $container;

        $this->expectException(ExecutionFailureException::class);
        self::edge(1, 0, false);
    }
}
