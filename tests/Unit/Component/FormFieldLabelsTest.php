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

namespace Kunena\Tests\Unit\Component;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The fields of these forms have a name for a screen reader: their label text stood in the cell beside them without a <label for>,
 * or around them was an empty <label>, so the field was read as "edit text" or "combo box" without its name (the category, its
 * translations, a rank, a smiley, a social network, a style sheet).
 */
final class FormFieldLabelsTest extends UnitTestCase
{
    /**
     * The names of the fields which a user fills in: a name ends with its quote, or is the start of an array (translations[...]).
     * The checkbox of the icon is in a <label> with its text; the fields of Joomla have their own label.
     */
    private const string FIELDS = 'filecontent"|nourl"|name"|profileurl"|fa"|language"|icon"|icon_image"|class_sfx"|description"|headerdesc"'
        . '|topictemplate"|rankTitle"|rankMin"|rankGroup"|smileyCode"|params\[[a-zA-Z]+\]"|translations\[';

    public static function forms(): array
    {
        $forms = [];

        foreach (
            [
            'src/admin/tmpl/category/edit.php',
            'src/admin/tmpl/rank/edit.php',
            'src/admin/tmpl/smiley/edit.php',
            'src/admin/tmpl/tools/modifysocials.php',
            'src/admin/tmpl/template/editcss.php',
            'src/admin/tmpl/template/editscss.php',
            'src/site/template/aurelia/layouts/category/manage/default.php',
            ] as $file
        ) {
            $forms[basename(\dirname($file)) . '/' . basename($file)] = [$file];
        }

        return $forms;
    }

    #[DataProvider('forms')]
    public function testEachFieldHasAName(string $file): void
    {
        $source = Files::read($file);

        preg_match_all('/<label\b[^>]*\bfor="([^"]+)"/', $source, $labels);
        preg_match_all('/<(input|select|textarea)\b[^>]*>/s', $source, $fields);

        $unnamed = [];

        foreach ($fields[0] as $field) {
            if (!preg_match('/\bname="(' . self::FIELDS . ')/', $field)) {
                continue;
            }

            if (str_contains($field, 'aria-label')) {
                continue;
            }

            if (!preg_match('/\bid="([^"]+)"/', $field, $id) || !\in_array($id[1], $labels[1], true)) {
                $unnamed[] = trim(substr(preg_replace('/\s+/', ' ', $field), 0, 90));
            }
        }

        $this->assertNotEmpty($fields[0], "$file has no fields.");
        $this->assertSame([], $unnamed, "Fields of $file without a label.");
    }
}
