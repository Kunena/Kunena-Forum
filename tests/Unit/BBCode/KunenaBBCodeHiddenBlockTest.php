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

namespace Kunena\Tests\Unit\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The text between [hide], [confidential] or [private] and its end tag is hidden, whatever is around or in the block: a
 * bracket before it ([[hide]...), an item of a list, a cell of a table or a box which ends in it showed the text to everyone.
 */
class KunenaBBCodeHiddenBlockTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../';

    protected function setUp(): void
    {
        if (!\defined('_JEXEC')) {
            \define('_JEXEC', 1);
        }

        spl_autoload_register(static function ($class) {
            if (strpos($class, 'Nbbc\\') === 0) {
                $file = self::ROOT . 'src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php';

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', self::ROOT . 'src/libraries/kunena');
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once self::ROOT . 'src/libraries/kunena/src/BBCode/KunenaBBCode.php';
        }
    }

    /**
     * The text of a post as a subscription mail has it, which shows no hidden text to anyone.
     */
    private function mail(string $text): string
    {
        $parser = new class () extends BBCode {
            public string $context = 'subscription';

            public ?object $parent = null;

            public int $autoLink_disable = 0;
        };
        $library = (new ReflectionClass(KunenaBBCodeLibrary::class))->newInstanceWithoutConstructor();
        $parser->SetDetectURLs(false);
        $parser->SetEnableSmileys(false);
        $parser->ClearRules();

        foreach ($library->default_tag_rules as $name => $rule) {
            // The code needs the template of the site.
            if ($name === 'code') {
                $rule = ['mode' => BBCode::BBCODE_MODE_SIMPLE] + $rule;
            } elseif (\in_array($name, ['hide', 'confidential', 'private'], true)) {
                $rule['mode']   = BBCode::BBCODE_MODE_CALLBACK;
                $rule['method'] = [$library, $rule['method']];
            }

            $parser->AddRule($name, $rule);
        }

        return (string) $parser->Parse($text);
    }

    public static function hiddenBlocks(): array
    {
        $texts = [
            'double brackets'         => 'Open [[%1$s]SECRET pw[/%1$s]] end',
            'a tag in brackets first' => 'Open [[b]Note[/b]: [%1$s]SECRET[/%1$s]] end',
            'in quotation marks'      => 'Open [see "[%1$s]SECRET[/%1$s]"] end',
            'a comment'               => "Open ['[%1\$s]SECRET[/%1\$s] end",
            'capitals'                => 'Open [[%2$s]SECRET[/%2$s]] end',
            'items of a list'         => "[list]\n[*]Open [%1\$s]a\n[*]SECRET\n[*]SECRET[/%1\$s]\n[/list] end",
            'the end of a list'       => "[ul][li]Open [%1\$s]a[/li][li]SECRET[/%1\$s][/li][/ul] end",
            'cells of a table'        => '[table][tr][td]Open [%1$s]a[/td][td]SECRET[/%1$s][/td][/tr][/table] end',
            'the end of a box'        => '[center]Open [%1$s]a[/center]SECRET[/%1$s] end',
            'a tag of code in it'     => "[list][*]Open [%1\$s]a[*][code][%1\$s][/code]SECRET[/%1\$s][/list] end",
        ];
        $cases = [];

        foreach (['hide', 'confidential', 'private'] as $tag) {
            foreach ($texts as $name => $text) {
                $cases[$tag . ', ' . $name] = [\sprintf($text, $tag, strtoupper($tag))];
            }
        }

        return $cases;
    }

    /**
     * @dataProvider hiddenBlocks
     */
    #[DataProvider('hiddenBlocks')]
    public function testTheWholeBlockIsHidden(string $text): void
    {
        $html = $this->mail($text);

        $this->assertStringNotContainsString('SECRET', $html);
        $this->assertStringContainsString('Open', $html);
        $this->assertStringContainsString('end', $html);
    }

    /**
     * A block without an end tag ends with the quote or the list around it: the answer behind the quote is no hidden text.
     */
    public function testTheTextBehindAnOpenBlockIsShown(): void
    {
        foreach (['', ' and [hide]b[/hide]', ' and [code][/hide][/code]'] as $more) {
            $this->assertStringContainsString('ANSWER', $this->mail('[center][hide]a[/center] ANSWER' . $more));
        }
    }

    public function testALongListWithAHiddenBlockTakesNoLongTime(): void
    {
        $start = microtime(true);
        $this->mail('[list][*][hide]' . str_repeat('[*]a', 20000) . '[/hide][/list]');

        $this->assertLessThan(3, microtime(true) - $start);
    }
}
