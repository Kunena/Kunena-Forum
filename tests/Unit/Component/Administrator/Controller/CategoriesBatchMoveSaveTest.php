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
 * The batch move of categories saves each category, as the batch of the access and the form: the move was an update in SQL, so the
 * events of the save did not run, and Smart Search kept the posts of a category moved under a parent which is not published (the
 * forum hides them). (The task needs a whole site: its code is read.)
 */
final class CategoriesBatchMoveSaveTest extends UnitTestCase
{
    public function testTheMoveSavesTheCategory(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/CategoriesController.php'));

        $this->assertSame(1, preg_match("/if \(\\\$catParent && \\\$task == 'move'\) \{.*?reOrder/s", $source, $move));
        $this->assertStringContainsString('$category->parentid = (int) $catParent;', $move[0]);
        $this->assertStringContainsString('$category->save();', $move[0]);
        $this->assertStringNotContainsString("->set(\$this->db->quoteName('parentid')", $move[0]);
    }
}
