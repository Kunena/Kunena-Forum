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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A new user who may not post links and images (newUsersPreventPostUrlImages) posts none: every [url], [img] and [email] in any case
 * and without a value, and every address with a scheme, are taken out of the post (and of the signature). Only [url=...] and
 * [img=...] in lower case went, and the pattern of the other addresses finds no IP address and no domain in other letters: these were
 * posted and shown as an image or a link.
 */
final class TopicNewUserLinksTest extends UnitTestCase
{
    private mixed $language;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
        $this->language    = Factory::$language;
        Factory::$language = $this->createStub(Language::class);
        Factory::$language->method('_')->willReturnArgument(0);
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            Factory::$language = $this->language;
        }

        parent::tearDown();
    }

    public static function links(): array
    {
        return [
            'an image of an IP address'     => ['[img]http://93.184.216.34/a[/img]'],
            'a link of an IP address'       => ['[url]http://93.184.216.34/x[/url]'],
            'an image of a Unicode domain'  => ['[img]https://пример.рф/pic[/img]'],
            'a link in upper case'          => ['[URL=http://8.8.8.8]x[/URL]'],
            'an address of a Unicode domain' => ['https://пример.рф/pic'],
        ];
    }

    #[DataProvider('links')]
    public function testTheLinkIsTakenOut(string $link): void
    {
        $controller = (new ReflectionClass(TopicController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(TopicController::class, 'app'))->setValue($controller, $this->createStub(CMSApplicationInterface::class));

        $text = (new ReflectionMethod(TopicController::class, 'removeLinksInMessage'))->invoke($controller, "Hello $link world");

        $this->assertStringNotContainsString('93.184', $text);
        $this->assertStringNotContainsString('8.8.8.8', $text);
        $this->assertStringNotContainsString('пример', $text);
        $this->assertStringContainsString('Hello', $text);
    }

    public static function slowTexts(): array
    {
        return [
            'links which are not closed'  => ['[url]', ''],
            'tags with a value'           => ['[url=', str_repeat(']', 5000)],
            'tags with one closing tag'   => ['[img]', '[/url]'],
            'one word'                    => ['a', ' .'],
            'words with dots'             => ['1.', ''],
        ];
    }

    /**
     * Each such tag (and each letter of a long word) read the rest of the text again.
     */
    #[DataProvider('slowTexts')]
    public function testALongTextTakesNoLongTime(string $piece, string $end): void
    {
        $controller = (new ReflectionClass(TopicController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(TopicController::class, 'app'))->setValue($controller, $this->createStub(CMSApplicationInterface::class));
        $start = microtime(true);

        (new ReflectionMethod(TopicController::class, 'removeLinksInMessage'))->invoke($controller, str_repeat($piece, intdiv(60000, \strlen($piece))) . $end);

        $this->assertLessThan(2, microtime(true) - $start);
    }

    /**
     * The tags go as with the expression which did it before.
     */
    public function testTheSameTagsAreTakenOut(): void
    {
        $random = new Randomizer(new Mt19937(4));
        $pieces = ['[url]', '[url=x]', '[url=', '[URL', '[/url]', '[/URL ]', '[img]', '[/img]', '[email]', '[/email]', '[/url', '[urls]', ']', '[', 'x', "\n", 'é'];

        for ($i = 0; $i < 20000; $i++) {
            $text = '';

            for ($length = $random->getInt(2, 14); $length > 0; $length--) {
                $text .= $pieces[$random->getInt(0, \count($pieces) - 1)];
            }

            $expected = preg_replace('/\[(url|img|email)\b[^\]]*\].*?\[\/\1\s*\]/isu', '', $text);

            $this->assertSame($expected, self::invoke(TopicController::class, 'removeLinkTags', $text), $text);
        }
    }

    /**
     * The signature has the same patterns (its save needs a whole site: its code is read).
     */
    public function testTheSignatureTakesTheSameLinksOut(): void
    {
        $source = Files::read('src/site/src/Controllers/UserController.php');

        $this->assertStringContainsString("\$signature = preg_replace('/\\[(url|img|email)\\b[^\\]]*\\].*?\\[\\/\\1\\s*\\]/isu', '', \$signature);", $source);
        $this->assertStringContainsString("\$signature = preg_replace('#(?:https?|ftp)://(?:(?!\\[/?[a-z]+(?:\\](?!=)|[=\\s]))\\S)*+#iu', '', \$signature);", $source);
    }

    public static function ordinaryTexts(): array
    {
        return [
            'dots'                    => ['Thanks... that solved it for me', 'Thanks... that solved it for me', false],
            'an abbreviation'         => ['I use some tools, e.g. the backup and it stops', 'I use some tools, e.g. the backup and it stops', false],
            'a number'                => ['Version 8.0.1 is out.Now', 'Version 8.0.1 is ', true],
            'the text behind a link'  => ['See www.example.org/a?b=c#d for more', 'See  for more', true],
            'a link behind dots'      => ['Look here...spam.com/x now', 'Look here... now', true],
            'dots without a space'    => ['Thanks...that solved it', 'Thanks...that solved it', false],
            'the tag behind a link'   => ['[confidential]see https://a.example/x[/confidential] For all', '[confidential]see [/confidential] For all', true],
            'tags of a link'          => ['[b]https://a.example/x[/b][i]kept[/i] rest', '[b][/b][i]kept[/i] rest', true],
            'a tag after a link'      => ['https://a.example/x[confidential]a secret[/confidential]', '[confidential]a secret[/confidential]', true],
            'brackets in a link'      => ['See https://a.example/?filter[name]=x&b[]=1 now', 'See  now', true],
            'a tag in a link'         => ['https://[b]a.example/x[/b] now', '[b][/b] now', true],
            'a tag and no scheme'     => ['[quote]see www.example.org/x[/quote] My answer', '[quote]see [/quote] My answer', true],
            'a long name of a domain' => ['See spam.photography now', 'See  now', true],
        ];
    }

    /**
     * The pattern of the addresses without a scheme took dots for an address, and all the words behind it: "Thanks... that solved it for
     * me" was refused as an empty post. The user was told that links were removed for each post, also for one without any.
     */
    #[DataProvider('ordinaryTexts')]
    public function testOrdinaryTextStays(string $text, string $expected, bool $told): void
    {
        $application = $this->createMock(CMSApplicationInterface::class);
        $application->expects($told ? $this->once() : $this->never())->method('enqueueMessage');
        $controller = (new ReflectionClass(TopicController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(TopicController::class, 'app'))->setValue($controller, $application);

        $this->assertSame($expected, (new ReflectionMethod(TopicController::class, 'removeLinksInMessage'))->invoke($controller, $text));
    }
}
