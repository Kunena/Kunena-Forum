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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Tools\KunenaCategoryMerge;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The tool "Merge categories" merges a category into another one which is no section and not below it.
 */
final class KunenaCategoryMergeTest extends UnitTestCase
{
    /**
     * @return  array<int, array<string, int>>
     */
    private static function tree(): array
    {
        return [
            ['id' => 1, 'parentid' => 0],
            ['id' => 2, 'parentid' => 1],
            ['id' => 3, 'parentid' => 2],
            ['id' => 4, 'parentid' => 1],
            ['id' => 5, 'parentid' => 0],
        ];
    }

    public function testACategoryMergesIntoAnotherOneWhichIsNoSectionAndNotBelowIt(): void
    {
        $this->assertNull(KunenaCategoryMerge::check(self::tree(), 2, 4));
        $this->assertNull(KunenaCategoryMerge::check(self::tree(), 3, 4));
        $this->assertNull(KunenaCategoryMerge::check(self::tree(), 5, 4));
        $this->assertSame('COM_KUNENA_TOOLS_CATMERGE_ERROR_SAME', KunenaCategoryMerge::check(self::tree(), 2, 2));
        $this->assertSame('COM_KUNENA_TOOLS_CATMERGE_ERROR_SECTION', KunenaCategoryMerge::check(self::tree(), 2, 5));
        $this->assertSame('COM_KUNENA_TOOLS_CATMERGE_ERROR_BELOW', KunenaCategoryMerge::check(self::tree(), 2, 3));
        $this->assertSame('COM_KUNENA_TOOLS_CATMERGE_ERROR_CHOOSE', KunenaCategoryMerge::check(self::tree(), 2, 99));
        $this->assertSame('COM_KUNENA_TOOLS_CATMERGE_ERROR_CHOOSE', KunenaCategoryMerge::check(self::tree(), 0, 4));
    }

    /**
     * The empty category which is deleted or unpublished at the end: a delete or a save which fails (false or an exception) is
     * told. The page said "the empty category is deleted" while it was still there. (The merge needs a whole site: its code is read.)
     */
    public function testACategoryWhichStaysIsTold(): void
    {
        $tool       = Files::read('src/libraries/kunena/src/Tools/KunenaCategoryMerge.php');
        $controller = Files::read('src/admin/src/Controller/ToolsController.php');

        $this->assertStringContainsString("\$result['closed'] = \$category->delete();", $tool);
        $this->assertStringContainsString("\$result['closed']    = \$category->save();", $tool);
        $this->assertStringContainsString("if (\$result['done'] && !\$result['closed']) {", $controller);
        $this->assertStringContainsString('COM_KUNENA_TOOLS_CATMERGE_DONE_NOT_CLOSED = ', Files::read('src/admin/language/en-GB/com_kunena.views.ini'));
    }
}
