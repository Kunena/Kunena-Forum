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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Topic;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The number of the new messages of a topic and the link to its first unread one count the messages after the time the user
 * marked the category read ("Mark Topics Read"). That time only decided whether the topic was looked at: a reply of five days
 * ago which he never opened stayed in the count ("2 new" for 1) and the link went to it. (The function needs the session of a
 * site: its query is read.)
 */
final class KunenaTopicHelperNewStatusTest extends UnitTestCase
{
    public function testTheMessagesBeforeTheCategoryWasMarkedReadAreNotNew(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Forum/Topic/KunenaTopicHelper.php'));

        $this->assertSame(1, preg_match('/public static function fetchNewStatus\(.*?\n    \}\n/s', $source, $m));

        $this->assertStringContainsString("\$db->quoteName('#__kunena_user_categories', 'uc')", $m[0]);
        // The messages after the latest of the times of the session, of the topic and of the category (none: 0).
        $this->assertStringContainsString("'GREATEST(' . (int) \$session->getAllReadTime()", $m[0]);
        $this->assertStringContainsString("\$db->quoteName('m.time') . ' > ' . (int) \$read->readtime", $m[0]);
        $this->assertStringContainsString("\$db->quoteName('uc.allreadtime') . ', 0)) AS '", $m[0]);
        // The read rows of the user, named with their table now that two tables have a user.
        $this->assertStringContainsString("\$db->quoteName('ur.user_id') . ' = '", $m[0]);
    }
}
