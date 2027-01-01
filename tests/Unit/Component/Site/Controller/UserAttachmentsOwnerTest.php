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
 * The page of the files of a member (view=user&layout=attachments) is for himself and the moderators, as the tab of his profile:
 * the tab was shown to them only, but the address of the page listed the files of any member (their names, sizes and messages)
 * to every visitor, the guests too. (The page needs a whole site: its code is read.)
 */
final class UserAttachmentsOwnerTest extends UnitTestCase
{
    public function testThePageHasTheRuleOfTheTab(): void
    {
        $page = Files::read('src/site/src/Controller/User/Attachments/UserAttachmentsDisplay.php');
        $tab  = Files::read('src/site/src/Layout/User/UserItem.php');

        $this->assertStringContainsString('$showAttachments    = $this->config->showImgFilesManageProfile && ($moderator || $myProfile);', $tab);
        // Without a user it is the own page, not the files of the guests (user 0), and a guest has none.
        $this->assertLessThan(strpos($page, "where('userid', '=', \$userid)"), (int) strpos($page, '$userid = $userid ?: (int) $this->profile->userid;'));
        $this->assertStringContainsString('if ($userid < 1) {', $page);
        $this->assertStringContainsString('if (!$this->config->showImgFilesManageProfile || (!$this->profile->isMyself() && !$this->me->isModerator())) {', $page);
    }
}
