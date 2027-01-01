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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic\Poll;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPoll;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The votes of an option which the edit of a poll removes (a note: "Votes in #__kunena_polls_users will be off"): a user whose only
 * vote it was had voted for nothing which is counted and could not vote again.
 */
final class KunenaPollRemovedOptionTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int POLL = 4;

    private const int REMOVED = 11;

    private const int KEPT = 12;

    protected function setUp(): void
    {
        parent::setUp();

        $this->insertRows('#__kunena_polls_users', [
            // His only vote was for the removed option.
            ['pollid' => self::POLL, 'userid' => 101, 'votes' => 1, 'lastvote' => self::REMOVED, 'lasttime' => '2026-01-01 00:00:00'],
            // Two votes, the last one for the removed option.
            ['pollid' => self::POLL, 'userid' => 102, 'votes' => 2, 'lastvote' => self::REMOVED, 'lasttime' => '2026-01-01 00:00:00'],
            // A vote for the kept option, and a vote of another poll for an option of the same id.
            ['pollid' => self::POLL, 'userid' => 103, 'votes' => 1, 'lastvote' => self::KEPT, 'lasttime' => '2026-01-01 00:00:00'],
            ['pollid' => 5, 'userid' => 101, 'votes' => 1, 'lastvote' => self::REMOVED, 'lasttime' => '2026-01-01 00:00:00'],
        ]);
    }

    public function testTheVotesOfARemovedOptionGo(): void
    {
        $poll = (new ReflectionClass(KunenaPoll::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaPoll::class, '_db'))->setValue($poll, $this->getDBDriver());
        $poll->id = self::POLL;

        (new ReflectionMethod(KunenaPoll::class, 'dropVotesOf'))->invoke($poll, self::REMOVED);

        $this->assertSame(
            [[4, 102, 1, 0], [4, 103, 1, self::KEPT], [5, 101, 1, self::REMOVED]],
            array_map(
                static fn ($row): array => array_map(intval(...), array_values($row)),
                $this->fetchAll('SELECT pollid, userid, votes, lastvote FROM #__kunena_polls_users ORDER BY pollid, userid'),
            ),
        );
    }

    /**
     * The options are compared as texts: "1.0" and "1" are the same number for PHP, and the change was not saved.
     */
    public function testAChangeOfANumberIsSaved(): void
    {
        $driver               = $this->getDBDriver();
        $container            = new Container();
        $saved                = Factory::$container;
        $application          = Factory::$application;
        Factory::$container   = $container;
        Factory::$application = $this->createStub(CMSApplicationInterface::class);
        Factory::$application->method('getDispatcher')->willReturn(new Dispatcher());
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        try {
            $this->insertRow('#__kunena_polls', ['id' => self::POLL, 'title' => 'Poll', 'threadid' => 1]);
            $this->insertRow('#__kunena_polls_options', ['id' => self::KEPT, 'pollid' => self::POLL, 'text' => '1.0', 'votes' => 1]);

            $poll = (new ReflectionClass(KunenaPoll::class))->newInstanceWithoutConstructor();
            (new ReflectionProperty(KunenaPoll::class, '_db'))->setValue($poll, $driver);
            (new ReflectionProperty(KunenaPoll::class, '_exists'))->setValue($poll, true);
            (new ReflectionProperty(KunenaPoll::class, 'newOptions'))->setValue($poll, [self::KEPT => '1']);
            $poll->id       = self::POLL;
            $poll->title    = 'Poll';
            $poll->threadid = 1;
            $poll->save();

            $this->assertSame([['text' => '1']], $this->fetchAll('SELECT text FROM #__kunena_polls_options'));
        } finally {
            Factory::$container   = $saved;
            Factory::$application = $application;
        }
    }

    /**
     * A poll left over from an old split names a topic which shows another poll: deleting the old one (Polls overview) took the poll of that topic.
     */
    public function testAnotherPollOfTheTopicStays(): void
    {
        $driver               = $this->getDBDriver();
        $container            = new Container();
        $saved                = Factory::$container;
        $application          = Factory::$application;
        $topics               = new ReflectionProperty(KunenaTopicHelper::class, '_instances');
        $instances            = $topics->getValue();
        Factory::$container   = $container;
        Factory::$application = $this->createStub(CMSApplicationInterface::class);
        Factory::$application->method('getDispatcher')->willReturn(new Dispatcher());
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        try {
            $this->insertRow('#__kunena_topics', ['id' => 77, 'category_id' => 2, 'subject' => 'Two polls', 'poll_id' => 8]);
            $this->insertRows('#__kunena_polls', [['id' => 7, 'title' => 'Old', 'threadid' => 77], ['id' => 8, 'title' => 'Shown', 'threadid' => 77]]);

            $poll = (new ReflectionClass(KunenaPoll::class))->newInstanceWithoutConstructor();
            (new ReflectionProperty(KunenaPoll::class, '_db'))->setValue($poll, $driver);
            (new ReflectionProperty(KunenaPoll::class, '_exists'))->setValue($poll, true);
            $poll->id       = 7;
            $poll->threadid = 77;

            $this->assertTrue($poll->delete());
            $this->assertSame([['id' => 8]], $this->fetchAll('SELECT id FROM #__kunena_polls ORDER BY id'));
            $this->assertSame([['poll_id' => 8]], $this->fetchAll('SELECT poll_id FROM #__kunena_topics WHERE id = 77'));
        } finally {
            $topics->setValue(null, $instances);
            Factory::$container   = $saved;
            Factory::$application = $application;
        }
    }
    /**
     * A member who changed his vote to the removed option has a row without a vote: the poll of no votes still named him as its voter.
     */
    public function testAMemberWithoutAVoteIsNoVoter(): void
    {
        $poll = (new ReflectionClass(KunenaPoll::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaPoll::class, '_db'))->setValue($poll, $this->getDBDriver());
        $poll->id = self::POLL;

        (new ReflectionMethod(KunenaPoll::class, 'dropVotesOf'))->invoke($poll, self::REMOVED);

        $this->assertSame(1, $poll->getUserCount());
        $this->assertSame([103], array_keys($poll->getUsers()));
    }
    /**
     * The number of votes of an imported option can be empty: the vote was stored, and not counted.
     */
    public function testAVoteForAnOptionWithoutANumberCounts(): void
    {
        $this->insertRow('#__kunena_polls_options', ['id' => self::KEPT, 'pollid' => self::POLL, 'text' => 'Red', 'votes' => null]);
        $poll = (new ReflectionClass(KunenaPoll::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaPoll::class, '_db'))->setValue($poll, $this->getDBDriver());
        (new ReflectionProperty(KunenaPoll::class, 'options'))->setValue($poll, [self::KEPT => (object) ['id' => self::KEPT, 'votes' => null]]);
        $poll->id = self::POLL;

        (new ReflectionMethod(KunenaPoll::class, 'changeOptionVotes'))->invoke($poll, self::KEPT, 1);

        $this->assertSame([self::KEPT => 1], array_map(intval(...), array_column($this->fetchAll('SELECT id, votes FROM #__kunena_polls_options'), 'votes', 'id')));
    }
    /**
     * The vote of before was not counted: its change took one from nothing.
     */
    public function testTheChangeOfAVoteWhichWasNotCountedIsNotNegative(): void
    {
        $this->insertRow('#__kunena_polls_options', ['id' => self::KEPT, 'pollid' => self::POLL, 'text' => 'Red', 'votes' => null]);
        $option = (object) ['id' => self::KEPT, 'votes' => null];
        $poll   = (new ReflectionClass(KunenaPoll::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaPoll::class, '_db'))->setValue($poll, $this->getDBDriver());
        (new ReflectionProperty(KunenaPoll::class, 'options'))->setValue($poll, [self::KEPT => $option]);
        $poll->id = self::POLL;

        (new ReflectionMethod(KunenaPoll::class, 'changeOptionVotes'))->invoke($poll, self::KEPT, -1);

        $this->assertSame([0, 0], [$option->votes, (int) $this->fetchAll('SELECT votes FROM #__kunena_polls_options')[0]['votes']]);
    }
}
