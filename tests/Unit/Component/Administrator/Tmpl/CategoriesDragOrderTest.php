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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The drag and drop of the backend list of categories sends the orderings of the categories, as the lists of Joomla do (the script
 * moves the values which it finds): the list gave the place of the category on the page (from 0), which was stored as its
 * ordering, so a drag on the second page or with a search put the categories of that page before the others of their parent.
 */
final class CategoriesDragOrderTest extends UnitTestCase
{
    public function testTheOrderOfTheRowIsTheOrderingOfTheCategory(): void
    {
        $source = Files::read('src/admin/tmpl/categories/default.php');

        $this->assertStringContainsString('name="order[]" size="5" value="<?php echo (int) $item->ordering; ?>"', $source);
        $this->assertStringNotContainsString('$orderkey', $source);
    }

    /**
     * The ids (the checkboxes) and the orderings are put together by their place: every row has both, also a category which the
     * administrator of some categories may not change. Without it the orderings went to the wrong categories.
     */
    public function testEveryRowHasItsOrdering(): void
    {
        $source = Files::read('src/admin/tmpl/categories/default.php');
        $before = substr($source, 0, (int) strpos($source, 'name="order[]"'));

        $this->assertSame(1, preg_match_all('/<\?php if \((.*)\) : \?>/', substr($before, (int) strrpos($before, 'sortable-handler')), $m));
        $this->assertSame(['$saveOrder'], $m[1]);
    }

    /**
     * A category is dropped only before one of the same parent, as in the menu items of Joomla. A section which was dropped between its own
     * categories did not move, but the script gave it the ordering of the next section, and the two changed places on the next load.
     */
    public function testACategoryIsDroppedOnlyBetweenThoseOfItsParent(): void
    {
        $this->assertStringContainsString('data-nested="true"', Files::read('src/admin/tmpl/categories/default.php'));
    }
}
