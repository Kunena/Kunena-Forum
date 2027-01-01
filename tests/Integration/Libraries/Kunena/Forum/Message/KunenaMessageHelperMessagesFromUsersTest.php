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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Message;

use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The topics in which the staff answered (the list "Topics needing attention" leaves them out): only a published answer counts. A
 * topic whose answer of the staff was deleted, or still waits for its approval, was left out all the same: nobody saw the answer.
 */
final class KunenaMessageHelperMessagesFromUsersTest extends LibraryTestCase
{
    public function testOnlyThePublishedPostsOfTheUsersCount(): void
    {
        $this->insertRows('#__kunena_messages', [
            ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => 2, 'userid' => 5, 'subject' => 'Published', 'time' => 1000, 'hold' => KunenaForum::PUBLISHED],
            ['id' => 2, 'parent' => 0, 'thread' => 2, 'catid' => 2, 'userid' => 5, 'subject' => 'Deleted', 'time' => 1000, 'hold' => KunenaForum::DELETED],
            ['id' => 3, 'parent' => 0, 'thread' => 3, 'catid' => 2, 'userid' => 5, 'subject' => 'Unapproved', 'time' => 1000, 'hold' => KunenaForum::UNAPPROVED],
            ['id' => 4, 'parent' => 0, 'thread' => 4, 'catid' => 2, 'userid' => 6, 'subject' => 'Another user', 'time' => 1000, 'hold' => KunenaForum::PUBLISHED],
        ]);

        $threads = array_map(static fn ($row): int => (int) $row->thread, KunenaMessageHelper::getMessagesFromUsers([5]));

        $this->assertSame([1], $threads);
    }
}
