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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaMarkup;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Markdown and html in a message are converted to BBCode before the message is parsed.
 */
class KunenaMarkupTest extends UnitTestCase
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
                true
            )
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
}
