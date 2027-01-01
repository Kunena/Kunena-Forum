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

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Monitor\DebugMonitor;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use RuntimeException;

/**
 * The recount of the topics and a deleted topic with a reply which waits for approval: deleting the topic leaves the reply waiting
 * (it comes back with the topic). The recount made the deleted topic "waiting for approval" again, with that reply as its first post
 * (its author could open the topic again).
 */
final class KunenaTopicHelperRecountDeletedTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int CATEGORY = 2;

    private const int TOPIC = 1;

    /**
     * The objects of Joomla which the test replaces, put back after the test.
     */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The helper needs the framework of Joomla.
        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        // The helper reads the database of the container of Joomla: that is the database of the tests here. When a query fails,
        // the helper gives the error to the application, an administrator one, which throws it: the test fails with the error of
        // the database.
        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'administrator');
        $application->method('enqueueMessage')->willReturnCallback(static function ($message): never {
            throw new RuntimeException($message);
        });

        $this->saved = [
            'container'   => Factory::$container,
            'application' => Factory::$application,
        ];

        Factory::$container   = $container;
        Factory::$application = $application;

        $this->insertRow('#__kunena_categories', ['id' => self::CATEGORY, 'parentid' => 0, 'name' => 'Category', 'alias' => '2-category', 'published' => 1]);

        // The topic was deleted by a moderator (its messages too); the reply of another member still waits for approval.
        $this->insertRow('#__kunena_topics', ['id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subject' => 'Deleted', 'hold' => 3, 'posts' => 1,
            'first_post_id' => 1, 'first_post_userid' => 42, 'last_post_id' => 1, 'last_post_userid' => 42]);
        $this->insertRows('#__kunena_messages', [
            ['id' => 1, 'parent' => 0, 'thread' => self::TOPIC, 'catid' => self::CATEGORY, 'subject' => 'Deleted', 'time' => 1000, 'hold' => 3, 'userid' => 42],
            ['id' => 2, 'parent' => 1, 'thread' => self::TOPIC, 'catid' => self::CATEGORY, 'subject' => 'Deleted', 'time' => 1100, 'hold' => 1, 'userid' => 43],
        ]);
        $this->insertRows('#__kunena_messages_text', [
            ['mesid' => 1, 'message' => 'The first post.'],
            ['mesid' => 2, 'message' => 'A reply which waits.'],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
        }

        parent::tearDown();
    }

    public function testTheRecountLeavesTheDeletedTopicDeleted(): void
    {
        KunenaTopicHelper::recount();

        $this->assertSame([['hold' => 3, 'first_post_id' => 1]], $this->topic(self::TOPIC));
    }

    /**
     * A topic whose messages were all deleted for ever (the purge of the trash recounts its topics by their ids) is marked empty
     * (hold 4, no posts). The recount of a list of topics found no empty topic, so it kept its posts and its last post.
     */
    public function testTheRecountOfAListOfTopicsMarksATopicWithoutMessagesEmpty(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 7, 'category_id' => self::CATEGORY, 'subject' => 'Purged', 'hold' => 3, 'posts' => 2,
            'first_post_id' => 70, 'last_post_id' => 71]);

        KunenaTopicHelper::recount([7]);

        $this->assertSame([['hold' => 4, 'first_post_id' => 0]], $this->topic(7));
    }

    /**
     * A shown topic whose messages are all in the trash goes to the trash too: it was marked empty (hold 4), and was nowhere to be found.
     */
    public function testAShownTopicWithDeletedMessagesOnlyGoesToTheTrash(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 8, 'category_id' => self::CATEGORY, 'subject' => 'Damaged', 'hold' => 0, 'posts' => 2]);

        foreach ([80, 81] as $id) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => 8, 'catid' => self::CATEGORY, 'subject' => 'Damaged', 'time' => 1000 + $id, 'hold' => 2, 'userid' => 42]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => 'Text']);
        }

        KunenaTopicHelper::recount(false, 1, 5000);

        $this->assertSame([['hold' => 2, 'first_post_id' => 80]], $this->topic(8));
        $this->assertSame([['hold' => 3, 'first_post_id' => 1]], $this->topic(self::TOPIC));
    }

    /**
     * The recount in parts reads the messages of its own topics only.
     */
    public function testAPartReadsTheMessagesOfItsTopicsOnly(): void
    {
        $monitor = new DebugMonitor();
        $this->getDBDriver()->setMonitor($monitor);

        try {
            KunenaTopicHelper::recount(false, 1, 5000);
        } finally {
            $this->getDBDriver()->setMonitor(null);
        }

        $grouped = array_filter($monitor->getLogs(), static fn ($query): bool => str_contains($query, 'GROUP BY'));

        $this->assertNotEmpty($grouped);

        foreach ($grouped as $query) {
            $this->assertStringContainsString('`m`.`thread` BETWEEN 1 AND 5000', $query);
        }

        $this->assertSame([['hold' => 3, 'first_post_id' => 1]], $this->topic(self::TOPIC));
    }

    /**
     * The state and the first post of a topic, as they are in the database.
     */
    private function topic(int $id): array
    {
        return array_map(static fn ($row): array => array_map(intval(...), $row), $this->fetchAll('SELECT hold, first_post_id FROM #__kunena_topics WHERE id = ' . $id));
    }
}
