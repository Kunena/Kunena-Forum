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

namespace Kunena\Tests\Unit\Component\Site\Controller\Message\Listing;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The lists of the thank-yous (the posts which a member thanked, the posts he was thanked for) are refused when the thank-yous are
 * off: their buttons and the tab of the profile are hidden then, and the lists still opened by their address, also for the guests.
 * (The list needs a whole site: the code is read.)
 */
final class MessageListingThankyouOffTest extends UnitTestCase
{
    public function testTheListsOfTheThankYousFollowTheSetting(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controller/Message/Listing/Recent/MessageListingRecentDisplay.php'));

        $this->assertSame(1, preg_match("/case 'mythanks':\n\s*case 'thankyou':(.*?)break;/s", $source, $m));
        $this->assertStringContainsString('if (!$this->config->showThankYou) {', $m[1]);
        $this->assertLessThan(strpos($m[1], '$finder'), strpos($m[1], 'showThankYou'), 'It is refused before the list is read.');
    }

    /**
     * A guest has no thank-yous: the list without a user was one of all the posts of the forum.
     */
    public function testAGuestGetsNoListOfAllThePosts(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controller/Message/Listing/Recent/MessageListingRecentDisplay.php'));

        $this->assertSame(1, preg_match("/case 'mythanks':\n\s*case 'thankyou':(.*?)break;/s", $source, $m));
        $this->assertMatchesRegularExpression('/\$user \?\?= KunenaUserHelper::getMyself\(\);\s+if \(!\$user->exists\(\)\) \{\s+throw [^;]+401\);.*filterByUser\(\$user,/s', $m[1]);
    }
}
