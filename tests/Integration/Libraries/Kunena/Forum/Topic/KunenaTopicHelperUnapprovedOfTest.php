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
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionProperty;

/**
 * Whether a user has messages which wait for approval in a topic (he sees them on its page, so they count for the place of a
 * message): a list of topics asks it for each of its topics, and the topics of the request are looked up together.
 */
final class KunenaTopicHelperUnapprovedOfTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $container = null;

    private int $nextId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        $this->container    = Factory::$container;
        Factory::$container = $container;

        KunenaTopicHelper::cleanup();
    }

    protected function tearDown(): void
    {
        KunenaTopicHelper::cleanup();
        Factory::$container = $this->container;

        parent::tearDown();
    }

    public function getSchemasToLoad(): array
    {
        return ['kunena'];
    }

    private function message(int $topic, int $userid, int $hold): void
    {
        $this->insertRow('#__kunena_messages', ['id' => $this->nextId++, 'thread' => $topic, 'catid' => 2, 'userid' => $userid, 'hold' => $hold]);
    }

    /**
     * The topics which the request has loaded (only their ids matter here).
     *
     * @param   int[]  $ids  The topics.
     */
    private function loaded(array $ids): void
    {
        (new ReflectionProperty(KunenaTopicHelper::class, '_instances'))->setValue(null, array_fill_keys($ids, true));
    }

    public function testOnlyTheOwnMessagesWhichWaitForApprovalCount(): void
    {
        $this->message(1, 10, 1);
        $this->message(2, 11, 1);
        $this->message(3, 10, 0);
        $this->message(4, 10, 2);

        $this->assertTrue(KunenaTopicHelper::hasUnapprovedOf(1, 10));
        $this->assertFalse(KunenaTopicHelper::hasUnapprovedOf(2, 10));
        $this->assertTrue(KunenaTopicHelper::hasUnapprovedOf(2, 11));
        $this->assertFalse(KunenaTopicHelper::hasUnapprovedOf(3, 10));
        $this->assertFalse(KunenaTopicHelper::hasUnapprovedOf(4, 10));
    }

    public function testNoTopicOrNoUserHasNone(): void
    {
        $this->message(1, 10, 1);

        $this->assertFalse(KunenaTopicHelper::hasUnapprovedOf(0, 10));
        $this->assertFalse(KunenaTopicHelper::hasUnapprovedOf(1, 0));
    }

    public function testTheLoadedTopicsAreLookedUpTogether(): void
    {
        $this->loaded([1, 2, 3]);
        $this->message(3, 10, 1);

        $this->assertFalse(KunenaTopicHelper::hasUnapprovedOf(1, 10));

        // The answers of the topics 2 and 3 came with the first question: a message added since is not seen until the cleanup.
        $this->message(2, 10, 1);

        $this->assertFalse(KunenaTopicHelper::hasUnapprovedOf(2, 10));
        $this->assertTrue(KunenaTopicHelper::hasUnapprovedOf(3, 10));

        KunenaTopicHelper::cleanup();

        $this->assertTrue(KunenaTopicHelper::hasUnapprovedOf(2, 10));
    }
}
