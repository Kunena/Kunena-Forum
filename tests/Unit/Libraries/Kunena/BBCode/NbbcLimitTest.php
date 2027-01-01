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

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use Nbbc\BBCodeLexer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The limit of the length of the parser Nbbc, which makes the excerpts of the posts (the tooltips of the links, the description
 * of a topic): a text which starts with a tag or a space was never cut (the guess of its length counted only the text before the
 * first tag), and a text without a space where it could be cut became "..." only (a post in Chinese, a long address).
 */
final class NbbcLimitTest extends UnitTestCase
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

    private static function plain(string $text, int $limit): string
    {
        $parser = new BBCode();
        $parser->SetPlainMode(true);
        $parser->SetDetectURLs(false);
        $parser->SetEnableSmileys(false);
        $parser->SetLimit($limit);

        return (string) $parser->Parse($text);
    }

    public static function guesses(): array
    {
        return [
            'text only'              => ['one two three', 13],
            'a tag first'            => ['[b]bold[/b] one two three', 18],
            'a space first'          => ["\none two three", 14],
            'tags are not counted'   => ['a [i]b[/i] c', 5],
        ];
    }

    #[DataProvider('guesses')]
    public function testTheGuessCountsTheWholeText(string $text, int $length): void
    {
        $this->assertSame($length, (new BBCodeLexer($text))->guessTextLength());
    }

    public static function longTexts(): array
    {
        $words = 'one two three four five six seven eight nine ten eleven twelve';

        return [
            'text only'     => [$words],
            'a tag first'   => ['[b]bold[/b] ' . $words],
            'a space first' => [' ' . $words],
            'a line first'  => ["\n" . $words],
        ];
    }

    #[DataProvider('longTexts')]
    public function testALongTextIsCut(string $text): void
    {
        // The plain mode keeps <b> (stripBBCode() takes the tags out afterwards).
        $excerpt = strip_tags(self::plain($text, 20));

        $this->assertStringEndsWith('...', $excerpt);
        $this->assertLessThanOrEqual(23, \strlen($excerpt), $excerpt);
    }

    public function testATextWithoutASpaceIsCutAtTheLimit(): void
    {
        $text    = str_repeat('这是一个很长的中文消息没有空格', 10);
        $excerpt = self::plain($text, 100);

        $this->assertSame(mb_substr($text, 0, 100) . '...', $excerpt);
        $this->assertTrue(mb_check_encoding($excerpt, 'UTF-8'));
    }

    public function testALongWordIsCutAtTheLimit(): void
    {
        $this->assertSame('Supercalifragilistic...', self::plain('Supercalifragilisticexpialidocious and more words after it', 20));
    }

    public function testATextIsStillCutAtASpace(): void
    {
        $this->assertSame('one two three four...', self::plain('one two three four five six seven eight nine ten eleven twelve', 20));
    }

    /**
     * A [code] block longer than the limit: the search for its [/code] stopped at the limit and left $end_tag_params
     * undefined (a warning on the page of the topic, where the description is an excerpt of the post).
     */
    public function testACodeBlockLongerThanTheLimitIsCutWithoutAWarning(): void
    {
        $parser = new BBCode();
        $parser->SetLimit(20);
        $html = (string) $parser->Parse('[code]' . str_repeat('echo "x"; ', 20) . '[/code] after');

        $this->assertStringContainsString('echo', $html);
        $this->assertStringNotContainsString('after', $html);
        $this->assertStringNotContainsString('[/code]', $html, 'Nothing of the block is behind it.');
        $this->assertSame(1, substr_count($html, '...'));
    }

    /**
     * An image whose address does not fit is left out: half its address was a link to nothing.
     */
    /**
     * The last piece of a code which is cut got emoticons and links (the results of the search).
     */
    public function testTheEndOfACodeWhichIsCutIsCode(): void
    {
        $parser = new BBCode();
        $parser->SetDetectURLs(true);
        $parser->SetLimit(60);

        $html = (string) $parser->Parse('[code]see http://e.example/a/b and a lot more of this long line which goes on and on[/code]');

        $this->assertStringContainsString('see http://e.example/a/b and', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    public function testAnImageWhichDoesNotFitIsLeftOut(): void
    {
        // A tag whose text is not read, as the media tags of Kunena.
        $parser = new BBCode();
        $parser->addRule('pic', [
            'mode'     => BBCode::BBCODE_MODE_SIMPLE, 'simple_start' => '<img src="', 'simple_end' => '">', 'class' => 'block',
            'allow_in' => ['listitem', 'block', 'columns'], 'content' => BBCode::BBCODE_VERBATIM,
        ]);
        $parser->SetDetectURLs(false);
        $parser->SetLimit(30);

        $this->assertSame('Hello...', $parser->Parse('Hello [pic]https://example.org/abc/def/ghi/jkl/a.png[/pic] and more'));
        $this->assertStringContainsString('<img src="a.png">', $parser->Parse('Hello [pic]a.png[/pic] and more words than the limit allows'));
    }

    /**
     * The limit is a number of characters, as the check of a signature when it is saved counts: a text in Cyrillic, two bytes a character, was
     * cut at half of it.
     */
    #[TestWith(['слово ', 'word1 '])]
    #[TestWith(['[b]слово[/b] ', '[b]word1[/b] '])]
    #[TestWith(['文字文字文文', 'abcdefabcdef'], 'without a space')]
    public function testTheLimitCountsCharacters(string $word, string $latin): void
    {
        $this->assertStringEndsNotWith('...', self::plain(str_repeat($word, 40), 250));

        $length = static fn (string $text): int => mb_strlen(self::plain(str_repeat($text, 40), 60));

        $this->assertEqualsWithDelta($length($latin), $length($word), 5);
    }
    /**
     * An address which is typed without a tag and does not fit: the first half of it was a link to a page which is not there.
     */
    public function testAnAddressWhichIsCutIsNoLink(): void
    {
        $parser = new BBCode();
        $parser->SetDetectURLs(true);
        $parser->SetEnableSmileys(false);
        $parser->SetLimit(40);

        $cut = $parser->Parse("Read this:\nhttps://example.org/docs/manuals/installation-guide.html and ask your question here, please.");
        $this->assertStringContainsString('https://example.org/docs', $cut);
        $this->assertStringNotContainsString('<a ', $cut);
        $this->assertStringContainsString('<a ', $parser->Parse("Read this:\nhttps://example.org/docs and ask your question here, please, all of you."));

        // Typed without http, and cut inside its domain: "example.community" was a link to example.com.
        $parser->SetLimit(11);
        $this->assertStringNotContainsString('<a ', $parser->Parse('example.community and ask your question here.'));
    }
}
