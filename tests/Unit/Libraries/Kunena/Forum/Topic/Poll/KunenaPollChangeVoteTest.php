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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Topic\Poll;

use Joomla\Database\Sqlite\SqliteDriver;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPoll;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * A changed vote moves one vote. The row of the voter was never changed, so each change took a vote from the first option again: with
 * a few clicks a member decided the numbers of the poll.
 */
class KunenaPollChangeVoteTest extends UnitTestCase
{
    private SqliteDriver $db;

    private KunenaUser $user;

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!SqliteDriver::isSupported()) {
            $this->markTestSkipped('The extensions pdo_sqlite and sqlite3 are required.');
        }

        require_once Files::path('tests/Unit/User/fixtures/myself_stub.php');

        $this->db   = new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'jos_']);
        $this->user = self::bare(KunenaUser::class, ['userid' => 42, '_exists' => true, '_time' => new KunenaDate('2026-12-31 12:00:00')]);

        foreach (
            [
                'CREATE TABLE #__kunena_polls_users (pollid int, userid int, votes int, lasttime text, lastvote int, UNIQUE (pollid, userid))',
                'CREATE TABLE #__kunena_polls_options (id int, votes int)',
                'INSERT INTO #__kunena_polls_options VALUES (1, 5), (2, 5), (3, 5)',
            ] as $sql
        ) {
            $this->db->setQuery($sql)->execute();
        }

        KunenaUserHelper::$myself = $this->user;
    }

    /**
     * One request: a new object, as the page makes it.
     */
    private function vote(int $option): void
    {
        $options = [];

        foreach ([1, 2, 3] as $id) {
            $options[$id] = (object) ['id' => $id, 'votes' => 5];
        }

        $poll  = self::bare(KunenaPoll::class, ['id' => 7, '_exists' => true, '_db' => $this->db, 'options' => $options]);
        $topic = $this->createStub(KunenaTopic::class);
        $topic->method('isAuthorised')->willReturn(true);

        $poll->saveVote($option, $topic, true, $this->user);
    }

    private function votes(): array
    {
        return array_map('intval', $this->db->setQuery('SELECT votes FROM #__kunena_polls_options ORDER BY id')->loadColumn());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testEachChangeMovesTheOneVote(): void
    {
        $this->vote(1);
        $this->assertSame([6, 5, 5], $this->votes());

        $this->vote(2);
        $this->assertSame([5, 6, 5], $this->votes());

        $this->vote(3);
        $this->assertSame([5, 5, 6], $this->votes());

        $this->vote(3);
        $this->assertSame([5, 5, 6], $this->votes());

        $rows = $this->db->setQuery('SELECT votes, lastvote FROM #__kunena_polls_users')->loadRowList();
        $this->assertEquals([[1, 3]], $rows);
    }
}
