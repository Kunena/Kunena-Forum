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

namespace Kunena\Tests\Unit\Component\Site\Template\Agora;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The menu of the lists of the Dense layout of Agora offers "Unapproved" and "Deleted" to the moderators of some categories too, as
 * the search does (the lists check each category): isModerator() without a category is a global moderator, so a moderator of a
 * category had no link to the lists which he may use.
 */
final class DenseModeratorModesTest extends UnitTestCase
{
    public function testTheModeratorOfACategoryHasTheModes(): void
    {
        $page = Files::read('src/site/template/agora/layoutsets/dense/pages/topics/default/default.php');

        $this->assertStringContainsString('if ($me->isAdmin() || KunenaAccess::getInstance()->getModeratorStatus()) {', $page);
        $this->assertStringNotContainsString('if ($me->isModerator()) {', $page);
    }
}
