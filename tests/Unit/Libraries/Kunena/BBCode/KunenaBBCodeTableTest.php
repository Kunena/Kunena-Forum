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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;

/**
 * The [table] which CKEditor writes for a pasted table (tableBbcode() of editor/ckeditor5/src/bbcode.js) is shown as a table: with
 * its headings, empty cells, lines and a list in a cell, and a table in a cell.
 */
final class KunenaBBCodeTableTest extends UnitTestCase
{
    protected function setUp(): void
    {
        // As in KunenaBBCodeTableauTest: the parser is in the folder External of the library.
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path('src/libraries/kunena/src/BBCode/KunenaBBCode.php');
        }
    }

    private function html(string $bbcode): string
    {
        $parser = new BBCode(self::bare(KunenaBBCodeLibrary::class));

        return (string) preg_replace('/\s*\n\s*/', '', $parser->parse($bbcode));
    }

    public function testTheTableOfTheEditorIsATable(): void
    {
        $this->assertSame(
            '<table><tr><th>Name</th><th>Age</th></tr><tr><td><b>Ann</b></td><td></td></tr></table>',
            $this->html("[table]\n[tr][th]Name[/th][th]Age[/th][/tr]\n[tr][td][b]Ann[/b][/td][td][/td][/tr]\n[/table]"),
        );
    }

    public function testACellHasLinesAListAndATable(): void
    {
        $html = $this->html("[table]\n[tr][td]one\ntwo[/td][td][list]\n[*]x\n[/list][/td][td][table]\n[tr][td]in[/td][/tr]\n[/table][/td][/tr]\n[/table]");

        $this->assertStringNotContainsString('[', $html);
        $this->assertMatchesRegularExpression('~<td>one<br ?/?>two</td>~', $html);
        $this->assertStringContainsString('<li>x</li>', $html);
        $this->assertStringContainsString('<td><table><tr><td>in</td></tr></table></td>', $html);
    }
}
