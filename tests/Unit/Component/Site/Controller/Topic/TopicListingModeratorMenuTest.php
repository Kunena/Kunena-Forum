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

namespace Kunena\Tests\Unit\Component\Site\Controller\Topic;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The list of the moderators (view=topics&layout=moderator) takes the categories of its menu item: it read the settings of the
 * component only, so the categories chosen in the menu item were never used. "Hide the categories" (2) hides them, as in the
 * other lists (TopicsModel): it showed them. (The list needs a whole site with a menu item: its code is read.)
 */
final class TopicListingModeratorMenuTest extends UnitTestCase
{
    public function testTheSettingsOfTheMenuItemAreRead(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controller/Topic/Listing/Moderator/TopicListingModeratorDisplay.php'));

        $this->assertStringContainsString("\$this->app->getParams('com_kunena')", $source);
        $this->assertStringContainsString("\$reverse     = \in_array((int) \$params->get('topics_catselection', 1), [0, 2], true);", $source);
    }
}
