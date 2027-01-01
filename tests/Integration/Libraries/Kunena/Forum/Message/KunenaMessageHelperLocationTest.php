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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Message;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * The place of messages of several topics and states, looked up together (the search results, the tabs of a profile): a topic with
 * three messages or more in the lookup (the topic 1) is read once for all of them, the messages of the other topics (the topic 2) are
 * looked up together, from the nearer side of each message. Each message counts the messages of each state before and after it.
 */
final class KunenaMessageHelperLocationTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $container = null;

    protected function setUp(): void
    {
        parent::setUp();

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        $this->container    = Factory::$container;
        Factory::$container = $container;

        KunenaMessageHelper::cleanup();

        // The topic 1 in the order of its page: 5 (deleted), 1, 2 (waits for approval), 3 (same second as 2), 4. The topic 2: 10, 11.
        $messages = [
            1  => [1, 100, 0],
            2  => [1, 200, 1],
            3  => [1, 200, 0],
            4  => [1, 300, 0],
            5  => [1, 50, 2],
            10 => [2, 100, 0],
            11 => [2, 150, 0],
        ];

        foreach ($messages as $id => [$thread, $time, $hold]) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $thread, 'catid' => 2, 'time' => $time, 'hold' => $hold]);
        }

        KunenaMessageHelper::loadLocation([1, 2, 3, 10, 11, 99]);
    }

    protected function tearDown(): void
    {
        KunenaMessageHelper::cleanup();
        Factory::$container = $this->container;

        parent::tearDown();
    }

    public function getSchemasToLoad(): array
    {
        return ['kunena'];
    }

    public function testTheMessagesOfEachStateAreCountedBeforeAndAfter(): void
    {
        $this->assertSame(1, KunenaMessageHelper::getLocation(3, 'asc', [0 => 0]));
        $this->assertSame(2, KunenaMessageHelper::getLocation(3, 'asc', [0 => 0, 1 => 1]));
        $this->assertSame(3, KunenaMessageHelper::getLocation(3, 'asc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(1, KunenaMessageHelper::getLocation(3, 'desc', [0 => 0]));
        $this->assertSame(1, KunenaMessageHelper::getLocation(3, 'desc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(2, KunenaMessageHelper::getLocation(3, 'both', [0 => 0]));
    }

    public function testTheMessagesOfTheSameSecondAreInTheOrderOfTheirIds(): void
    {
        $this->assertSame(2, KunenaMessageHelper::getLocation(2, 'asc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(2, KunenaMessageHelper::getLocation(2, 'desc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(1, KunenaMessageHelper::getLocation(1, 'asc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(2, KunenaMessageHelper::getLocation(1, 'desc', [0 => 0]));
    }

    public function testTwoMessagesOfEachTopicOfAListAreLookedUpInOneQuery(): void
    {
        foreach ([3, 4, 5] as $topic) {
            foreach ([1, 2] as $number) {
                $this->insertRow('#__kunena_messages', ['id' => $topic * 10 + $number, 'thread' => $topic, 'catid' => 2, 'time' => 100 * $number, 'hold' => 0]);
            }
        }

        $db     = $this->getDBDriver();
        $before = $db->getCount();

        KunenaMessageHelper::loadLocation([31, 32, 41, 42, 51, 52]);

        // The messages, the number of the messages of the topics, and the places: not one more query for each topic.
        $this->assertSame(3, $db->getCount() - $before);

        foreach ([31 => 0, 32 => 1, 41 => 0, 42 => 1, 51 => 0, 52 => 1] as $id => $place) {
            $this->assertSame($place, KunenaMessageHelper::getLocation($id, 'asc', [0 => 0]));
        }
    }

    public function testTwoMessagesOfATopicCountTheNearerSideOfEachState(): void
    {
        // The topic 1 looked up with two messages (as a list of topics does): the message 2 is counted from the start of the topic, the
        // message 4 from its end, and both have the places they have when the topic is read for three messages.
        KunenaMessageHelper::cleanup();
        KunenaMessageHelper::loadLocation([2, 4]);

        $this->assertSame(2, KunenaMessageHelper::getLocation(2, 'asc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(2, KunenaMessageHelper::getLocation(2, 'desc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(1, KunenaMessageHelper::getLocation(2, 'asc', [0 => 0]));
        $this->assertSame(2, KunenaMessageHelper::getLocation(4, 'asc', [0 => 0]));
        $this->assertSame(4, KunenaMessageHelper::getLocation(4, 'asc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(0, KunenaMessageHelper::getLocation(4, 'desc', [0 => 0, 1 => 1, 2 => 2]));
    }

    public function testTheMessagesOfAnotherTopicAreNotCounted(): void
    {
        $this->assertSame(0, KunenaMessageHelper::getLocation(10, 'asc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(1, KunenaMessageHelper::getLocation(10, 'desc', [0 => 0, 1 => 1, 2 => 2]));
        $this->assertSame(1, KunenaMessageHelper::getLocation(11, 'asc', [0 => 0]));
        $this->assertSame(0, KunenaMessageHelper::getLocation(11, 'desc', [0 => 0]));
    }

    public function testAMessageWhichDoesNotExistHasNoPlace(): void
    {
        $this->assertSame(0, KunenaMessageHelper::getLocation(99, 'asc', [0 => 0]));
        $this->assertSame(0, KunenaMessageHelper::getLocation(99, 'desc', [0 => 0]));
    }
}
