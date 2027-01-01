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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The users which are mentioned in a message with [mention userid=1]name[/mention].
 */
final class KunenaMessageMentionTest extends UnitTestCase
{
    public static function texts(): array
    {
        return [
            'no mention'              => ['Hello world', []],
            'empty text'              => ['', []],
            'one mention'             => ['Hi [mention userid=5]Anna[/mention]!', [5]],
            'two mentions'            => ['[mention userid=5]A[/mention] and [mention userid=12]B[/mention]', [5, 12]],
            'the same user twice'     => ['[mention userid=5]A[/mention] [mention userid=5]A[/mention]', [5]],
            'tag in capitals'         => ['[MENTION USERID=7]G[/MENTION]', [7]],
            'a name is not an id'     => ['[mention userid=abc]x[/mention]', []],
            'a missing id'            => ['[mention]x[/mention]', []],
            'a plain at sign'         => ['mail me @anna', []],
            'ids keep the text order' => ['[mention userid=9]I[/mention][mention userid=3]C[/mention]', [9, 3]],
        ];
    }

    #[DataProvider('texts')]
    public function testGetMentionedUserIds(string $text, array $expected): void
    {
        $this->assertSame($expected, KunenaMessage::getMentionedUserIds($text));
    }

    public function testTheIdsAreIntegers(): void
    {
        $ids = KunenaMessage::getMentionedUserIds('[mention userid=042]x[/mention]');

        $this->assertSame([42], $ids);
    }

    public static function mentionTexts(): array
    {
        return [
            'a quote in a quote'                 => ['a[quote="Bob"]b[QUOTE]c[/quote]d[/Quote]e', 'ae'],
            'a hidden block in code'             => ['a[code=php]b[hide]c[/hide]d[/code]e', 'ae'],
            'a block which is never closed'      => ['a[quote]b[hide]c', 'a[quote]b[hide]c'],
            'a closing tag alone'                => ['a[/quote]b[quote]c[/quote]d', 'a[/quote]bd'],
            'two blocks crossed'                 => ['a[hide]b[code]c[/hide]d[/code]e', 'ad[/code]e'],
            'a closing tag with a space is none' => ['a[quote]b[/quote ]c', 'a[quote]b[/quote ]c'],
            'a block behind an unfinished tag'   => ['a [quote = [hide]b[/hide] c', 'a [quote =  c'],
            'a similar tag stays'                => ['a[hidetext]b[/hidetext]c', 'a[hidetext]b[/hidetext]c'],
            'a tag around a block'               => ['a[quo[quote]b[/quote]te]c[/quote]d', 'ad'],
            'a text which is not UTF-8'          => ['a' . \chr(0xE9) . '[quote]' . \chr(0xE9) . '[/quote]b', 'a' . \chr(0xE9) . 'b'],
        ];
    }

    #[DataProvider('mentionTexts')]
    public function testMentionText(string $text, string $expected): void
    {
        $this->assertSame($expected, KunenaMessage::mentionText($text));
    }

    /**
     * The mentions of a post of thousands of nested tags are found in one pass: saving the post, and each request of the popups of
     * the mentioned user, read the text again for each level (25 seconds and more). One pass takes less than a second, on a busy server of GitHub once 5.7.
     */
    public function testTheMentionsOfALongTextOfNestedTags(): void
    {
        foreach (['quote=x' => 'quote', 'hide x' => 'hide', 'code' => 'code'] as $tag => $name) {
            $text  = '[mention userid=5]A[/mention]' . str_repeat('[' . $tag . ']', 50000) . '[mention userid=6]B[/mention]' . str_repeat('[/' . $name . ']', 50000) . ' end';
            $start = microtime(true);
            $left  = KunenaMessage::mentionText($text);

            $this->assertLessThan(15, microtime(true) - $start);
            $this->assertTrue($left === '[mention userid=5]A[/mention] end', 'The blocks are not taken out: ' . $tag);
        }
    }
}
