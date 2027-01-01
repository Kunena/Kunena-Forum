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

use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPollHelper;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The votes of a user who is deleted are taken off, and the recount gives each topic its poll again.
 */
final class KunenaPollHelperTest extends LibraryTestCase
{
    public function testTheVotesOfAUserAreTakenOff(): void
    {
        $this->insertRows('#__kunena_polls_options', [
            ['id' => 1, 'pollid' => 1, 'text' => 'A', 'votes' => 2],
            ['id' => 2, 'pollid' => 1, 'text' => 'B', 'votes' => 1],
            ['id' => 3, 'pollid' => 2, 'text' => 'A', 'votes' => 0],
        ]);
        $this->insertRows('#__kunena_polls_users', [
            ['pollid' => 1, 'userid' => 20, 'votes' => 1, 'lastvote' => 1, 'lasttime' => '2026-01-01 00:00:00'],
            ['pollid' => 1, 'userid' => 21, 'votes' => 1, 'lastvote' => 2, 'lasttime' => '2026-01-01 00:00:00'],
            ['pollid' => 2, 'userid' => 20, 'votes' => 1, 'lastvote' => 3, 'lasttime' => '2026-01-01 00:00:00'],
        ]);

        KunenaPollHelper::takeOffVotesOf(20);

        $this->assertSame([1, 1, 0], array_map(intval(...), array_column($this->fetchAll('SELECT votes FROM #__kunena_polls_options ORDER BY id'), 'votes')));
    }

    public function testTheRecountGivesTheTopicItsPoll(): void
    {
        DBTestHelper::markDirty('#__kunena_topics');

        $this->insertRows('#__kunena_topics', [['id' => 1, 'category_id' => 2, 'subject' => 'A', 'poll_id' => 0], ['id' => 2, 'category_id' => 2, 'subject' => 'B', 'poll_id' => 0], ['id' => 3, 'category_id' => 2, 'subject' => 'C', 'poll_id' => 9]]);
        // Two left-over polls of the topic 3, which has its poll: it could get one of them.
        $this->insertRows('#__kunena_polls', array_map(static fn (int $id): array => ['id' => $id, 'title' => 'Poll', 'threadid' => 3, 'polltimetolive' => '1000-01-01 00:00:00'], [5, 9, 11]));
        $this->insertRow('#__kunena_polls', ['id' => 7, 'title' => 'Poll', 'threadid' => 2, 'polltimetolive' => '1000-01-01 00:00:00']);

        KunenaPollHelper::recount();

        $this->assertSame([0, 7, 9], array_map(intval(...), array_column($this->fetchAll('SELECT poll_id FROM #__kunena_topics ORDER BY id'), 'poll_id')));
    }
}
