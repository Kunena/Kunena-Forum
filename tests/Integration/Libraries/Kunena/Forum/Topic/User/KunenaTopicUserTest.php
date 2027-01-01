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

use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUser;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;

/**
 * What a user has in a topic: his number of posts, his last post, whether he started it, his subscription and favorite.
 */
final class KunenaTopicUserTest extends LibraryTestCase
{
    private const int USER = 20;

    private const int TOPIC = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // The class writes the table itself.
        DBTestHelper::markDirty('#__kunena_user_topics');

        $this->user(self::USER);
        $this->insertRow('#__kunena_topics', ['id' => self::TOPIC, 'category_id' => 2, 'subject' => 'Topic', 'first_post_id' => 5]);
    }

    /**
     * @param   array<string, int>  $row
     */
    private function message(int $id, array $row = []): KunenaMessage
    {
        $message = (new ReflectionClass(KunenaMessage::class))->newInstanceWithoutConstructor();

        foreach ($row + ['id' => $id, 'thread' => self::TOPIC, 'hold' => 0] as $name => $value) {
            $message->{$name} = $value;
        }

        return $message;
    }

    private function row(): array
    {
        $row = $this->fetchAll('SELECT posts, last_post_id, owner, favorite, subscribed, category_id FROM #__kunena_user_topics')[0] ?? [];

        return array_map(intval(...), array_values($row));
    }

    public function testTheFirstPostMakesTheOwnerAndAReplyCounts(): void
    {
        $mine = new KunenaTopicUser(self::TOPIC, self::USER);

        $this->assertFalse($mine->exists());
        $this->assertTrue($mine->update($this->message(5), 1));
        $this->assertTrue($mine->exists());
        $this->assertSame([1, 5, 1, 0, 0, 2], $this->row());

        $mine->update($this->message(9), 1);
        $this->assertSame([2, 9, 1, 0, 0, 2], $this->row());
        $mine->update($this->message(7), 1);
        $this->assertSame([3, 9, 1, 0, 0, 2], $this->row(), 'an older message which is approved now');
    }

    public function testAReplyDoesNotMakeAnOwner(): void
    {
        $mine = new KunenaTopicUser(self::TOPIC, self::USER);
        $mine->update($this->message(9), 1);

        $this->assertSame([1, 9, 0, 0, 0, 2], $this->row());
    }

    public function testADeletedLastPostGivesTheOneBeforeIt(): void
    {
        foreach ([[5, 0], [8, 0], [9, 2]] as [$id, $hold]) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => self::TOPIC, 'catid' => 2, 'userid' => self::USER, 'hold' => $hold]);
        }

        $this->insertRow('#__kunena_user_topics', ['user_id' => self::USER, 'topic_id' => self::TOPIC, 'category_id' => 2, 'posts' => 3, 'last_post_id' => 9, 'owner' => 1, 'subscribed' => 1, 'params' => '']);

        $mine = new KunenaTopicUser(self::TOPIC, self::USER);
        $this->assertTrue($mine->load());
        $mine->update($this->message(9, ['hold' => 2]), -1);

        $this->assertSame([2, 8, 1, 0, 1, 2], $this->row());
    }

    public function testWithoutAMessageLeftTheSubscriptionStays(): void
    {
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::USER, 'topic_id' => self::TOPIC, 'category_id' => 2, 'posts' => 1, 'last_post_id' => 9, 'owner' => 1, 'subscribed' => 1, 'params' => '']);

        $mine = new KunenaTopicUser(self::TOPIC, self::USER);
        $mine->load();
        $mine->update(null, -1);

        $this->assertSame([0, 0, 0, 0, 1, 2], $this->row());
    }

    public function testAnUpdateAloneMakesNoRow(): void
    {
        $mine = new KunenaTopicUser(self::TOPIC, self::USER);

        $this->assertTrue($mine->save(true));
        $this->assertSame(0, $this->countRows('#__kunena_user_topics'));
        $this->assertTrue($mine->delete(), 'nothing to delete');
    }

    public function testADeleteTakesOnlyItsOwnRow(): void
    {
        $this->user(21);

        foreach ([self::USER, 21] as $user) {
            $this->insertRow('#__kunena_user_topics', ['user_id' => $user, 'topic_id' => self::TOPIC, 'category_id' => 2, 'params' => '']);
        }

        $mine = new KunenaTopicUser(self::TOPIC, self::USER);
        $mine->load();

        $this->assertTrue($mine->delete());
        $this->assertFalse($mine->exists());
        $this->assertSame(['21'], array_map(strval(...), array_column($this->fetchAll('SELECT user_id FROM #__kunena_user_topics'), 'user_id')));
    }
}
