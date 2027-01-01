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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The badges of a member are with his posts in every place of the profile: next to, above and below the message, and in the layout Chat.
 */
final class PostBadgesTest extends UnitTestCase
{
    public function testEveryProfileOfAPostHasTheBadges(): void
    {
        foreach (['aurelia/layouts/user/profile/default.php', 'aurelia/layouts/user/profile/horizontal.php', 'agora/layoutsets/chat/layouts/topic/item/message/default.php'] as $file) {
            $source = Files::read('src/site/template/' . $file);
            $this->assertStringContainsString('KunenaUserBadges::render($', $source, $file);
            $this->assertStringContainsString('use Kunena\Forum\Libraries\User\KunenaUserBadges;', $source, $file);
        }
    }

    /**
     * And the buttons of the karma: with the layout Chat nobody could give karma, as the page of the profile has only the number.
     */
    public function testEveryProfileOfAPostHasTheKarma(): void
    {
        foreach (['aurelia/layouts/user/profile/default.php', 'aurelia/layouts/user/profile/horizontal.php', 'agora/layoutsets/chat/layouts/topic/item/message/default.php'] as $file) {
            $source = Files::read('src/site/template/' . $file);
            $this->assertStringContainsString("\$this->subLayout('Widget/Karma')", $source, $file);
            $this->assertStringContainsString('canSeeKarma()', $source, $file);
            $this->assertStringContainsString("'karmadown'", $source, $file);
            $this->assertStringContainsString("'karmaup'", $source, $file);
        }
    }

    /**
     * The card of a post in the lists of the layout Profile names who wrote it: a moderator ticks the posts which wait for approval there.
     */
    public function testTheCardOfAPostNamesItsAuthor(): void
    {
        foreach (['agora/layoutsets/profile/layouts', 'aurelia/layouts'] as $layouts) {
            $this->assertStringContainsString('$message->getAuthor()->getLink(', Files::read("src/site/template/$layouts/message/row/default.php"), $layouts);
        }
    }
}
