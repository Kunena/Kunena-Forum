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

namespace Kunena\Tests\Integration\Plugin\Kunena\Inbox;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxHelper;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The notifications which the inbox keeps of a post: one for a user and an author, whatever the reasons, until something new happens.
 */
class InboxNotifyTest extends LibraryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $plugin = \dirname(__DIR__, 5) . '/src/plugins/plg_kunena_inbox';
        require_once $plugin . '/src/Helper/InboxHelper.php';

        foreach (array_filter(array_map('trim', explode(';', (string) file_get_contents($plugin . '/sql/install.mysql.utf8.sql')))) as $sql) {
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
}
