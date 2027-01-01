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

namespace Kunena\Tests\Unit\Component\Site\Controller\Topic\Listing;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * An address of the unread topics without a menu item goes to the menu item of the unread topics. It went to the one of the moderators when
 * that is chosen in the configuration, which a member may not see. (The page needs a whole site: its code is read.)
 */
final class TopicListingUnreadMenuItemTest extends UnitTestCase
{
    public function testTheMenuItemOfTheModeratorsIsForTheirListOnly(): void
    {
        $this->assertStringNotContainsString('config->moderatorsId', Files::read('src/site/src/Controller/Topic/Listing/Unread/TopicListingUnreadDisplay.php'));
        $this->assertStringContainsString('config->moderatorsId', Files::read('src/site/src/Controller/Topic/Listing/Moderator/TopicListingModeratorDisplay.php'));
    }
}
