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

use Exception;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use Nbbc\BBCodeException;
use Nbbc\BBCodeLexer;

/**
 * The lexer of the parser Nbbc (Kunena 7.1): an unclosed [ followed by many quotes made the pattern of a tag backtrack until PCRE
 * failed (#10341), and the lexer then threw BBCodeException, a class which did not exist (#10332).
 */
final class NbbcLexerTest extends UnitTestCase
{
    protected function setUp(): void
    {
        if (!\defined('_JEXEC')) {
            \define('_JEXEC', 1);
        }

        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });
    }

    public function testTheExceptionOfTheLexerExists(): void
    {
        $this->assertTrue(class_exists(BBCodeException::class));
        $this->assertTrue(is_subclass_of(BBCodeException::class, Exception::class));
    }

    public function testAnUnclosedTagWithManyQuotesIsText(): void
    {
        $text  = 'Hello [b ' . str_repeat('"a" ', 20000) . 'world';
        $lexer = new BBCodeLexer($text);
        $out   = '';

        while ($lexer->nextToken() !== BBCode::BBCODE_EOI) {
            $out .= $lexer->text;
        }

        $this->assertSame($text, $out);
        $this->assertSame(PREG_NO_ERROR, preg_last_error());
    }

    private static function html(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (new BBCode())->parse($text)));
    }

    /**
     * Text in square brackets which starts with the name of a tag is text: "[Quote of the day]" became a quote, and the
     * Markdown link "[Hide the replies for guests](...)" the [hide] of Kunena. Words after the name of a tag without "="
     * are no parameters of Kunena: its tags take "name=value" or "=value".
     */
    public function testBracketsWithWordsAfterATagNameAreText(): void
    {
        $this->assertSame('[Quote of the day] text', self::html('[Quote of the day] text'));
        $this->assertSame('[Hide the replies for guests, per category](features/hide.md)', self::html('[Hide the replies for guests, per category](features/hide.md)'));

        $lexer = new BBCodeLexer('[quote of the day]');
        $this->assertSame(BBCode::BBCODE_TEXT, $lexer->nextToken());
        $this->assertSame('[quote of the day]', $lexer->text);
    }

    public function testTagsWithParametersAreStillTags(): void
    {
        $this->assertStringContainsString('bbcode_quote', self::html('[quote]hi[/quote]'));
        $this->assertStringContainsString('jane wrote:', self::html('[quote="jane"]hi[/quote]'));
        $this->assertStringContainsString('jane wrote:', self::html('[quote name=jane]hi[/quote]'));
        $this->assertStringContainsString('jane wrote:', self::html('[quote = "jane" ]hi[/quote]'));
        $this->assertStringContainsString('href="https://a.example"', self::html('[url=https://a.example]a[/url]'));
        $this->assertStringContainsString('<b>x</b>', self::html('[b ]x[/b ]'));
        // A default value of several words, as [font=Times New Roman size=4] of Nbbc.
        $this->assertStringContainsString('Times New Roman', self::html('[font=Times New Roman size=4]x[/font]'));
        // A word after a parameter stays a part of the tag: only a word right after the name makes it text.
        $this->assertStringContainsString('bbcode_quote', self::html('[quote name=jane extra]hi[/quote]'));
    }

    /**
     * Code with many quotes after a [ (VBA, CSV: #9744) stays as it was written.
     */
    public function testCodeWithQuotesAfterABracketIsText(): void
    {
        $text  = 'Range("A1").Value = [x ' . str_repeat('"","",', 20000) . ' end';
        $lexer = new BBCodeLexer($text);
        $out   = '';

        while ($lexer->nextToken() !== BBCode::BBCODE_EOI) {
            $out .= $lexer->text;
        }

        $this->assertSame($text, $out);
        $this->assertSame(PREG_NO_ERROR, preg_last_error());
    }

    /**
     * Empty brackets, and a control character next to a bracket (it is taken out, nothing is left of it), gave ord() an empty text,
     * which is deprecated in PHP 8.5.
     */
    /**
     * The first token of a text which is a tag, with its value.
     */
    private static function tag(string $text): array
    {
        $lexer = new BBCodeLexer($text);

        return $lexer->nextToken() === BBCode::BBCODE_TAG ? [$lexer->text, $lexer->tag['_default']] : [];
    }

    /**
     * Brackets in a quoted value: the tag was text, and the text of a spoiler with such a title was open to everybody.
     */
    public function testAQuotedValueMayHaveBrackets(): void
    {
        $this->assertSame(['[spoiler="Chapter [3]"]', 'Chapter [3]'], self::tag('[spoiler="Chapter [3]"]He dies[/spoiler]'));
        $this->assertSame(['[quote="Tom [x]" post=12]', 'Tom [x]'], self::tag('[quote="Tom [x]" post=12]a[/quote]'));
        $this->assertSame(['[quote="Tom"]', 'Tom'], self::tag('[quote="Tom"]a [b="x"]'));
    }

    /**
     * ... but a sentence in brackets is none, and a tag which hides its text is never a part of a value.
     */
    public function testATagInQuotesInBracketsStaysATag(): void
    {
        $this->assertSame('[He said &quot;<i>hello</i>&quot; to me]', self::html('[He said "[i]hello[/i]" to me]'));
        $this->assertSame('[a=&quot;<i>hello</i>&quot; to me]', self::html('[a="[i]hello[/i]" to me]'));
        $this->assertSame([], self::tag('[spoiler="a [hide]b"]'));

        $text  = str_repeat('[a="[" "', 20000);
        $start = microtime(true);
        new BBCodeLexer($text);
        $this->assertLessThan(2, microtime(true) - $start);
    }

    /**
     * Two apostrophes in an address were taken out, and the link went to another page.
     */
    public function testTheQuotesInAValueStay(): void
    {
        $this->assertSame("https://e.example/Rock_'n'_Roll", self::tag("[url=https://e.example/Rock_'n'_Roll]")[1]);
        $this->assertSame("Don't say it's", self::tag("[spoiler=Don't say it's]")[1]);
        $this->assertSame('red', self::tag("[color='red']")[1]);
        $this->assertSame('red', self::tag('[color= "red"]')[1]);
    }

    public function testAnEmptyTokenGivesNoNoticeOfPhp(): void
    {
        $notices = [];
        set_error_handler(static function (int $level, string $message) use (&$notices): bool {
            $notices[] = $message;

            return true;
        });

        try {
            $this->assertSame('a [] b', self::html('a [] b'));
            $this->assertSame('a<b>x</b>', self::html("a\x01[b]x[/b]\x01"));

            // As in [code]: everything is text.
            $lexer           = new BBCodeLexer("\x01[b]");
            $lexer->verbatim = true;
            $out             = '';

            while ($lexer->nextToken() !== BBCode::BBCODE_EOI) {
                $out .= $lexer->text;
            }

            $this->assertSame('[b]', $out);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $notices);
    }

    /**
     * Brackets with a quote or two hyphens were a comment of the parser: the name in $row['name'] was gone from the post, the mails and
     * the search.
     */
    public function testBracketsWithAQuoteOrHyphensAreText(): void
    {
        foreach (["\$row['name'] = \$_POST['name']; \$a[0]", "\$a['b']['c'] and [i]['d'][/i]", 'See [-- here --] ok', "['a', 'b']"] as $text) {
            $expected = str_replace(['[i]', '[/i]'], ['<i>', '</i>'], $text);
            $this->assertSame($expected, html_entity_decode(self::html($text), ENT_QUOTES));
        }
    }
}
