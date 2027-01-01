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

namespace Kunena\Tests\Unit\Libraries\Kunena\Html;

use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The text for some readers only ([confidential], [hide]) is taken out of the texts which everybody sees (the description of
 * the page, the tooltips, the feeds, the index of the search), like the parser hides it on the page.
 */
final class KunenaParserRemoveBlocksTest extends UnitTestCase
{
    public static function texts(): array
    {
        return [
            'a block'                         => ['open [confidential]secret[/confidential] end', 'open  end'],
            'the name in capitals'            => ['open [CONFIDENTIAL]secret[/Confidential] end', 'open  end'],
            'a block in a block'              => ['open [confidential]a[confidential]b[/confidential]secret[/confidential] end', 'open  end'],
            'three levels'                    => ['[hide]a[hide]b[hide]c[/hide]d[/hide]secret[/hide]open', 'open'],
            'two tags in each other'          => ['[hide]a[confidential]b[/confidential]secret[/hide]open', 'open'],
            'over several lines'              => ["open [hide]line 1\nsecret[/hide] end", 'open  end'],
            'two blocks'                      => ['[hide]x[/hide] open [hide]secret[/hide]', ' open '],
            'a space in the closing tag'      => ['open [hide]secret[/hide ] end', 'open  end'],
            'another tag is kept'             => ['open [b]bold[/b] [hide]secret[/hide]', 'open [b]bold[/b] '],
            'a tag with a similar name stays' => ['open [hidden]text[/hidden]', 'open [hidden]text[/hidden]'],
            // A block which is still open is hidden by the parser to the end of the text: it went into the API and the feeds.
            'an unclosed block goes to the end' => ['open [hide]secret', 'open '],
            'an unclosed block around a block'  => ['[hide]a [hide]b[/hide] secret', ''],
            'two blocks crossed'                => ['open [hide][confidential]secret[/hide][/confidential]', 'open '],
            'a closing tag of another block'    => ['open [hide]a[/confidential]secret[/hide]', 'open '],
            // [hidetext] is [hide] (the button "Hide text" of SCEditor wrote it).
            '[hidetext] goes with [hide]' => ['open [hidetext]secret[/hidetext] end', 'open  end'],
            '[hidetext] in [hide]'        => ['[hide]a[hidetext]b[/hidetext]secret[/hide]open', 'open'],
            // An opening tag goes to its first ], with what is in it.
            'a value in the opening tag'         => ['open [hide=x]secret[/hide] end', 'open  end'],
            'words in the opening tag'           => ['open [hide x]secret[/hide] end', 'open  end'],
            'another tag in the opening tag'     => ['open [hide="[b]"]secret[/hide] end', 'open  end'],
            'a tag of the list in the opening'   => ['open [hide="[confidential]"]secret[/hide] end', 'open  end'],
            'a closing tag in the opening tag'   => ['open [hide="[/hide]"]secret[/hide] end', 'open  end'],
            'an opening tag without its bracket' => ['open [hide=x', 'open [hide=x'],
            'blocks in a block and after it'     => ['a[hide]b[hide]c[/hide]d[hide]e[/hide]f[/hide]g[hide]h[/hide]i', 'agi'],
            'no whole tag in a block'            => ['open [hide]a[hide-x]secret[/hide] end', 'open '],
            'a closing tag alone'                => ['open [/hide] text [hide]secret[/hide] end', 'open [/hide] text  end'],
            'blocks in a block left open'        => ['open [hide]a[hide]b[/hide]c[confidential]d[/confidential]secret', 'open '],
            'letters of more bytes'              => ['café [hide]é€[/hide] € [confidential]€[/confidential]é', 'café  € é'],
            'a text which is not UTF-8'          => ['open ' . \chr(0xE9) . ' [hide]secret[/hide] end', ''],
            // An opening tag without a ] is text, the block behind it goes.
            'a block behind an unfinished tag' => [
                'Use [hide = on. [confidential]secret[/confidential] The public answer is 42',
                'Use [hide = on.  The public answer is 42',
            ],
            'a private block behind an unfinished tag' => [
                'Use [hide and [private]secret[/private] public text',
                'Use [hide and  public text',
                ['confidential', 'hide', 'private'],
            ],
            'two blocks behind an unfinished tag' => [
                'Use [hide = on. [confidential]secret[/confidential] and [hide]secret[/hide] public',
                'Use [hide = on.  and  public',
            ],
            'an unfinished tag which ends behind a block' => ['open [hide = [confidential]a[/confidential] b] secret[/hide] end', 'open  end'],
            'a block in the second block behind it'       => ['open [hide=[confidential]a[/confidential] [hide]b[confidential]c[/confidential]d[/hide] end', 'open  end'],
            // A closing tag which is text for the parser closed the block, and the rest of the hidden text was given.
            'a closing tag in a block of code'        => ['open [hide]Use [code][/hide][/code] and secret[/hide] end', 'open  end'],
            'a block in a block of code'              => ['open [hide]Use [code][hide]..[/hide][/code] and secret[/hide] end', 'open  end'],
            'words which start with the name'         => ['open [hide]a [code][/hide][/code] [Hide: secret] b[/hide] end', 'open  end'],
            'a closing tag in double brackets'        => ['open [hide]See [[a[/hide]b]] secret[/hide] end', 'open  end'],
            'an escaped tag of Markdown'              => ['open [hide]a [code][/hide][/code] \\[hide\\] b [/hide] secret [/hide] end', 'open  end'],
            'a fenced block of Markdown'              => ["open [hide]Use\n```\n[/hide]\n```\nsecret[/hide] end", 'open  end'],
            'two blocks with such a closing tag'      => ['[hide]a [code][/hide][/code] [hide]b[/hide] secret[/hide] end', ' end'],
            'an example of the tags in public text'   => ['Use [code][hide]x[/hide][/code] here', 'Use [code][/code] here'],
            // What is left around a block can be a tag.
            'an opening tag around a block'           => ['open [hi[hide]x[/hide]de]y[/hide] end', 'open  end'],
            'a closing tag around a block'            => ['open [hide]y[/hi[hide]x[/hide]de] end', 'open  end'],
            'a closing tag with spaces around blocks' => ['open [hide]y[/hide [hide]x[/hide]  [hide]x[/hide] ] end', 'open  end'],
            'opening tags in each other'              => ['open [hi[hi[hide]x[/hide]de]y[/hide]de]z[/hide] end', 'open  end'],
            'another tag around a block'              => ['open [confidential]a[hide[hide]x[/hide]x]b[/confidential] end', 'open  end'],
        ];
    }

