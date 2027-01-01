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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic\User;

use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * The recount of the user topics after a split (issue #2336): the reply of user B was split from topic 1 into topic 2, and his row
 * of topic 1 kept its posts, because its last post still existed (in topic 2). The post counter of B counted his reply twice.
 */
final class KunenaTopicUserHelperTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int USER_A = 10;

    private const int USER_B = 20;

    /**
     * The tables of Kunena, and the users of Joomla (the recount counts only them).
     */
    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    private function topic(int $id, int $firstPostId): void
    {
        $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => "Topic $id", 'first_post_id' => $firstPostId]);
    }

    private function message(int $id, int $thread, int $parent, int $userid): void
    {
        $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $parent, 'thread' => $thread, 'catid' => 2, 'userid' => $userid, 'hold' => 0]);
    }

    /**
     * The state after the split of the reply of B into topic 2, before the recount: the row of B for topic 1 is the one of before
     * the split.
     *
     * @param   array<string, int|null>  $staleRow
     */
    private function splitReply(array $staleRow = []): void
    {
        $this->topic(1, 1);
        $this->topic(2, 2);
        $this->message(1, 1, 0, self::USER_A);
        $this->message(2, 2, 0, self::USER_B);
        $this->users();

        $this->insertRow('#__kunena_user_topics', ['user_id' => self::USER_A, 'topic_id' => 1, 'category_id' => 2, 'posts' => 1, 'last_post_id' => 1, 'owner' => 1, 'params' => '']);
        $this->insertRow('#__kunena_user_topics', $staleRow + ['user_id' => self::USER_B, 'topic_id' => 1, 'category_id' => 2, 'posts' => 1, 'last_post_id' => 2, 'owner' => 0, 'params' => '']);
    }

    /**
     * @return  array  The rows of the user, by topic.
     */
    /**
     * The accounts of Joomla of the two authors.
     */
    private function users(): void
    {
        $this->insertRows('#__users', [
            ['id' => self::USER_A, 'name' => 'A', 'username' => 'a', 'email' => 'a@example.test', 'params' => '{}'],
            ['id' => self::USER_B, 'name' => 'B', 'username' => 'b', 'email' => 'b@example.test', 'params' => '{}'],
        ]);
    }

    private function rows(int $user): array
    {
        $rows = [];

        foreach ($this->fetchAll('SELECT * FROM #__kunena_user_topics WHERE user_id = ' . $user) as $row) {
            $rows[(int) $row['topic_id']] = $row;
        }

        return $rows;
    }

    private function assertRepaired(): void
    {
        $b = $this->rows(self::USER_B);

        $this->assertSame([2], array_keys(array_filter($b, static fn (array $row): bool => (int) $row['posts'] > 0)));
        $this->assertSame(1, (int) $b[2]['posts']);
        $this->assertSame(1, array_sum(array_map(static fn (array $row): int => (int) $row['posts'], $b)));

        $a = $this->rows(self::USER_A);

        $this->assertSame(1, (int) $a[1]['posts']);
        $this->assertSame(1, (int) $a[1]['owner']);
    }

    public function testTheRowOfTheOldTopicIsDeletedAfterASplit(): void
    {
        $this->splitReply();

        KunenaTopicUserHelper::recountRows($this->getDBDriver(), [1, 2]);

        $this->assertRepaired();
        $this->assertArrayNotHasKey(1, $this->rows(self::USER_B));
    }

    /**
     * A row which the recount or a post made has no params (NULL, not an empty text): it was never deleted, and the table kept a row
     * without a post, a favorite or a subscription for each topic which the user had left.
     */
    public function testARowWithoutParamsIsDeletedToo(): void
    {
        $this->splitReply(['params' => null]);

        $this->assertNull($this->rows(self::USER_B)[1]['params']);

        KunenaTopicUserHelper::recountRows($this->getDBDriver(), [1, 2]);

        $this->assertRepaired();
        $this->assertArrayNotHasKey(1, $this->rows(self::USER_B));
    }

    public function testASubscriptionKeepsTheResetRow(): void
    {
        $this->splitReply(['subscribed' => 1]);

        KunenaTopicUserHelper::recountRows($this->getDBDriver(), [1, 2]);

        $this->assertRepaired();

        $row = $this->rows(self::USER_B)[1];

        $this->assertSame([0, 0, 0, 1, 0], [(int) $row['posts'], (int) $row['last_post_id'], (int) $row['owner'], (int) $row['subscribed'], (int) $row['favorite']]);
    }

    public function testAFavoriteKeepsTheResetRow(): void
    {
        $this->splitReply(['favorite' => 1]);

        KunenaTopicUserHelper::recountRows($this->getDBDriver(), [1, 2]);

        $this->assertRepaired();

        $row = $this->rows(self::USER_B)[1];

        $this->assertSame([0, 0, 0, 0, 1], [(int) $row['posts'], (int) $row['last_post_id'], (int) $row['owner'], (int) $row['subscribed'], (int) $row['favorite']]);
    }

    /**
     * Only the empty rows of the recounted topics are deleted: a row of another topic, and a row with settings, stay.
     */
    public function testOnlyTheEmptyRowsOfTheRecountedTopicsAreDeleted(): void
    {
        $this->splitReply();
        $this->topic(3, 0);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::USER_B, 'topic_id' => 3, 'category_id' => 2, 'posts' => 0, 'last_post_id' => 0, 'owner' => 0, 'params' => '']);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::USER_A, 'topic_id' => 2, 'category_id' => 2, 'posts' => 0, 'last_post_id' => 0, 'owner' => 0, 'params' => '{"x":1}']);

        KunenaTopicUserHelper::recountRows($this->getDBDriver(), [1, 2]);

        $this->assertRepaired();
        $this->assertSame([2, 3], array_keys($this->rows(self::USER_B)));
        $this->assertSame([1, 2], array_keys($this->rows(self::USER_A)));
    }

    public function testTheFullRecountRepairsIt(): void
    {
        $this->splitReply();

        // Tools > Recount statistics: no topic ids.
        KunenaTopicUserHelper::recountRows($this->getDBDriver(), false);

        $this->assertRepaired();
        $this->assertArrayNotHasKey(1, $this->rows(self::USER_B));
    }

    /**
     * A deleted user keeps his posts (with his id), but the deletion removed his rows of the topics: a recount (Tools > Recount,
     * the move or the delete of a post) made them again, for a user who is no more.
     */
    public function testARecountMakesNoRowsForADeletedUser(): void
    {
        $this->splitReply();
        $this->message(3, 2, 2, 30);

        KunenaTopicUserHelper::recountRows($this->getDBDriver(), false);

        $this->assertSame([], $this->rows(30));
        $this->assertRepaired();
    }
}
