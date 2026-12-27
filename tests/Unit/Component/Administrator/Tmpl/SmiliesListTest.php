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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The list of the emoticons: the box of each row has its own id and tells which emoticon it selects. The counter of the rows was never
 * raised, so all boxes were "cb0" and the label of each row named the box of the first one. The set of tabs is closed, and opens the tab
 * which exists.
 */
class SmiliesListTest extends UnitTestCase
{
    public function testEachRowHasItsOwnBox(): void
    {
        $source = Files::read('src/admin/tmpl/smilies/default.php');

        $this->assertStringContainsString('grid.id\', $i++, intval($row->id), false, \'cid\', \'cb\', $row->code)', $source);
    }

    public function testTheTabsAreClosedAndTheActiveOneExists(): void
    {
        $source = Files::read('src/admin/tmpl/smilies/default.php');

        $this->assertSame(substr_count($source, "'uitab.startTabSet'"), substr_count($source, "'uitab.endTabSet'"));
        $this->assertSame(1, preg_match("/\['active' => '(\w+)'\]/", $source, $active));
        $this->assertStringContainsString("'uitab.addTab', 'myTab', '" . $active[1] . "'", $source);
    }
}