    public function testHidetextStaysWithoutHide(): void
    {
        $this->assertSame('a [hidetext]b[/hidetext] ', KunenaParser::removeBlocks('a [hidetext]b[/hidetext] [confidential]c[/confidential]', ['confidential']));
    }

    #[DataProvider('texts')]
    public function testTheBlocksAreTakenOut(string $text, string $expected, array $tags = ['confidential', 'hide']): void
    {
        $this->assertSame($expected, KunenaParser::removeBlocks($text, $tags));
    }

    public static function mediaTexts(): array
    {
        return [
            'a tag in a quote, a tag alone'    => ['a [quote="Bob [img]" post=1]old[quote]older[/quote][/quote] b [attachment] c [img]x.png[/img] d', 'a  b [attachment] c  d'],
            'a quote behind an unfinished img' => ['a [img=x [quote]old[/quote] new answer', 'a [img=x  new answer'],
            'a quote behind the word [code'    => ['Type [code = php. [quote]old[/quote] new answer', 'Type [code = php.  new answer'],
            'an image in an unfinished quote'  => ['[quote="Bob" post=12 [img]http://192.0.2.1/a.png[/img][/quote] new answer', '[quote="Bob" post=12 [/quote] new answer'],
            'a quote around a quote'           => ['[quo[quote]x[/quote]te]y[/quote] new answer', ' new answer'],
        ];
    }

    /**
     * The tags which an excerpt leaves out (stripBBCode()): such a tag which is still open does not hide the text after it.
     */
    #[DataProvider('mediaTexts')]
    public function testTheMediaOfAnExcerptAreTakenOut(string $text, string $expected): void
    {
        $tags = ['spoiler', 'code', 'attachment', 'article', 'video', 'img', 'quote', 'tweet', 'instagram', 'soundcloud', 'map', 'ebay'];

        $this->assertSame($expected, KunenaParser::removeBlocks($text, $tags));
    }

