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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The moderation log is for every moderator (the ones of one category see the actions in it), but the menu of the user had the link
 * for the global moderators only. (The layout needs a whole site: its code is read.)
 */
final class ModerationLogLinkTest extends UnitTestCase
{
    public function testTheModeratorsOfOneCategoryHaveTheLinkToo(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/widget/login/logout/default.php');

        $this->assertMatchesRegularExpression('/if \(\$this->me->isModeratorAnywhere\(\)\) : \?>\s*<div id="modlog">/', $source);
    }
}
