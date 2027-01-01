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

namespace Kunena\Tests\Unit\Component\Site\Controller\Message;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The list of the posts which got a thank you (the tab of the profile) counts its posts as posts: the total of the list is a number
 * of posts (a post with five thank yous is one), which the header gave as "3 times" for five thank yous. (The list needs a whole
 * site: its code is read.)
 */
final class MessageListingThankyouCountTest extends UnitTestCase
{
    public function testTheTotalOfTheThankYouListIsANumberOfPosts(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controller/Message/Listing/Recent/MessageListingRecentDisplay.php'));

        // The case of the headers (the first switch of the class sets the mode of the list).
        $this->assertSame(1, preg_match('/case \'thankyou\':\s*\$this->headerText(.*?)break;/s', $source, $m));
        $this->assertStringContainsString("\$this->messagemore = 'COM_KUNENA_X_MESSAGES_MORE';", $m[1]);
    }
}
