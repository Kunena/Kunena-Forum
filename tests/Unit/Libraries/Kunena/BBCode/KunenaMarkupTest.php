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

use Kunena\Forum\Libraries\BBCode\KunenaMarkup;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Markdown and html in a message are converted to BBCode before the message is parsed.
 */
final class KunenaMarkupTest extends UnitTestCase
{
    public static function markdown(): array
    {
        return [
            'bold and italic' => ['**bold** and *it*', '[b]bold[/b] and [i]it[/i]'],
            'a link'          => ['[x](https://e.com)', '[url=https://e.com]x[/url]'],
            'inline code'     => ['`code`', '[font=monospace]code[/font]'],
            'a heading'       => ['# Title', '[size=6][b]Title[/b][/size]'],
        ];
    }

    #[DataProvider('markdown')]
    public function testMarkdownBecomesBBCode(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, false));
    }

    public function testAListBecomesBBCode(): void
    {
        $this->assertSame('[ul][li]a' . "\n" . '[/li][li]b' . "\n" . '[/li][/ul]', KunenaMarkup::toBBCode("- a\n- b", true, false));
    }

    /**
     * An address in bold or italic text took the marks which close the text: they were in the link, and the text was not bold.
     */
    public static function markedAddresses(): array
    {
        return [
            'bold'                      => ['**https://e.com/a**', '[b]https://e.com/a[/b]'],
            'bold, at the end'          => ['**see https://e.com/a**.', '[b]see https://e.com/a[/b].'],
            'italic'                    => ['*https://e.com/a*', '[i]https://e.com/a[/i]'],
            'italic with underscores'   => ['_https://e.com/a_b_', '[i]https://e.com/a_b[/i]'],
            'struck'                    => ['~~https://e.com/a~~', '[s]https://e.com/a[/s]'],
            'marks in the address stay' => ['https://e.com/a_b_*c*d ok', 'https://e.com/a_b_*c*d ok'],
            'an underscore at the end'  => ['https://e.com/Foo_ ok', 'https://e.com/Foo_ ok'],
        ];
    }

    #[DataProvider('markedAddresses')]
    public function testTheMarksAroundAnAddressAreNotInIt(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, false));
    }

    /**
     * The name of a user is no Markdown: a quote of "_john_" had a tag in its name.
     */
    public static function names(): array
    {
        return [
            'a quote'            => ['[quote="_john_" post=12]hi[/quote]'],
            'a mention'          => ['[mention=5]_john_[/mention]'],
            'the title of a box' => ['[spoiler=a *b* c]x[/spoiler]'],
        ];
    }

    #[DataProvider('names')]
    public function testANameInATagStays(string $text): void
    {
        $this->assertSame($text, KunenaMarkup::toBBCode($text, true, false));
    }

    public function testTheTextOfAQuoteAndALinkWithTheWordAreStillMarkdown(): void
    {
        $this->assertSame('[quote="_john_"][b]hi[/b][/quote]', KunenaMarkup::toBBCode('[quote="_john_"]**hi**[/quote]', true, false));
        $this->assertSame('[url=https://e.com]quote me[/url]', KunenaMarkup::toBBCode('[quote me](https://e.com)', true, false));
    }

    /**
     * The items of a list with empty lines between them are one list: each item was a list of its own, so every number was 1.
     */
    public static function looseLists(): array
    {
        return [
            'numbers'             => ["1. a\n\n2. b\n\n\n3. c\n\ntext", "[ol][li]a\n[/li][li]b\n[/li][li]c\n[/li][/ol]\n\ntext"],
            'a list in a list'    => ["- a\n\n  - b\n\n- c", "[ul][li]a\n[ul][li]b\n[/li][/ul]\n[/li][li]c\n[/li][/ul]"],
            'a list of the other kind' => ["- a\n\n1. b", "[ul][li]a\n[/li][/ul]\n\n[ol][li]b\n[/li][/ol]"],
        ];
    }

    #[DataProvider('looseLists')]
    public function testEmptyLinesDoNotEndAList(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, false));
    }

    /**
     * A code block which shows how to write a code block ended at the tag in it, and the rest of the code was read as BBCode.
     */
    public function testATagInACodeBlockDoesNotEndIt(): void
    {
        $this->assertSame("[code]Use [code]x[ /code] here[/code]", KunenaMarkup::toBBCode("```\nUse [code]x[/code] here\n```", true, false));
        $this->assertSame('[code][code]x[ /code] y[/code]', KunenaMarkup::toBBCode('<pre><code>[code]x[/code] y</code></pre>', false, true));
    }

    /**
     * An address with a part in brackets (Wikipedia) ended at the first closing bracket: the link went nowhere, and the rest of the
     * address was left behind it.
     */
    public static function linksWithBrackets(): array
    {
        return [
            'a link'                 => ['[Joomla](https://e.com/Joomla_(CMS)) ok', '[url=https://e.com/Joomla_(CMS)]Joomla[/url] ok'],
            'text behind the part'   => ['[a](https://e.com/a_(b)_c "t")', '[url=https://e.com/a_(b)_c]a[/url]'],
            'an image'               => ['![a](https://e.com/a_(b).png)', '[img]https://e.com/a_(b).png[/img]'],
            'a link in brackets'     => ['(see [a](https://e.com/a))', '(see [url=https://e.com/a]a[/url])'],
            'a bracket never closed' => ['[a](https://e.com/a_(b)', '[url=https://e.com/a_(b]a[/url]'],
        ];
    }

    #[DataProvider('linksWithBrackets')]
    public function testAnAddressWithAPartInBracketsIsWhole(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, false));
    }

    /**
     * The parts of a table (thead, tbody, tfoot), which every editor writes, were shown as text in the table.
     */
    public function testThePartsOfAnHtmlTableAreNotShown(): void
    {
        $this->assertSame(
            '[table][tr][th]a[/th][/tr][tr][td]b[/td][/tr][tr][td]c[/td][/tr][/table]',
            KunenaMarkup::toBBCode(
                '<table><thead class="x"><tr><th>a</th></tr></thead><tbody><tr><td>b</td></tr></tbody><tfoot><tr><td>c</td></tr></tfoot></table>',
                false,
                true,
            ),
        );
    }

    public function testTheTextStaysWhenBothConversionsAreOff(): void
    {
        $this->assertSame('**not converted**', KunenaMarkup::toBBCode('**not converted**', false, false));
    }

    public function testAnEmptyTextStaysEmpty(): void
    {
        $this->assertSame('', KunenaMarkup::toBBCode('', true, true));
    }

    public function testQuotesInQuotesStopAfterTenLevels(): void
    {
        $this->assertSame(str_repeat('[quote]', 10) . '> x' . str_repeat('[/quote]', 10), KunenaMarkup::toBBCode(str_repeat('> ', 11) . 'x', true, false));

        // Thousands of quote marks used all the memory of the page.
        $before = memory_get_usage();
        KunenaMarkup::toBBCode(str_repeat('> ', 50000) . 'x', true, false);
        $this->assertLessThan(16 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public static function addresses(): array
    {
        return [
            'https'               => ['https://example.com/a?b=1', 'https://example.com/a?b=1'],
            'http'                => ['http://x.org', 'http://x.org'],
            'mail'                => ['mailto:a@b.c', 'mailto:a@b.c'],
            'a path of the site'  => ['/forum/topic/1', '/forum/topic/1'],
            'spaces around'       => ['  https://ok.com  ', 'https://ok.com'],
            'no protocol address' => ['//evil.com', null],
            'javascript'          => ['javascript:alert(1)', null],
            'data'                => ['data:text/html,x', null],
            'ftp'                 => ['ftp://x.com', null],
            'a space inside'      => ['https://a.com/x y', null],
            'a quote inside'      => ['https://a.com/"x', null],
            'empty'               => ['', null],
        ];
    }

    #[DataProvider('addresses')]
    public function testSafeUrl(string $url, ?string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::safeUrl($url));
    }

    /**
     * A list starts with 1: "2. No" (the answer to the second question) was shown as "1. No", and a second line of an item made the next one
     * the number 1 again.
     */
    public function testANumberWhichIsNotTheFirstStays(): void
    {
        $this->assertSame('2. No, that is wrong', KunenaMarkup::toBBCode('2. No, that is wrong', true, false));
        $this->assertStringContainsString("\n2. b", KunenaMarkup::toBBCode("1. a\n   more of a\n2. b", true, false));
        $this->assertStringContainsString('[li]b', KunenaMarkup::toBBCode("1. a\n2. b", true, false));
    }

    /**
     * The number 0 is not the first one of a list either: "0. zero" was shown as "1. zero", and the items behind it one too high.
     */
    public function testTheNumberZeroStays(): void
    {
        $this->assertSame("0. zero\n[ol][li]one\n[/li][li]two\n[/li][/ol]", KunenaMarkup::toBBCode("0. zero\n1. one\n2. two", true, false));
    }

    /**
     * An item of the other kind starts a list of its own: a number behind a bullet became a bullet, and a bullet behind a number got a number.
     */
    public static function mixedLists(): array
    {
        return [
            'a number behind a bullet'    => ["- a\n1. b\n2. c", "[ul][li]a\n[/li][/ul]\n[ol][li]b\n[/li][li]c\n[/li][/ol]"],
            'a bullet behind a number'    => ["1. a\n- b", "[ol][li]a\n[/li][/ol]\n[ul][li]b\n[/li][/ul]"],
            'in a list'                   => ["- a\n  - b\n  1. c\n- d", "[ul][li]a\n[ul][li]b\n[/li][/ul]\n[ol][li]c\n[/li][/ol]\n[/li][li]d\n[/li][/ul]"],
            'less deep, still in an item' => ["- a\n    - b\n  1. c", "[ul][li]a\n[ul][li]b\n[/li][/ul]\n[ol][li]c\n[/li][/ol]\n[/li][/ul]"],
            'the same kind'               => ["1. a\n   - b\n2. c", "[ol][li]a\n[ul][li]b\n[/li][/ul]\n[/li][li]c\n[/li][/ol]"],
        ];
    }

    #[DataProvider('mixedLists')]
    public function testAnItemOfTheOtherKindStartsAList(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, false));
    }

    public static function slowTexts(): array
    {
        return [
            'blocks of code which are not closed' => ["```a\n~~~~b\n"],
            'tags of BBCode'                      => ['[code]'],
            'bold'                                => ['**a '],
            'italic'                              => ['*a '],
            'underscores'                         => ['_a '],
            'struck'                              => ['~~a '],
            'code of HTML'                        => ['<pre><code '],
            'headings of HTML'                    => ['<h1>'],
        ];
    }

    /**
     * Each mark or tag which is never closed read the rest of the text again: a page of such posts kept the server busy for half a minute.
     * The time of four times the text tells it, whatever the speed of the computer (it was sixteen times the time).
     */
    #[DataProvider('slowTexts')]
    public function testALongTextTakesNoLongTime(string $piece): void
    {
        $time = static function (int $length) use ($piece): float {
            $text = str_repeat($piece, intdiv($length, \strlen($piece)));
            $best = INF;

            for ($i = 0; $i < 3; $i++) {
                $start = hrtime(true);
                KunenaMarkup::toBBCode($text, true, true);
                $best = min($best, (hrtime(true) - $start) / 1e9);
            }

            return $best;
        };

        $this->assertLessThan(max(0.1, 9 * $time(15000)), $time(60000));
    }

    /**
     * PHP gives up on a text which is too much for an expression: the whole message was empty then.
     */
    public function testATextWithTagsWhichAreNotClosedIsNotEmpty(): void
    {
        foreach (['<pre>' . str_repeat(' ', 16000) . 'x', str_repeat('<a href="x">', 1400)] as $text) {
            $this->assertStringStartsWith(substr($text, 0, 5), KunenaMarkup::toBBCode($text, false, true));
        }
    }

    public static function pairs(): array
    {
        return [
            'the first end which fits'        => ["````php\na\n```\nb\n`````\nc", "[code=php]a\n```\nb[/code]\nc"],
            'other marks do not end it'       => ["~~~\na\n```\nb", "~~~\na\n```\nb"],
            'a tag in a tag without its end'  => ['[url=[img]/a.png[/img]', '[url=[img]/a.png[/img]'],
            'a link behind an anchor'         => ['<a name="top"><a href="/x">y</a>', '<a name="top">[url=/x]y[/url]'],
            'an address which is not allowed' => ['<a href="javascript:x">y</a>', 'y'],
            'code with its language'          => ['<pre><code class="language-php">a &lt; b</code></pre>', '[code=php]a < b[/code]'],
            'headings of two sizes'           => ['<h1>a<h2>b</h2>', "<h1>a\n[size=5][b]b[/b][/size]\n"],
            'marks next to each other'        => ['**a** b** _c_d_', '[b]a[/b] b** [i]c_d[/i]'],
        ];
    }

    #[DataProvider('pairs')]
    public function testAMarkEndsAtTheFirstOneWhichFits(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, true));
    }

    public static function boldAndItalic(): array
    {
        return [
            'both'                          => ['***both***', '[b][i]both[/i][/b]'],
            'two in a line'                 => ['***a*** and ***b***', '[b][i]a[/i][/b] and [b][i]b[/i][/b]'],
            'italic at the end of the bold' => ['**bold *both***', '[b]bold [i]both[/i][/b]'],
            'bold at the end of the italic' => ['*it **both***', '[i]it [b]both[/b][/i]'],
            'italic at the start'           => ['***both* bold**', '[b][i]both[/i] bold[/b]'],
            'bold at the start'             => ['***both** it*', '[i][b]both[/b] it[/i]'],
            'two bold words'                => ['**a****b**', '[b]a[/b][b]b[/b]'],
            'only stars'                    => ['2 ** 3 *** 4', '2 ** 3 *** 4'],
        ];
    }

    /**
     * The tags of bold and italic text were crossed ([b][i]both[/b][/i]).
     */
    #[DataProvider('boldAndItalic')]
    public function testBoldAndItalicTagsAreNotCrossed(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, false));
    }

    /**
     * The stars of two items in one line were the marks of italic text, and the list was gone.
     */
    public function testABBCodeListInOneLineStays(): void
    {
        foreach (['[list][*]one[*]two[*]three[/list]', '[list=1][*]one [*]two[/list]'] as $text) {
            $this->assertSame($text, KunenaMarkup::toBBCode($text, true, false));
        }

        $this->assertSame('[list][*][i]one[/i][*][b]two[/b][/list]', KunenaMarkup::toBBCode('[list][*]*one*[*]**two**[/list]', true, false));
    }

    /**
     * The text of [terminal] is shown as it is, as that of [code]: a comment of a shell became a heading, and the reader saw its tags.
     */
    public function testTheTextOfATerminalIsNotConverted(): void
    {
        $text = "[terminal]\n# apt update\necho \"<b>\" * 2 *\n[/terminal]";

        $this->assertSame($text, KunenaMarkup::toBBCode($text, true, true));
    }

    /**
     * So is the text of [icode]: "[icode]__init__[/icode]" was shown as "[b]init[/b]".
     */
    public function testTheTextOfInlineCodeIsNotConverted(): void
    {
        $text = 'Use [icode]__init__[/icode], [icode]**kw[/icode] and [icode]<b>x</b>[/icode]';

        $this->assertSame($text, KunenaMarkup::toBBCode($text, true, true));
        $this->assertSame('[icode]a [b]bold[/b]', KunenaMarkup::toBBCode('[icode]a **bold**', true, false));
    }

    /**
     * The button Quote puts the text between the tags without line breaks: a code block at the start of the quoted post was no code, its
     * end opened a code block, and the answer was in the quote.
     */
    public function testMarkdownAtTheEdgesOfAQuote(): void
    {
        $this->assertSame(
            "[quote=\"Jane\"]\n[code]echo 1;[/code]\nDoes it work?[/quote]\n\nTry:\n[code]ls -l[/code]\nBye",
            KunenaMarkup::toBBCode("[quote=\"Jane\"]```\necho 1;\n```\nDoes it work?[/quote]\n\nTry:\n```\nls -l\n```\nBye", true, false),
        );
        $this->assertSame("[quote]\na\n[code]b[/code]\n[/quote]\nc", KunenaMarkup::toBBCode("[quote]\na\n```\nb\n```[/quote]\nc", true, false));
        $this->assertSame("[quote]\n[size=6][b]Title[/b][/size]\n[/quote]", KunenaMarkup::toBBCode('[quote]# Title[/quote]', true, false));
        $this->assertSame('[quote]a[/quote] b', KunenaMarkup::toBBCode('[quote]a[/quote] b', true, false));
    }

    /**
     * The same for the other boxes: the end of a spoiler was taken by the code in it, so the rest of the post was hidden in the spoiler.
     */
    public function testMarkdownAtTheEdgesOfABox(): void
    {
        $this->assertSame(
            "[spoiler]\n[code]a[/code]\n[/spoiler]\nanswer\n[code]b[/code]\nend",
            KunenaMarkup::toBBCode("[spoiler]```\na\n```[/spoiler]\nanswer\n```\nb\n```\nend", true, false),
        );
        $this->assertSame("[spoiler=x]\n[ul][li]a\n[/li][li]b\n[/li][/ul]\n[/spoiler]", KunenaMarkup::toBBCode("[spoiler=x]- a\n- b[/spoiler]", true, false));
        $this->assertSame("[center]\n[size=6][b]Title[/b][/size]\n[/center]", KunenaMarkup::toBBCode('[center]# Title[/center]', true, false));
        $this->assertSame('[ul][li][hide]a[/hide] b' . "\n[/li][/ul]", KunenaMarkup::toBBCode('- [hide]a[/hide] b', true, false));
    }

    /**
     * The marks of a code block with ">" in front of them were shown, and its text was read as Markdown.
     */
    public function testACodeBlockInAMarkdownQuote(): void
    {
        $this->assertSame("[quote][code]# x\na *b* c[/code]\nd[/quote]\ne", KunenaMarkup::toBBCode("> ```\n> # x\n> a *b* c\n> ```\n> d\ne", true, false));
        $this->assertSame("[quote][quote][code]a[/code][/quote][/quote]", KunenaMarkup::toBBCode("> > ```\n> > a\n> > ```", true, false));
    }

    /**
     * The marks at the end of a heading are no text only behind a space: "What is new in C#" lost its last letter.
     */
    public static function headingEnds(): array
    {
        return [
            'a name which ends with the mark' => ['## What is new in C#', 'What is new in C#'],
            'such a name and closing marks'   => ['## What is new in C# ##', 'What is new in C#'],
            'closing marks'                   => ['## Head ##', 'Head'],
            'closing marks and spaces'        => ['## Head  #  ', 'Head'],
            'spaces only'                     => ['## Head  ', 'Head'],
        ];
    }

    #[DataProvider('headingEnds')]
    public function testTheEndOfAHeading(string $text, string $expected): void
    {
        $this->assertSame('[size=5][b]' . $expected . '[/b][/size]', KunenaMarkup::toBBCode($text, true, false));
    }

    /**
     * One dash in a column is enough in Markdown: a table with "|:-:|" or "|--|--|" stayed text.
     */
    public static function tableDashes(): array
    {
        $table = "[table][tr][th]a[/th][th]b[/th][/tr]\n[tr][td]c[/td][td]d[/td][/tr][/table]";

        return [
            'three dashes'           => ["|a|b|\n|---|---|\n|c|d|", $table],
            'two dashes'             => ["|a|b|\n|--|--|\n|c|d|", $table],
            'one dash'               => ["a | b\n- | -\nc | d", $table],
            'one dash in the middle' => ["|a|b|\n|:-:|:-:|\n|c|d|", $table],
            'a line of one dash'     => ["a | b\n-\nc | d", "a | b\n-\nc | d"],
            'a line below a text'    => ["Volvo | 2004\n-----\nFor sale", "Volvo | 2004\n-----\nFor sale"],
            'one column'             => ["|a|\n---\n|c|", "[table][tr][th]a[/th][/tr]\n[tr][td]c[/td][/tr][/table]"],
            'a line of two dashes'   => ["a | b\n--\nc | d", "a | b\n--\nc | d"],
        ];
    }

    #[DataProvider('tableDashes')]
    public function testTheDashesUnderTheHeaderOfATable(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, false));
    }

    public static function spoilers(): array
    {
        return [
            'two lines in an item' => ["1. [spoiler]The killer is\nJohn[/spoiler]", "[ol][li][spoiler]The killer is\nJohn[/spoiler]\n[/li][/ol]"],
            'with a title'         => ["- [spoiler=The *end*]a\nb[/spoiler]", "[ul][li][spoiler=The *end*]a\nb[/spoiler]\n[/li][/ul]"],
            'like a list'          => ['- Winner: [spoiler]1. Ferrari[/spoiler]', "[ul][li]Winner: [spoiler]\n[ol][li]Ferrari\n[/li][/ol]\n[/spoiler]\n[/li][/ul]"],
            'a link with the word' => ["- [spoiler alert](https://a.org)\n- [spoiler]x[/spoiler]", "[ul][li][url=https://a.org]spoiler alert[/url]\n[/li][li][spoiler]x[/spoiler]\n[/li][/ul]"],
        ];
    }

    /**
     * The next line of a spoiler in a list closed the item, and with it the spoiler: the rest of its text was shown.
     */
    #[DataProvider('spoilers')]
    public function testASpoilerInAListStaysWhole(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMarkup::toBBCode($text, true, false));
    }

    /**
     * The stars of two cells of a BBCode table were the marks of italic text: both cells were empty.
     */
    public function testAMarkEndsInItsCell(): void
    {
        $this->assertSame('[table][tr][td]*[/td][td]*[/td][/tr][/table]', KunenaMarkup::toBBCode('[table][tr][td]*[/td][td]*[/td][/tr][/table]', true, false));
        $this->assertSame('[td]*new[/td][td][b]x[/b] Price*[/td]', KunenaMarkup::toBBCode('[td]*new[/td][td]**x** Price*[/td]', true, false));
    }

    /**
     * The values of a table stay in their column: with an empty first cell in the header, and with a "\|" in the text of a cell.
     */
    public function testTheCellsOfATable(): void
    {
        $this->assertSame(
            "[table][tr][th][/th][th]Jan[/th][th]Feb[/th][/tr]\n[tr][td]Tom[/td][td]1[/td][td]2[/td][/tr][/table]",
            KunenaMarkup::toBBCode("||Jan|Feb|\n|---|---|---|\n|Tom|1|2|", true, false),
        );
        $this->assertSame(
            "[table][tr][th]a | x[/th][th]b[/th][/tr]\n[tr][td][font=monospace]c|d[/font][/td][td]e[/td][/tr][/table]",
            KunenaMarkup::toBBCode("| a \\| x | b |\n|---|---|\n| `c\\|d` | e |", true, false),
        );
    }

    /**
     * A link with brackets in its address lost the address (HTML) or was shown with its marks (Markdown).
     */
    public function testALinkWithBracketsInItsAddress(): void
    {
        $this->assertSame('[url=https://e.example/a%5B1%5D]t[/url]', KunenaMarkup::toBBCode('<a href="https://e.example/a[1]">t</a>', false, true));
        $this->assertSame('[url=https://e.example/?f%5B%5D=1]t[/url]', KunenaMarkup::toBBCode('[t](https://e.example/?f[]=1)', true, false));
        $this->assertSame('[url=https://e.example/Guns_N%27_Roses]t[/url]', KunenaMarkup::toBBCode("[t](https://e.example/Guns_N'_Roses)", true, false));
        $this->assertNull(KunenaMarkup::safeUrl('javascript:a[1]'));
        $this->assertNull(KunenaMarkup::safeUrl("https://e'x.example/"));
    }

    /**
     * A quote inside an item of a list, a heading or a cell stays in it: its end got a line of its own, and the rest of the item was text.
     */
    public function testAQuoteInOneLineOfAListOrATable(): void
    {
        $this->assertSame(
            "[ol][li][quote]one[/quote] a\n[/li][li][quote]two[/quote] b\n[/li][/ol]",
            KunenaMarkup::toBBCode("1. [quote]one[/quote] a\n2. [quote]two[/quote] b", true, false),
        );
        $this->assertStringContainsString('[quote]x[/quote][/td][td]y', KunenaMarkup::toBBCode("|a|b|\n|---|---|\n| [quote]x[/quote] | y |", true, false));
    }

    /**
     * An address in code or in a table took the closing mark along (the text behind it was the code, the cells were one), and an address between
     * brackets or without https:// was read as bold text at its "__main__".
     */
    public function testAnAddressInCodeInATableAndBetweenBrackets(): void
    {
        $cases = [
            'Run `git clone https://e.example/x.git` then `make`' => 'Run [font=monospace]git clone https://e.example/x.git[/font] then [font=monospace]make[/font]',
            '`https://e.example/x`'                                => '[font=monospace]https://e.example/x[/font]',
            "|a|b|\n|---|---|\n|see https://c.example/x|d|"        => "[table][tr][th]a[/th][th]b[/th][/tr]\n[tr][td]see https://c.example/x[/td][td]d[/td][/tr][/table]",
            '(https://e.example/__main__.html)'                    => '(https://e.example/__main__.html)',
            'www.e.example/__main__.html'                          => 'www.e.example/__main__.html',
            '[text](https://e.example/__main__.html)'              => '[url=https://e.example/__main__.html]text[/url]',
        ];

        foreach ($cases as $text => $bbcode) {
            $this->assertSame($bbcode, KunenaMarkup::toBBCode($text, true, false));
        }
    }

    /**
     * The search for plain addresses went on inside the address of a link, and found "www." or a second https:// there: the link was text.
     */
    public function testALinkToAnAddressWithAnotherOneInIt(): void
    {
        $cases = [
            '[J](https://www.e.example)'                          => '[url=https://www.e.example]J[/url]',
            '- [J](https://www.e.example/a_b_c) and _x_'          => "[ul][li][url=https://www.e.example/a_b_c]J[/url] and [i]x[/i]\n[/li][/ul]",
            '[J](https://www.e.example "t")'                      => '[url=https://www.e.example]J[/url]',
            '[J](https://a.example/web/https://b.example/_c_)'    => '[url=https://a.example/web/https://b.example/_c_]J[/url]',
            '<https://www.e.example/x>'                           => '[url]https://www.e.example/x[/url]',
            '(www.e.example/__x__) **https://www.e.example**'     => '(www.e.example/__x__) [b]https://www.e.example[/b]',
        ];

        foreach ($cases as $text => $bbcode) {
            $this->assertSame($bbcode, KunenaMarkup::toBBCode($text, true, false));
        }

        $this->assertStringContainsString('https://www.e.example/p.png[/img]', KunenaMarkup::toBBCode('![x](https://www.e.example/p.png)', true, false));
    }

    /**
     * In code a backslash is text: a regular expression and a path of Windows lost theirs.
     */
    public function testCodeInALineKeepsItsBackslashes(): void
    {
        foreach (['`\d+\.\d+`' => '\d+\.\d+', '`C:\_tmp\*`' => 'C:\_tmp\*'] as $text => $code) {
            $this->assertSame("a [font=monospace]{$code}[/font] b", KunenaMarkup::toBBCode("a $text b", true, false));
        }

        $this->assertSame('`no code` \*', KunenaMarkup::toBBCode('\\`no code\\` \\\\\\*', true, false));
    }

    /**
     * An underscore inside a word is no mark, in every alphabet: the names of files with other letters than a to z lost theirs.
     */
    public function testAnUnderscoreInAWordOfAnotherAlphabetStays(): void
    {
        foreach (['мой_новый_файл', 'café_été_écrit', 'я__мы__они', 'my_new_file'] as $text) {
            $this->assertSame($text, KunenaMarkup::toBBCode($text, true, false));
        }

        $this->assertSame('[i]новый файл[/i], [b]да[/b] “[i]x[/i]”', KunenaMarkup::toBBCode('_новый файл_, __да__ “_x_”', true, false));
    }

    /**
     * A hidden block over several items of a list, or lines of a quote, is closed where its own end tag is: the end of the item or the
     * quote came first, and the rest of the block was shown to everyone.
     */
    public function testAHiddenBlockKeepsItsEnd(): void
    {
        foreach (['hide', 'hidetext', 'confidential', 'private'] as $tag) {
            $this->assertSame(
                "[ul][li][$tag]a\n[ul][li]b\n[/li][/ul]\n[/$tag]\n[/li][li]c\n[/li][/ul]",
                KunenaMarkup::toBBCode("- [$tag]a\n- b[/$tag]\n- c", true, false),
            );
            $this->assertStringContainsString("[/$tag]\nc[/quote]", KunenaMarkup::toBBCode("> [$tag]a\n> b[/$tag]\n> c\nd", true, false));
        }
    }

    /**
     * A whole hidden block between two backticks stays hidden, also over several lines: as code its text was shown to everyone.
     */
    public function testAHiddenBlockBetweenBackticksStaysHidden(): void
    {
        foreach (['hide', 'hidetext', 'confidential', 'private'] as $tag) {
            $this->assertSame("Key: [font=monospace][$tag]ABC[/$tag][/font]", KunenaMarkup::toBBCode("Key: `[$tag]ABC[/$tag]`", true, false));
            $this->assertSame("Key: [font=monospace][$tag]ABC[/$tag][/font]", KunenaMarkup::toBBCode("Key: <code>[$tag]ABC[/$tag]</code>", false, true));
            $this->assertStringNotContainsString('[icode]', KunenaMarkup::toBBCode("Text `[$tag]\nsecret\n[/$tag]` end", true, false));
        }
    }

    /**
     * The ">" of the lines of a hidden block in a quote are the marks of that quote.
     */
    public function testAHiddenBlockInAQuoteHasNoQuoteOfItsOwn(): void
    {
        foreach (
            [
                "> [hide]a\n> b[/hide]\n> c"              => "[quote][hide]a\nb[/hide]\nc[/quote]",
                "> [hide]\n> secret\n> [/hide]"          => "[quote][hide]\nsecret\n[/hide][/quote]",
                ">> [hide]a\n>> b[/hide]"                => "[quote][quote][hide]a\nb[/hide][/quote][/quote]",
                "> [hide]a\n>> b\n> c[/hide]"            => "[quote][hide]a\n[quote]b[/quote]\nc[/hide][/quote]",
                '> ' . str_repeat('long ', 60) . "[hide]a\n> b[/hide]" => '[quote]' . str_repeat('long ', 60) . "[hide]a\nb[/hide][/quote]",
                "[hide]a\n> b[/hide]"                    => "[hide]a\n[quote]b[/quote][/hide]",
            ] as $text => $code
        ) {
            $this->assertSame($code, KunenaMarkup::toBBCode($text, true, false), $text);
        }
    }

    /**
     * The brackets in the code of a line are text: `[hide]` hid the rest of the post, and `$row[0]` could lose its brackets.
     */
    public function testATagInTheCodeOfALineIsText(): void
    {
        $this->assertSame('Use [icode][hide][/icode] here', KunenaMarkup::toBBCode('Use `[hide]` here', true, false));
        $this->assertSame('Use [icode]$row[0][/icode] here', KunenaMarkup::toBBCode('Use <code>$row[0]</code> here', false, true));
        $this->assertSame('[icode][ /icode][/icode]', KunenaMarkup::toBBCode('`[/icode]`', true, false));
    }
}
