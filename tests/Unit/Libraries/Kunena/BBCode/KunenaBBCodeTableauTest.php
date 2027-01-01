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

use AllowDynamicProperties;
use DOMDocument;
use DOMNodeList;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * [tableau]: two parts of the address were printed into attributes with single quotes, and a single quote is not always encoded
 * by the parser. The parts are plain names now, and the layout encodes single quotes too.
 */
final class KunenaBBCodeTableauTest extends UnitTestCase
{
    private const string BBCODE = 'src/libraries/kunena/src/BBCode/KunenaBBCode.php';

    protected function setUp(): void
    {
        // The parser is in the folder External of the library, and the library of the tags is in the file of KunenaBBCode.
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        // The file of KunenaBBCode loads the parser from the folder of the library.
        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path(self::BBCODE);
        }
    }

    private function links(string $html): DOMNodeList
    {
        $previous = libxml_use_internal_errors(true);
        $dom      = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom->getElementsByTagName('a');
    }

    /**
     * A layout of the template with its variables (the contract of KunenaLayout: properties, and escape()).
     *
     * @param   array<string, int|string>  $properties
     */
    private function layout(string $file, array $properties): string
    {
        $view = new #[AllowDynamicProperties] class () {
            public function escape($text): string
            {
                return htmlspecialchars((string) $text, ENT_COMPAT, 'UTF-8');
            }
        };

        foreach ($properties as $name => $value) {
            $view->{$name} = $value;
        }

        $path = Files::path($file);

        ob_start();
        (function () use ($path): void {
            include $path;
        })->call($view);

        return (string) ob_get_clean();
    }

    public function testAddressOfAViewGivesTheWorkbookAndTheSheet(): void
    {
        $this->assertSame(
            ['VGContest_InteractiveFiscalCalendar', 'FYCalendar'],
            KunenaBBCodeLibrary::tableauNames('https://public.tableau.com/views/VGContest_InteractiveFiscalCalendar/FYCalendar?:embed=y&amp;publish=yes'),
        );
        $this->assertSame(['Book-1.2', 'Sheet_1'], KunenaBBCodeLibrary::tableauNames(' https://public.tableau.com/views/Book-1.2/Sheet_1 '));
    }

    public static function noViews(): array
    {
        return [
            'single quote'        => ["https://public.tableau.com/views/x' onerror='alert(1)/y?z"],
            'single quote, sheet' => ["https://public.tableau.com/views/x/y' autofocus onfocus='alert(1)?z"],
            'encoded quote'       => ['https://public.tableau.com/views/x&#039;y/z?a'],
            'space'               => ['https://public.tableau.com/views/x y/z?a'],
            'a third part'        => ['https://public.tableau.com/views/a/b/c?d'],
            'up the path'         => ['https://public.tableau.com/views/../x?d'],
            'another host'        => ['https://publicXtableau.com/views/a/b?c'],
            'host as a part'      => ['https://evil.example/https://public.tableau.com/views/a/b?c'],
            'http'                => ['http://public.tableau.com/views/a/b?c'],
            'a line after it'     => ["https://public.tableau.com/views/a/b\n' onerror='x"],
            'nothing'             => [''],
        ];
    }

    #[DataProvider('noViews')]
    public function testAnythingElseIsNoView(string $content): void
    {
        $this->assertNull(KunenaBBCodeLibrary::tableauNames($content));
    }

    public function testLayoutOfTableauEncodesSingleQuotesToo(): void
    {
        $html = $this->layout(
            'src/site/template/aurelia/layouts/bbcode/tableau/default.php',
            ['vizualization' => "x' onerror='alert(1)", 'vizualizationTab' => 'y"z<b>'],
        );

        $this->assertStringNotContainsString("' onerror='", $html);
        $this->assertStringNotContainsString('" onerror="', $html);
        // The view, and the link to it for a browser without scripts (its address and its text).
        $this->assertSame(3, substr_count($html, 'x&#039; onerror=&#039;alert(1)/y&quot;z&lt;b&gt;'));
    }

    /**
     * The layout used the embed code of Tableau of the time of the plugins (an <object> with a <param> for each option, sized by an
     * inline script): Tableau embeds a view with its element <tableau-viz> now, and the static image of the code was the one of a
     * single workbook ("VG"). The height of the tag was read but never used.
     */
    public function testLayoutOfTableauIsAViewOfTheEmbeddingApi(): void
    {
        $html = $this->layout(
            'src/site/template/aurelia/layouts/bbcode/tableau/default.php',
            ['vizualization' => 'Book', 'vizualizationTab' => 'Sheet', 'height' => 0],
        );

        $this->assertStringNotContainsString('<param', $html);
        $this->assertStringNotContainsString('<object', $html);
        $this->assertStringContainsString('<tableau-viz src="https://public.tableau.com/views/Book/Sheet"', $html);
        $this->assertStringContainsString('<script type="module" src="https://public.tableau.com/javascripts/api/tableau.embedding.3.latest.min.js"></script>', $html);
        $this->assertStringContainsString('aspect-ratio', $html, 'without a height: the width and 3/4 of it, as before');

        $high = $this->layout(
            'src/site/template/aurelia/layouts/bbcode/tableau/default.php',
            ['vizualization' => 'Book', 'vizualizationTab' => 'Sheet', 'height' => 900],
        );

        $this->assertStringContainsString('height="900px"', $high);
        $this->assertStringNotContainsString('aspect-ratio', $high);
    }

    public function testTagOfTableauUsesTheCheckedNames(): void
    {
        $this->assertSame(1, preg_match('/public function doTableau\([^)]*\)\s*\{(.*?)\n    \}\n/s', Files::read(self::BBCODE), $m));
        $this->assertStringContainsString('self::tableauNames(', $m[1]);
        $this->assertStringNotContainsString('preg_match(', $m[1], 'One place reads the address.');
    }

    /**
     * A [tableau] without its end tag is text: the parser checks the tag and gives no output, and no address behind it became a link.
     */
    public function testAnOpenTagDoesNotTurnTheLinksOff(): void
    {
        $bbcode  = (object) ['autoLink_disable' => 0];
        $library = self::bare(KunenaBBCodeLibrary::class);

        $this->assertTrue($library->doTableau($bbcode, BBCode::BBCODE_CHECK, 'tableau', '', [], ''));
        $this->assertSame(0, $bbcode->autoLink_disable);
    }
    /**
     * A spoiler takes the scripts out of its content: not the one which draws the view. (The spoiler needs a whole site: its rule is read.)
     */
    public function testASpoilerKeepsTheScriptOfAView(): void
    {
        $view = $this->layout('src/site/template/aurelia/layouts/bbcode/tableau/default.php', ['vizualization' => 'A', 'vizualizationTab' => 'B', 'height' => 0]);
        $this->assertSame(1, preg_match("/preg_replace\\('(#<script.*?#is)'/", Files::read('src/libraries/kunena/src/BBCode/Library/BBCodeTextTrait.php'), $rule));
        $rule = stripslashes(str_replace('\\.', '\\\\.', $rule[1]));

        $this->assertSame($view, preg_replace($rule, '', $view));
        $this->assertSame('ab', preg_replace($rule, '', 'a<script>alert(1)</script><script src="https://example.org/x.js"></script>b'));
    }
}
