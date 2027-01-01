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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A category which the form of the category moves to another parent goes after the categories of its new parent, as a new one does
 * (the batch move is tested by categories-batch-move.cy.js): it kept its place among its old siblings, the same number as one of
 * its new siblings, and the order of the two was left to the database. (The save needs a whole backend: its code is read.)
 */
final class CategoryMovedOrderingTest extends UnitTestCase
{
    public function testAMovedCategoryGoesLast(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/CategoryController.php'));

        $this->assertMatchesRegularExpression(
            '/\$oldParent = \(int\) \$category->parentid;.*?\$category->bind\(\$post, \$ignore\);.*?if \(!\$category->exists\(\) \|\| \(int\) \$category->parentid !== \$oldParent\) \{\s*\$category->ordering = 99999;/s',
            $source,
        );
    }
}
