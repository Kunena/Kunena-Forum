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

use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The save of a category took the third field out of the request, whatever it was: the token of the form as Kunena sends it, but the
 * name or the parent when the fields came in another order. The token needs no removal: bind() takes the properties of the category only.
 */
final class CategorySaveFieldsByNameTest extends UnitTestCase
{
    public function testNoFieldIsRemovedByItsPlace(): void
    {
        $this->assertStringNotContainsString('array_splice($post', Files::read('src/admin/src/Controller/CategoryController.php'));
    }

    public function testTheTokenIsNoPropertyOfTheCategory(): void
    {
        $this->requireJoomla();

        $token    = md5('token');
        $category = $this->bare(KunenaCategory::class);
        $category->bind(['task' => 'save', $token => '1', 'name' => 'News', 'iconset' => 'default', 'params' => []]);

        $this->assertSame('News', $category->name);
        $this->assertObjectNotHasProperty($token, $category);
    }
}
