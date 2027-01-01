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

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\KunenaDiagnostics;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;

/**
 * Diagnostics, "poll topic mismatch": a poll which names another topic than the one which shows it. An old split gave the poll to
 * the new topic and left the poll naming the old one. The only action was the delete, which deleted the poll which the new topic
 * shows. The delete keeps such a poll and a fix gives it its topic; a poll which no topic shows is still deleted.
 */
final class KunenaDiagnosticsPollTopicTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private mixed $savedContainer = null;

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
        $this->savedContainer = Factory::$container;
        Factory::$container   = $container;

        // The poll 1 names the topic 10, which no longer has it; the topic 11 (split from it) shows it. The poll 2 names the topic
        // 12, which does not have it, and no topic shows it.
        $this->insertRows('#__kunena_topics', [
            ['id' => 10, 'category_id' => 2, 'subject' => 'Old', 'poll_id' => 0],
            ['id' => 11, 'category_id' => 2, 'subject' => 'Split', 'poll_id' => 1],
            ['id' => 12, 'category_id' => 2, 'subject' => 'Other', 'poll_id' => 0],
        ]);
        $this->insertRows('#__kunena_polls', [
            ['id' => 1, 'title' => 'Shown', 'threadid' => 10, 'polltimetolive' => '1000-01-01 00:00:00'],
            ['id' => 2, 'title' => 'Lost', 'threadid' => 12, 'polltimetolive' => '1000-01-01 00:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->savedContainer !== null) {
            Factory::$container = $this->savedContainer;
        }

        parent::tearDown();
    }

    private function polls(): array
    {
        return array_map(intval(...), array_column($this->fetchAll('SELECT id, threadid FROM #__kunena_polls ORDER BY id'), 'threadid', 'id'));
    }

    public function testTheDeleteKeepsAPollWhichATopicShows(): void
    {
        $this->assertSame(2, KunenaDiagnostics::count('pollTopicMismatch'));

        KunenaDiagnostics::delete('pollTopicMismatch');

        $this->assertSame([1 => 10], $this->polls());
    }

    public function testTheFixGivesThePollTheTopicWhichShowsIt(): void
    {
        $this->assertTrue(KunenaDiagnostics::canFix('pollTopicMismatch'));

        KunenaDiagnostics::fix('pollTopicMismatch');

        $this->assertSame([1 => 11, 2 => 12], $this->polls());
    }

    /**
     * The link which a move leaves behind keeps the number of the poll: it is not the topic of the poll.
     */
    public function testTheFixDoesNotGiveThePollToAMovedLink(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 5, 'category_id' => 3, 'subject' => 'Split', 'poll_id' => 1, 'moved_id' => 11]);

        KunenaDiagnostics::fix('pollTopicMismatch');

        $this->assertSame([1 => 11, 2 => 12], $this->polls());
    }

    /**
     * A poll which names the link of a moved topic goes to the topic, which keeps it; a poll which only a link still has is deleted.
     */
    public function testALinkIsNotTheTopicOfAPoll(): void
    {
        $this->insertRows('#__kunena_topics', [
            ['id' => 5, 'category_id' => 3, 'subject' => 'Split', 'poll_id' => 1, 'moved_id' => 11],
            ['id' => 6, 'category_id' => 3, 'subject' => 'Link', 'poll_id' => 2, 'moved_id' => 12],
        ]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_polls SET threadid = 5 WHERE id = 1')->execute();

        KunenaDiagnostics::fix('topicPollMismatch');
        $this->assertSame([1 => 11, 2 => 12], $this->polls());
        $this->assertSame([['poll_id' => 1]], array_map(static fn (array $row): array => ['poll_id' => (int) $row['poll_id']], $this->fetchAll('SELECT poll_id FROM #__kunena_topics WHERE id = 11')));

        KunenaDiagnostics::delete('pollTopicMismatch');
        $this->assertSame([1 => 11], $this->polls());
    }
}
