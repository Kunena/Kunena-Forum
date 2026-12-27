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
 * The names of the controls in the list of the categories: the text of the button "allow anonymous" had the id of the text of the
 * button before it, so the button had no name for a screen reader, and the label of the target of the batch named no field.
 */
class CategoriesListLabelsTest extends UnitTestCase
{
    public function testTheTextOfEachButtonExistsOnce(): void
    {
        $source = Files::read('src/admin/tmpl/categories/default.php');

        preg_match_all('/aria-labelledby="(cb\w+)</', $source, $used);
        preg_match_all('/role="tooltip" id="(cb\w+)</', $source, $texts);

        $this->assertNotSame([], $used[1]);
        $this->assertSame([], array_diff($used[1], $texts[1]));
        $this->assertSame(array_unique($texts[1]), $texts[1]);
    }

    public function testTheLabelsOfTheBatchNameTheirFields(): void
    {
        $batch = Files::read('src/admin/tmpl/categories/default_batch.php');
        $model = Files::read('src/admin/src/Model/CategoriesModel.php');

        // The id of the list is its name.
        $this->assertSame(1, preg_match("/'select\.genericlist', \\\$batch_categories, '(\w+)'/", $model, $list));
        $this->assertStringContainsString('for="' . $list[1] . '"', $batch);
        $this->assertDoesNotMatchRegularExpression('/<label>\s*<input[^>]*>\s*<\/label>/', $batch);
    }
}
