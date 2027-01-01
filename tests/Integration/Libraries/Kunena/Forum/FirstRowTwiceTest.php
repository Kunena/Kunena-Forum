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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum;

use Exception;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\QueryMonitorInterface;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUser;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUser;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionProperty;

/**
 * The first subscription of a topic or a category, and the first "Mark read", sent twice (a double click): the other request stores the
 * row between the check and the insert of this one.
 */
final class FirstRowTwiceTest extends LibraryTestCase
{
    private const int USER = 20;

    protected function setUp(): void
    {
        parent::setUp();

        DBTestHelper::markDirty('#__kunena_user_topics');
        DBTestHelper::markDirty('#__kunena_user_categories');
        $this->user(self::USER);
        $this->insertRow('#__kunena_categories', ['id' => 1, 'parentid' => 0, 'name' => 'Section', 'alias' => 'section', 'published' => 1, 'accesstype' => 'joomla.group', 'params' => '{}']);
        $this->insertRow('#__kunena_categories', ['id' => 2, 'parentid' => 1, 'name' => 'Category', 'alias' => 'category', 'published' => 1, 'accesstype' => 'joomla.group', 'params' => '{}']);
        $this->replace(KunenaCategoryHelper::class, '_instances', []);
        KunenaCategoryHelper::initialize();
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => 2, 'subject' => 'Topic', 'first_post_id' => 5]);
        $this->replace(KunenaCategoryUserHelper::class, '_instances', []);
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setMonitor(null);

        parent::tearDown();
    }

    public function testTheSubscriptionOfATopicIsAddedToTheRowOfTheOther(): void
    {
        $mine             = new KunenaTopicUser(1, self::USER);
        $mine->subscribed = 1;
        $this->anotherRequest("#__kunena_user_topics (user_id, topic_id, category_id, posts, last_post_id, params) VALUES (20, 1, 2, 3, 9, '')");

        $this->assertTrue($this->saved($mine));
        $this->assertEquals([['subscribed' => 1, 'posts' => 3, 'last_post_id' => 9]], $this->fetchAll('SELECT subscribed, posts, last_post_id FROM #__kunena_user_topics'));
    }

    public function testTheSubscriptionOfACategoryIsAddedToTheRowOfTheOther(): void
    {
        $mine             = new KunenaCategoryUser(2, self::USER);
        $mine->subscribed = 1;
        $this->anotherRequest("#__kunena_user_categories (user_id, category_id, role, allreadtime, params) VALUES (20, 2, 1, 77, '')");

        $this->assertTrue($this->saved($mine));
        $this->assertEquals([['subscribed' => 1, 'role' => 1, 'allreadtime' => 77]], $this->fetchAll('SELECT subscribed, role, allreadtime FROM #__kunena_user_categories'));
    }

    public function testAllCategoriesAreMarkedRead(): void
    {
        $this->anotherRequest("#__kunena_user_categories (user_id, category_id, subscribed, params) VALUES (20, 2, 1, '')");

        try {
            KunenaCategoryUserHelper::markRead([2, 3], self::USER);
        } catch (Exception) {
            // The rows tell it below.
        }

        $this->getDBDriver()->setMonitor(null);
        $rows = $this->fetchAll('SELECT category_id, subscribed, allreadtime > 0 AS done FROM #__kunena_user_categories ORDER BY category_id');

        $this->assertEquals([['category_id' => 2, 'subscribed' => 1, 'done' => 1], ['category_id' => 3, 'subscribed' => 0, 'done' => 1]], $rows);
    }

    private function saved(KunenaTopicUser|KunenaCategoryUser $mine): bool|string
    {
        try {
            return $mine->save();
        } catch (Exception $e) {
            return $e->getMessage();
        } finally {
            $this->getDBDriver()->setMonitor(null);
        }
    }

    /**
     * Another request stores the row just before the first insert of this one: on a connection of its own, as this one is in a transaction
     * which is rolled back.
     */
    private function anotherRequest(string $row): void
    {
        $driver = $this->getDBDriver();
        $other  = new ($driver::class)((new ReflectionProperty(DatabaseDriver::class, 'options'))->getValue($driver));
        $driver->setMonitor(new class ($other, "INSERT INTO $row") implements QueryMonitorInterface {
            private bool $done = false;

            public function __construct(private readonly DatabaseDriver $other, private readonly string $sql)
            {
            }

            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                if (!$this->done && stripos($sql, 'INSERT') !== false) {
                    $this->done = true;
                    $this->other->setQuery($this->sql)->execute();
                    $this->other->disconnect();
                }
            }

            public function stopQuery(): void
            {
            }
        });
    }
}
