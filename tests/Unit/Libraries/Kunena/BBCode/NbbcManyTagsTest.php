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

use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * A post of the greatest length (KunenaMessage::MAX_LENGTH) which is made of tags that are never closed, or that are outside their
 * parent, is parsed in a short time. Each of them read the rest of the text (or all of it before) again: more than a minute for one
 * post, at every view and every read of the REST API.
 */
final class NbbcManyTagsTest extends UnitTestCase
{
    private static function parser(): BBCode
    {
        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        class_exists(KunenaBBCode::class);
        $parser = new BBCode();

        foreach ((new ReflectionClass(KunenaBBCodeLibrary::class))->getDefaultProperties()['default_tag_rules'] as $name => $rule) {
            $parser->addRule($name, $rule);
        }

        $parser->setPlainMode(true);
        $parser->setDetectURLs(false);
        $parser->setEnableSmileys(false);

        return $parser;
    }

    public static function pieces(): array
    {
        return [
            '[code]'                => ['[code]'],
            '[img]'                 => ['[img]'],
            'several verbatim tags' => ['[code][img][map][video]'],
            'items without a list'  => ['[*]'],
            'cells without a table' => ['[td]'],
            'comments'              => ['[!-- '],
        ];
    }

    #[DataProvider('pieces')]
    public function testManyTagsTakeNoLongTime(string $piece): void
    {
        $this->requireJoomla();
        $text  = str_repeat($piece, intdiv(65000, \strlen($piece)));
        $start = microtime(true);

        $this->assertSame(trim($text), trim(self::parser()->parse($text)));
        $this->assertLessThan(4, microtime(true) - $start);
    }

    public function testALongCommentWithoutItsEndIsText(): void
    {
        $this->requireJoomla();
        $text = '[!-- ' . str_repeat('a ', 30000) . 'b';

        $this->assertSame($text, self::parser()->parse($text));
    }

    public function testATagIsClosedAfterOneOfAnotherNameWhichIsNot(): void
    {
        $this->requireJoomla();
        $parser = self::parser();

        $this->assertStringContainsString('[b]x[/b]', $parser->parse('[terminal] a [code][b]x[/b][/code]'));
        // The next text begins again.
        $this->assertSame('[code] a', $parser->parse('[code] a'));
        $this->assertStringContainsString('[b]x[/b]', $parser->parse('[code][b]x[/b][/code]'));
    }
    /**
     * A box with a line break behind its start tag and a list in it which is not closed: the parser removed the start tag of the box with the
     * white space, and the text in front of the box was taken for it and lost.
     */
    public function testTheTextBeforeABoxWithAnOpenListIsKept(): void
    {
        $this->requireJoomla();

        $output = self::parser()->parse("[left]before[right]\n[list][*]inside[/right]after[/left]");

        foreach (['before', 'inside', 'after'] as $text) {
            $this->assertStringContainsString($text, $output);
        }
    }
}
