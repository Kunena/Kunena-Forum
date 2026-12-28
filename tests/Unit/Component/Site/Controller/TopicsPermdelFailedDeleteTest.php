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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * "Delete for good" on the selected topics: a delete which fails (it returns false, as on a database error) keeps the topic, and
 * the topic keeps the files of its posts. The topic was counted as deleted (the message, the log, the activity integration), and the
 * files of its posts were deleted with those of the others. (The task needs a whole site: its code is read.)
 */
class TopicsPermdelFailedDeleteTest extends UnitTestCase
{
    public function testAFailedDeleteIsNotDone(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicsController.php'));

        $this->assertSame(1, preg_match('/public function permdel\(\).*?\n    \}\n/s', $source, $method));
        $this->assertMatchesRegularExpression("/if \\(!\\\$topic->delete\\(false\\)\\) \\{\n.*?\n\n\s*continue;\n\s*\\}\n\n\s*\\\$done\\[\\] = \\\$topic;/s", $method[0]);

        $filter = strpos($method[0], "\\in_array((int) \$message['thread'], \$deleted, true)");
        $files  = strpos($method[0], '$finder = new KunenaAttachmentFinder();');

        $this->assertNotFalse($filter);
        $this->assertLessThan($files, $filter);
    }
}
