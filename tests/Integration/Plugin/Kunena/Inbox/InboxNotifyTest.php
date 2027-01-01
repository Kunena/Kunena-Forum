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

namespace Kunena\Tests\Integration\Plugin\Kunena\Inbox;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\KunenaPrivateInbox;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The notifications which the inbox keeps of a post: one for a user and an author, whatever the reasons, until something new happens.
 */
final class InboxNotifyTest extends LibraryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $plugin = \dirname(__DIR__, 5) . '/src/plugins/plg_kunena_inbox';
        require_once $plugin . '/src/Helper/InboxHelper.php';
        require_once $plugin . '/src/Helper/KunenaPrivateInbox.php';

        foreach (array_filter(array_map(trim(...), explode(';', (string) file_get_contents($plugin . '/sql/install.mysql.utf8.sql')))) as $sql) {
            $this->getDBDriver()->setQuery($sql)->execute();
        }
    }

    protected function tearDown(): void
    {
        foreach (['#__kunena_inbox', '#__kunena_inbox_attachments', '#__kunena_inbox_blocks'] as $table) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS ' . $table)->execute();
        }

        parent::tearDown();
    }

    /**
     * The message 5 of the user 11.
     */
    private function message(int $hold): KunenaMessage
    {
        $topic          = $this->createStub(KunenaTopic::class);
        $topic->subject = 'Topic';
        $message        = $this->createStub(KunenaMessage::class);
        $message->method('getTopic')->willReturn($topic);
        [$message->id, $message->thread, $message->userid, $message->hold] = [5, 3, 11, $hold];

        return $message;
    }

    private function notify(string $type, int $hold, int $sender = 0): void
    {
        InboxHelper::addNotification($this->message($hold), $type, [10], new Registry(), $sender);
    }

    private function types(): array
    {
        return array_column($this->fetchAll('SELECT type FROM #__kunena_inbox ORDER BY id'), 'type');
    }

    private function read(): void
    {
        $this->getDBDriver()->setQuery('UPDATE #__kunena_inbox SET read_time = 1700000000')->execute();
    }

    public function testAPostWhichWaitsAgainIsANewEntry(): void
    {
        $this->notify('moderation', 1);
        $this->notify('moderation', 1);
        $this->assertSame(['moderation'], $this->types());

        // Read and approved: the approval itself is nothing new for him.
        $this->read();
        $this->notify('moderation', 0);
        $this->notify('subscription', 0);
        $this->assertSame(['moderation'], $this->types());

        // The author edits it, and it waits again.
        $this->notify('moderation', 1);
        $this->assertSame(['moderation', 'moderation'], $this->types());
    }

    public function testASecondReportIsANewEntryOnceTheFirstWasRead(): void
    {
        $this->notify('report', 0, 12);
        $this->notify('report', 0, 12);
        $this->assertSame(['report'], $this->types());

        $this->read();
        $this->notify('report', 0, 12);
        $this->assertSame(['report', 'report'], $this->types());
    }

    /**
     * The inbox for private messages only: a user who blocked another one still got the e-mails of his mentions.
     */
    public function testABlockCountsWithoutTheNotificationsOfTheInbox(): void
    {
        $this->user(10);
        $this->user(11);
        $this->user(12);
        $this->replace(KunenaAccess::class, 'instance', $this->createStub(KunenaAccess::class));
        $this->getDBDriver()->setQuery('INSERT INTO #__kunena_inbox_blocks (user_id, blocked_id) VALUES (10, 11)')->execute();

        $inbox = new KunenaPrivateInbox(new Registry(['notifications' => 0, 'emailDefault' => 0]));

        $this->assertSame([10], $inbox->notify($this->message(0), 'mention', [10, 12]));
        $this->assertSame([true, false], [$inbox->isBlocked(10, 11), $inbox->isBlocked(12, 11)]);
        $this->assertSame([], $inbox->notify($this->message(0), 'report', [10, 12]));
        $this->assertSame([], $this->types());
    }
    /**
     * The author adds "@you, can you help?" to a reply whose notice was read. A second edit does not tell the mention again.
     */
    public function testAMentionAddedAfterTheNoticeOfThePostWasReadIsANewEntry(): void
    {
        $this->notify('subscription', 0);
        $this->notify('mention', 0);
        $this->assertSame(['subscription'], $this->types(), 'Not read yet: one entry.');

        $this->read();
        $this->notify('mention', 0);
        $this->assertSame(['subscription', 'mention'], $this->types());

        $this->read();
        $this->notify('mention', 0);
        $this->assertSame(['subscription', 'mention'], $this->types());
    }
}
