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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tree;

use Kunena\Forum\Libraries\Tree\KunenaTree;
use Kunena\Tests\Unit\UnitTestCase;
use stdClass;

/**
 * The tree of the categories: the order, the levels and the lines in front of the names (the list of the categories of the backend, the
 * select lists of the forum).
 */
final class KunenaTreeTest extends UnitTestCase
{
    /**
     * @param   int[]  $parents  id => id of the parent.
     */
    private function tree(array $parents): KunenaTree
    {
        return new KunenaTree(array_map(static fn (int $id, int $parent): stdClass => (object) ['id' => $id, 'parentid' => $parent], array_keys($parents), $parents));
    }

    public function testTheChildrenComeRightAfterTheirParent(): void
    {
        // The children are listed before their parents, and between the sections.
        $tree = $this->tree([3 => 1, 1 => 0, 2 => 0, 4 => 2, 5 => 3, 6 => 1]);

        $this->assertSame([1, 3, 5, 6, 2, 4], array_keys(iterator_to_array($tree)));
        $this->assertSame([1, 3, 5, 6, 2, 4], array_keys(iterator_to_array($tree)), 'a second loop starts at the first again');
    }

    public function testTheLevelsAreFoundFromTheParents(): void
    {
        $tree = $this->tree([5 => 3, 3 => 1, 1 => 0, 2 => 0]);

        $this->assertSame([1 => 0, 2 => 0, 3 => 1, 5 => 2], [1 => $tree->getLevel(1), 2 => $tree->getLevel(2), 3 => $tree->getLevel(3), 5 => $tree->getLevel(5)]);
        $this->assertFalse($tree->getLevel(99));
        $this->assertSame(2, iterator_to_array($tree)[5]->level);
    }

    public function testACategoryWithoutItsParentIsStillInTheTree(): void
    {
        // The user may not see category 7, but its child 8.
        $tree = $this->tree([1 => 0, 8 => 7]);

        $this->assertSame([1, 8], array_keys(iterator_to_array($tree)));
        $this->assertSame([1, 8], array_keys($tree->getIndentation()));
    }

    public function testTheLinesInFrontOfTheNames(): void
    {
        $list = $this->tree([1 => 0, 2 => 1, 3 => 2, 4 => 1, 5 => 0])->getIndentation();

        $this->assertSame([
            1 => ['root'],
            2 => ['crossedge', 'node'],
            3 => ['edge', 'lastedge', 'leaf'],
            4 => ['lastedge', 'leaf'],
            5 => ['single'],
        ], array_map(static fn (object $item) => $item->indent, $list));
    }

    public function testThePartsOfTheTree(): void
    {
        $tree = $this->tree([1 => 0, 2 => 1]);

        $this->assertSame([1], array_keys($tree->getTree()));
        $this->assertSame([2], array_keys($tree->getTree(1)));
        $this->assertSame([], $tree->getTree(99));
        $this->assertSame([], $this->tree([])->getIndentation());
        $this->assertSame([], iterator_to_array($this->tree([])));
    }
}
