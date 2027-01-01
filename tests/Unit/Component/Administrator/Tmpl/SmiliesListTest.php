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
 * The list of the emoticons: the box of each row has its own id and tells which emoticon it selects. The counter of the rows was never
 * raised, so all boxes were "cb0" and the label of each row named the box of the first one. The set of tabs is closed, and opens the tab
 * which exists.
 */
final class SmiliesListTest extends UnitTestCase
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
    /**
     * The cells are hidden on small screens as their headers are: on a phone the emoticon and its link were hidden, and the code stood under
     * "Emoticon", the file under "Code" and the id under "URL".
     */
    public function testTheCellsAreHiddenWithTheirHeaders(): void
    {
        [$head, $body] = explode('</thead>', Files::read('src/admin/tmpl/smilies/default.php'), 2);
        $body          = substr($body, 0, (int) strpos($body, '</tbody>'));
        $hidden        = static function (string $html): array {
            preg_match_all('/<t[dh](?:\s[^>]*)?>/', $html, $cells);

            return array_map(static fn (string $cell): string => preg_match('/d-none d-\w+-table-cell/', $cell, $class) ? $class[0] : '', $cells[0]);
        };

        $this->assertSame($hidden(substr($head, (int) strrpos($head, '<thead>'))), $hidden($body));
    }
}
