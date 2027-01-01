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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * "Restore" on the selected topics of a list restores the deleted ones only: a topic which waited for its approval was published
 * by it, without the approval (no mails to the subscribers, no entry "approved" in the log). The restore of the selected posts
 * left those already. (The task needs a whole site: its code is read.)
 */
final class TopicsRestoreOnlyDeletedTest extends UnitTestCase
{
    public function testATopicWhichIsNotDeletedIsLeft(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicsController.php'));

        $this->assertSame(1, preg_match('/public function restore\(\).*?\n    \}\n/s', $source, $method));

        $check   = strpos($method[0], "if ((int) \$topic->hold < KunenaForum::DELETED) {\n                    continue;\n                }");
        $publish = strpos($method[0], '$topic->publish(KunenaForum::PUBLISHED)');

        $this->assertNotFalse($check);
        $this->assertLessThan($publish, $check);
    }
}
