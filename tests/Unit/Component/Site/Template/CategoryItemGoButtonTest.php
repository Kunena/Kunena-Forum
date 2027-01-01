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
 * The page of a category has the button "Go" of its actions on the selected topics whenever it has the actions, as the lists of
 * topics: the button was in the part of the move, so a moderator who could move none of its topics (a category whose channels are
 * not itself) had the list of the actions (delete, approve, restore) and no button to send them. Agora uses this layout.
 */
final class CategoryItemGoButtonTest extends UnitTestCase
{
    public function testTheButtonIsNotInThePartOfTheMove(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/template/aurelia/layouts/category/item/default.php'));

        $move    = strpos($source, '<?php if ($this->actionMove) : ?>');
        $button  = strpos($source, 'name="kcheckgo"');
        $between = substr($source, (int) $move, (int) $button - (int) $move);

        $this->assertNotFalse($move);
        $this->assertNotFalse($button);
        // The part of the move is closed before the button.
        $this->assertSame(substr_count($between, '<?php if ('), substr_count($between, '<?php endif; ?>'));
        $this->assertFileDoesNotExist(Files::path('src/site/template/agora/layouts/category/item/default.php'));
    }
}
