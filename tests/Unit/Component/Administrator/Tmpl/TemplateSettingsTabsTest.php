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
 * The settings of a template: each tab names its panel by the id which the panel has (the translated name was used, so the two did
 * not match), and the field finds its description, which the fields of Joomla name as "<id of the field>-desc".
 */
final class TemplateSettingsTabsTest extends UnitTestCase
{
    public function testTabsAndPanelsNameEachOther(): void
    {
        $source = Files::read('src/admin/tmpl/template/edit.php');
        $name   = 'tab_<?php echo strtolower($fieldset->name); ?>';

        foreach (['id="' . $name . '-tab"', 'data-bs-target="#' . $name . '"', 'aria-controls="' . $name . '"', 'id="' . $name . '"', 'aria-labelledby="' . $name . '-tab"'] as $attribute) {
            $this->assertSame(1, substr_count($source, $attribute), $attribute);
        }

        $this->assertSame(1, substr_count($source, 'aria-selected="true"'), 'Only the first tab is open.');
    }

    public function testTheDescriptionHasTheIdWhichTheFieldNames(): void
    {
        $this->assertStringContainsString("' id=\"' . \$field->id . '-desc\"'", Files::read('src/admin/tmpl/template/edit.php'));
    }

    public function testEveryBoxIsClosed(): void
    {
        $source = Files::read('src/admin/tmpl/template/edit.php');

        $this->assertSame(preg_match_all('/<div\b/', $source), substr_count($source, '</div>'));
    }
}
