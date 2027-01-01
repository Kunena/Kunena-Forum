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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * [color] takes the colours of rgb() and hsl() (CKEditor writes the colours of its palette as hsl(0, 75%, 60%)): the tag of such a
 * colour was left as text in the post. Nothing which could leave the style (a quote, a ";") is taken.
 */
final class KunenaBBCodeColorTest extends UnitTestCase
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

    public static function colours(): array
    {
        return [
            'hsl'        => ['hsl(0, 75%, 60%)'],
            'rgb'        => ['rgb(255,0,0)'],
            'rgba'       => ['rgba(255, 0, 0, 0.5)'],
            'a name'     => ['red'],
            'a hex value' => ['#ff0000'],
            'oklch'       => ['oklch(0.21 0.034 264.665)'],
            'lab'         => ['lab(29.2% -39.3 20 / 0.5)'],
            'a space'     => ['color(srgb 0.1 0.2 0.3)'],
        ];
    }

    #[DataProvider('colours')]
    public function testTheColourIsTaken(string $colour): void
    {
        $html = (new BBCode(self::bare(KunenaBBCodeLibrary::class)))->Parse("[color={$colour}]x[/color]");

        $this->assertStringStartsWith('<span style="color: ', $html);
        $this->assertStringNotContainsString('[color', $html);
    }

    public static function refused(): array
    {
        return [
            'another property'  => ['red;background:url(x)'],
            'a quote'           => ['red" onmouseover="x'],
            'a variable'        => ['var(--text)'],
            'nested brackets'   => ['color(url(x))'],
            'a function of CSS' => ['expression(alert(1))'],
        ];
    }

    #[DataProvider('refused')]
    public function testAnythingElseIsRefused(string $colour): void
    {
        $html = (new BBCode(self::bare(KunenaBBCodeLibrary::class)))->Parse("[color={$colour}]x[/color]");

        $this->assertStringNotContainsString('<span', $html);
    }

    /**
     * A font with a name in another script (Word in Chinese or Japanese): the post showed the tag as text.
     */
    public function testAFontMayHaveANameInAnyScript(): void
    {
        $bbcode = new BBCode(self::bare(KunenaBBCodeLibrary::class));

        foreach (['微软雅黑', 'ＭＳ 明朝', 'Söhne', 'Comic Sans MS'] as $font) {
            $this->assertStringNotContainsString('[font', $bbcode->Parse("[font={$font}]x[/font]"));
        }

        $this->assertStringContainsString('[font', $bbcode->Parse('[font=a;color:red]x[/font]'));
    }

    /**
     * SCEditor writes [ltr] for text pasted from Word and PowerPoint: the forum did not know it. And a list ended [rtl].
     */
    public function testBothDirectionsAreKnownAndMayHoldAList(): void
    {
        $bbcode = new BBCode(self::bare(KunenaBBCodeLibrary::class));

        foreach (['ltr', 'rtl'] as $direction) {
            $html = $bbcode->Parse("[{$direction}]a\n[list][*]x[/list][/{$direction}]");

            $this->assertStringStartsWith('<div style="direction: ' . $direction, $html);
            $this->assertMatchesRegularExpression('~</ul>\s*</div>$~', $html);
        }

        $this->assertMatchesRegularExpression('~^<b>.*</b>$~s', $bbcode->Parse('[b]a [rtl]b[/rtl] c[/b]'));
    }

    /**
     * A picture in bold or coloured text ended the format: the words behind it were plain.
     */
    public function testAPictureDoesNotEndTheFormatAroundIt(): void
    {
        $bbcode = new BBCode(self::bare(KunenaBBCodeLibrary::class));

        foreach (['img', 'attachment'] as $tag) {
            $bbcode->addRule($tag, ['mode' => BBCode::BBCODE_MODE_CALLBACK, 'method' => static fn ($bbcode, $action): true|string => $action == BBCode::BBCODE_CHECK ? true : '<img>'] + $bbcode->getRule($tag));

            $this->assertSame('<b>Look <img> here</b>', $bbcode->Parse("[b]Look [{$tag}]a.png[/{$tag}] here[/b]"));
            $this->assertStringEndsWith('<img> here</span>', $bbcode->Parse("[color=red]Look [{$tag}]a.png[/{$tag}] here[/color]"));
        }
    }
}
