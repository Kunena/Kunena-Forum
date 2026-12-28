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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Session\KunenaSession;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The "new" indicator of a list of topics, run on the real tables: the number of new messages of each topic and the link to the
 * first of them count the messages after the last time the topic was read, by the user, by "Mark Topics Read" of its category
 * or in the session, whichever is the latest.
 */
class KunenaTopicHelperNewStatusTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int USER = 42;

    private const int OTHER_USER = 43;

    private mixed $container = null;

    private mixed $application = null;

    /**
     * The static values of the classes which the test replaced: [class, property, old value].
     */
    private array $saved = [];

    private int $messageId = 0;

    /**
     * The "mark all read" time of the session.
     */
    private int $allRead = 0;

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

        // The tables of Joomla (the read times of the categories) take the dispatcher of the application.
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);

        $this->container      = Factory::$container;
        $this->application    = Factory::$application;
        Factory::$container   = $container;
        Factory::$application = $application;

        $this->allRead = time() - 86400;

        $session = $this->createStub(KunenaSession::class);
        $session->method('getAllReadTime')->willReturn($this->allRead);

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['showNew' => 1]);

        $category     = (new ReflectionClass(KunenaCategory::class))->newInstanceWithoutConstructor();
        $category->id = 2;

        // No plugin and no access rules: the helper of the categories loads them when it is loaded.
        $this->replace(PluginHelper::class, 'plugins', []);
        $this->replace(KunenaAccess::class, 'instance', $this->createStub(KunenaAccess::class));
        $this->replace(KunenaFactory::class, 'session', $session);
        $this->replace(KunenaConfig::class, 'instance', $config);
        $this->replace(KunenaCategoryHelper::class, '_instances', [2 => $category]);
        $this->replace(KunenaCategoryUserHelper::class, '_instances', []);
        // The category of a topic gives the times of the current user.
        $this->replace(KunenaUserHelper::class, '_me', self::user(self::USER));
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->saved) as [$class, $name, $value]) {
            (new ReflectionProperty($class, $name))->setValue(null, $value);
        }

        if ($this->container !== null) {
            Factory::$container   = $this->container;
            Factory::$application = $this->application;
        }

        parent::tearDown();
    }

    private function replace(string $class, string $name, mixed $value): void
    {
        $property      = new ReflectionProperty($class, $name);
        $this->saved[] = [$class, $name, $property->getValue()];
        $property->setValue(null, $value);
    }

    public function getSchemasToLoad(): array
    {
        return ['kunena'];
    }

    private static function user(int $userid): KunenaUser
    {
        $reflection   = new ReflectionClass(KunenaUser::class);
        $user         = $reflection->newInstanceWithoutConstructor();
        $user->userid = $userid;
        $reflection->getProperty('_exists')->setValue($user, true);

        return $user;
    }

    /**
     * A topic with its messages, given by their times after the "mark all read" time of the session (offset => [hold, moved]).
     *
     * @param   int    $id        The topic.
     * @param   array  $messages  offset => [hold, moved].
     *
     * @return  KunenaTopic
     */
    private function topic(int $id, array $messages): KunenaTopic
    {
        $topic                 = (new ReflectionClass(KunenaTopic::class))->newInstanceWithoutConstructor();
        $topic->id             = $id;
        $topic->category_id    = 2;
        $topic->last_post_time = $this->allRead + max(array_keys($messages));
        $topic->last_post_id   = 0;

        $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => "Topic $id", 'last_post_time' => $topic->last_post_time]);

        foreach ($messages as $offset => [$hold, $moved]) {
            $this->insertRow('#__kunena_messages', [
                'id'     => ++$this->messageId,
                'thread' => $id,
                'catid'  => 2,
                'time'   => $this->allRead + $offset,
                'hold'   => $hold,
                'moved'  => $moved,
            ]);

            if (!$hold && !$moved) {
                $topic->last_post_id = $this->messageId;
            }
        }

        return $topic;
    }

    private function read(int $topic, int $offset, int $user = self::USER): void
    {
        $this->insertRow('#__kunena_user_read', [
            'user_id'     => $user,
            'topic_id'    => $topic,
            'category_id' => 2,
            'message_id'  => 0,
            'time'        => $this->allRead + $offset,
        ]);
    }

    /**
     * The new messages of each topic: [first new message, number of new messages].
     *
     * @param   KunenaTopic[]  $topics  The topics.
     *
     * @return  array
     */
    private function newStatus(array $topics): array
    {
        KunenaTopicHelper::fetchNewStatus($topics, self::user(self::USER));

        $status = [];

        foreach ($topics as $topic) {
            $status[$topic->id] = [(int) $topic->lastread, (int) $topic->unread];
        }

        return $status;
    }

    public function testTheMessagesAfterTheLatestTimeOfTheTopicTheCategoryAndTheSessionAreNew(): void
    {
        // Never opened: the messages after the session time.
        $never = $this->topic(1, [-10 => [0, 0], 10 => [0, 0], 20 => [0, 0]]);
        // Read at 15 (the read time of another user is later).
        $read = $this->topic(2, [10 => [0, 0], 20 => [0, 0], 30 => [0, 0]]);
        $this->read(2, 15);
        $this->read(2, 25, self::OTHER_USER);
        // Read before the session time: the session time counts.
        $old = $this->topic(3, [-20 => [0, 0], -5 => [0, 0], 5 => [0, 0]]);
        $this->read(3, -15);
        // Read after its last message.
        $done = $this->topic(4, [10 => [0, 0]]);
        $this->read(4, 10);

        $this->assertSame([1 => [2, 2], 2 => [5, 2], 3 => [9, 1], 4 => [10, 0]], $this->newStatus([$never, $read, $old, $done]));
    }

    public function testTheMessagesBeforeTheCategoryWasMarkedReadAreNotNew(): void
    {
        $topic = $this->topic(1, [10 => [0, 0], 20 => [0, 0], 30 => [0, 0]]);
        $this->read(1, 5);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::USER, 'category_id' => 2, 'allreadtime' => $this->allRead + 15]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::OTHER_USER, 'category_id' => 2, 'allreadtime' => $this->allRead + 25]);

        $this->assertSame([1 => [2, 2]], $this->newStatus([$topic]));
    }

    public function testNewMessagesWhichAreUnapprovedOrMovedDoNotCount(): void
    {
        $topic = $this->topic(1, [10 => [1, 0], 20 => [0, 1], 30 => [0, 0], 40 => [2, 0]]);

        $this->assertSame([1 => [3, 1]], $this->newStatus([$topic]));
    }

    public function testTheFirstNewMessageIsTheEarliestInTime(): void
    {
        // A scheduled reply keeps the id it got when it was written: the second message is the earlier one.
        $topic = $this->topic(1, [30 => [0, 0], 20 => [0, 0]]);

        $this->assertSame([1 => [2, 2]], $this->newStatus([$topic]));
    }

    public function testOfTheNewMessagesOfOneSecondTheLowestIdIsFirstAndTheUnapprovedOrMovedOnesArePassedOver(): void
    {
        // The first unread message is found in two steps (the time of the first one, then the lowest id of that time): an unapproved
        // and a moved message of that second have lower ids, but are not new.
        $topic = $this->topic(1, [10 => [1, 0], 20 => [0, 0]]);

        foreach ([[0, 1], [0, 0], [0, 0]] as [$hold, $moved]) {
            $this->insertRow('#__kunena_messages', ['id' => ++$this->messageId, 'thread' => 1, 'catid' => 2, 'time' => $this->allRead + 10, 'hold' => $hold, 'moved' => $moved]);
        }

        // Messages 1 (unapproved) and 3 (moved) are of the same second as 4 and 5; 2 is later.
        $this->assertSame([1 => [4, 3]], $this->newStatus([$topic]));
    }
}