    /**
     * The blocks go as if an expression took out one level each time, also in a text which is no good BBCode.
     */
    public function testTheResultIsThatOfOneLevelEachTime(): void
    {
        $random = new Randomizer(new Mt19937(8));
        $pieces = [
            '[code]', '[code]', '[code=', '[CODE ', '[/code]', '[/code]', '[/code ]', '[/code', '[code', '[co', '[/co', 'de]', 'de', '[code]x[/code]',
            '[quote]', '[quote]', '[quote=', '[/quote]', '[/quote]', '[quote-]', '[quo', 'te]', '[quote]x[/quote]', '[b]', '[', ']', ' ', "\n", 'x', 'é',
        ];

        for ($i = 0; $i < 5000; $i++) {
            $text = '';

            for ($length = $random->getInt(3, 20); $length > 0; $length--) {
                $text .= $pieces[$random->getInt(0, \count($pieces) - 1)];
            }

            $expected = $text;

            do {
                $expected = preg_replace('/\[(code|quote)(?:[\s=][^\]]*)?\](?:(?!\[\/?(?:code|quote)\b).)*\[\/\1\s*\]/isu', '', $expected, -1, $count);
            } while ($count);

            $this->assertSame($expected, KunenaParser::removeBlocks($text, ['code', 'quote']), $text);
        }
    }

    public static function longTexts(): array
    {
        $many = 50000;

        return [
            'nested blocks'                        => ['open ' . str_repeat('[hide x]', $many) . 'a' . str_repeat('[/hide]', $many) . ' end', 'open  end'],
            'nested blocks of two tags'            => [str_repeat('[hide][confidential]', $many) . 'a' . str_repeat('[/confidential][/hide]', $many) . 'end', 'end'],
            'nested blocks, one is never closed'   => ['open ' . str_repeat('[hide]', $many + 1) . 'a' . str_repeat('[/hide]', $many) . ' end', 'open '],
            'blocks after each other'              => [str_repeat('a[hide]b[/hide]', $many), str_repeat('a', $many)],
            'a long block'                         => ['open [hide]' . str_repeat('secret ', $many) . '[/hide] end', 'open  end'],
            'opening tags without a bracket'       => [str_repeat('[hide=', $many * 2), str_repeat('[hide=', $many * 2)],
            'opening tags with one bracket'        => ['open ' . str_repeat('[hide=', $many * 2) . ']a[/hide] end', 'open  end'],
            'opening tags, another closing tag'    => ['open ' . str_repeat('[hide=', $many * 2) . ']a[/confidential] end', 'open '],
            'closing tags only'                    => [str_repeat('[/hide]', $many), str_repeat('[/hide]', $many)],
            'blocks behind unfinished tags'        => [str_repeat('[hide=[confidential]x[/confidential]', $many), str_repeat('[hide=', $many)],
            'unfinished tags, then the blocks'     => [str_repeat('[hide=', $many) . str_repeat('[confidential]x[/confidential]', $many), str_repeat('[hide=', $many)],
            'tags around blocks'                   => ['open ' . str_repeat('[hi', $many) . '[hide]x[/hide]' . str_repeat('de]y[/hide]', $many) . ' end', 'open  end'],
            'a closing tag with blocks and spaces' => ['open [hide]y[/hide' . str_repeat('   [hide]x[/hide]', $many) . '] end', 'open  end'],
        ];
    }

    /**
     * A post of thousands of nested tags, or of opening tags without a ], takes a time which grows with its length, not with the
     * square of it: the API and the lists of topics read the text again for each level. The limit is far above the time of one
     * pass (less than a second).
     */
    #[DataProvider('longTexts')]
    public function testALongTextOfTagsIsReadInOnePass(string $text, string $expected): void
    {
        $start  = microtime(true);
        $result = KunenaParser::removeBlocks($text, ['confidential', 'hide']);

        $this->assertLessThan(5, microtime(true) - $start);
        $this->assertTrue($expected === $result, 'The blocks are not taken out.');
    }

    public function testOnlyTheNamedTags(): void
    {
        $this->assertSame('a [hide]b[/hide] ', KunenaParser::removeBlocks('a [hide]b[/hide] [confidential]c[/confidential]', ['confidential']));
    }
    /**
     * The parser reads "hi\x01de" as "hide" (it drops the control characters): the page hid the text, the API and the feeds gave it.
     */
    public function testAControlCharacterInTheNameOfATagHidesNothingLess(): void
    {
        $this->assertSame('ab', KunenaParser::removeBlocks("a[hi\x01de]SECRET[/hide]b", ['hide']));
        $this->assertSame('ab', KunenaParser::removeBlocks("a[hide]SECRET[/\x02hide]b", ['hide']));
        $this->assertSame("a\tb\nc", KunenaParser::removeBlocks("a\tb\nc", ['hide']));
    }
}
