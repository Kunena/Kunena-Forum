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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Four buttons are only in SCEditor: with CKEditor (the default) their options said Yes and did nothing. They are shown with SCEditor only,
 * and the page of the options of a template knows "showon" (it ignored the one of the similar topics too).
 */
final class EditorOptionsShownTest extends UnitTestCase
{
    public static function templates(): array
    {
        return [['agora'], ['aurelia']];
    }

    #[DataProvider('templates')]
    public function testTheButtonsOfSceditorAreShownWithSceditor(string $template): void
    {
        $config = simplexml_load_string(Files::read("src/site/template/$template/config/config.xml"));

        foreach (['RemoveFormat', 'Maximize', 'Table', 'Horizontalrule'] as $name) {
            $this->assertSame('editorType:sceditor', (string) $config->xpath('//field[@name="' . $name . '"]')[0]['showon'], $name);
        }
    }

    public function testThePageOfTheOptionsKnowsShowon(): void
    {
        $page = Files::read('src/admin/tmpl/template/edit.php');

        $this->assertStringContainsString("useScript('showon')", $page);
        $this->assertStringContainsString('FormHelper::parseShowOnConditions($field->showon, $field->formControl, $field->group)', $page);
    }
}
