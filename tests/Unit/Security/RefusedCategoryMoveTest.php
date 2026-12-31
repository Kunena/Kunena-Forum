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

namespace Kunena\Tests\Unit\Security;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A category admin whose move of his category is refused keeps the access settings: they were taken from the refused parent.
 */
class RefusedCategoryMoveTest extends UnitTestCase
{
    public function testTheAccessIsNotTheOneOfTheRefusedParent(): void
    {
        $code   = Files::read('src/admin/src/Controller/CategoryController.php');
        $refuse = strpos($code, "\$post['parentid'] = \$category->parentid;");
        $parent = strpos($code, '$parent = $category->getParent();');

        $this->assertIsInt($parent);
        $this->assertGreaterThan($refuse, $parent);
        $this->assertLessThan(strpos($code, "'accesstype' => \$parent->accesstype"), $parent);
    }
}
