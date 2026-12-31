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

namespace Kunena\Tests\Unit\Security;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The list of the topics of a user without a mode had also the ones which he follows or keeps as favorite, for everybody.
 */
class FollowedTopicsTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testAnotherUserGetsTheTopicsWithPostsOnly(): void
    {
        $before = self::method('site/src/Controller/Topic/Listing/User/TopicListingUserDisplay.php', 'before');

        $this->assertMatchesRegularExpression(
            '/default:.*?if \(\(int\) \$this->user->userid !== \(int\) \$this->me->userid\) \{\s+\$finder->filterByUser\(\$this->user, \'posted\'\);\s+break;.*?\'involved\'/s',
            $before
        );
    }

    /**
     * "=> 0" is no operator of the database.
     */
    public function testTheTopicsWithPostsAreFound(): void
    {
        $filter = self::method('libraries/kunena/src/Forum/Topic/KunenaTopicFinder.php', 'filterByUser');

        $this->assertStringNotContainsString("' => 0'", $filter);
        $this->assertMatchesRegularExpression("/case 'posted':\s+[^\n]+'ut.posts'\) \. ' > 0'/", $filter);
    }
}
