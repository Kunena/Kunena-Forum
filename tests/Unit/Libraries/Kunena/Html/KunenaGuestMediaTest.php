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

namespace Kunena\Tests\Unit\Libraries\Kunena\Html;

use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Api\KunenaApi;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageQuotes;
use Kunena\Forum\Libraries\Html\KunenaGuestMedia;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The images and the files which are hidden from the guests are not in the stored text which a guest gets (the REST API, the feeds
 * without HTML, the edit history, a quote): it had their addresses and names, although the page hides them.
 */
class KunenaGuestMediaTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        class_exists(KunenaBBCode::class);

        foreach ([[KunenaConfig::class, 'instance'], [KunenaAttachmentHelper::class, '_instances'], [Uri::class, 'root']] as [$class, $name]) {
            $property      = new ReflectionProperty($class, $name);
            $this->saved[] = [$property, $property->getValue()];
        }

        (new ReflectionProperty(Uri::class, 'root'))->setValue(null, ['prefix' => 'https://forum.test', 'path' => '']);
        (new ReflectionProperty(KunenaAttachmentHelper::class, '_instances'))->setValue(null, [
            5 => self::bare(KunenaAttachment::class, ['id' => 5, '_exists' => true, 'filetype' => 'image/png']),
            6 => self::bare(KunenaAttachment::class, ['id' => 6, '_exists' => true, 'filetype' => 'application/pdf']),
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as [$property, $value]) {
            $property->setValue(null, $value);
        }
    }

    private static function config(int $images, int $files, int $markdown = 0, int $html = 0): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => [
            'showImgForGuest' => $images, 'showFileForGuest' => $files, 'enableMarkdown' => $markdown, 'enableHtml' => $html,
        ]]));
    }

    public static function hidden(): array
    {
        return [
            'an image'                                   => ['a [img]https://h.example/secret.png[/img] b', 'a  b'],
            'an image with values'                       => ['a [IMG size=100 alt="x]y"]https://h.example/secret.png[/Img] b', 'a  b'],
            'a legacy file'                              => ['a [file name=secret.zip size=3]secret.zip[/file] b', 'a  b'],
            'an attachment'                              => ['a [attachment=6]secret.pdf[/attachment] b', 'a  b'],
            'an attachment without a number'             => ['a [attachment]secret.pdf[/attachment] b', 'a  b'],
            'two images'                                 => ['[img]secret[/img] a [img]secret[/img]', ' a '],
            'an opening tag in place of the closing'     => ['a [img]https://h.example/secret.png[img] b', 'a  b'],
            'a closing tag alone'                        => ['a https://h.example/secret.png[/img] b', 'a  b'],
            'a bracket in the address'                   => ['a [img]https://h.example/[IMG-secret].jpg[/img] b', 'a  b'],
            'the first tag is not closed'                => ['a [file]https://h.example/secret.pdf [file]https://h.example/secret.pdf[/file] b', 'a  b'],
            'the closing tag in the opening tag'         => ['a [img alt="[/img]"]https://h.example/secret.png[/img] b', null],
            'a control character in the name'            => ["a [i\x01mg]https://h.example/secret.png[/img] b", 'a  b'],
            'before an emoticon'                         => ['a [img]https://h.example/secret.jpg[img]/media/kunena/emoticons/1.png[/img] b', null],
            'the address of another site as an emoticon' => ['a [img]https://h.example/secret/media/kunena/emoticons/none.png[/img] b', 'a  b'],
            'in another block'                           => ['[ebay]123[ebay] [img]https://h.example/secret.jpg[/img] [ebay]456[/ebay]', null],
            'in a block of code'                         => ['a [code]x [img]https://h.example/secret.png[/img] y[/code] b', 'a [code]x  y[/code] b'],
            'a text which is not UTF-8'                  => ["a [img]secret[/img] \xE9", ''],
        ];
    }

    #[DataProvider('hidden')]
    public function testTheAddressesAndNamesAreTakenOut(string $text, ?string $expected): void
    {
        self::config(0, 0);
        $result = KunenaGuestMedia::remove($text);

        $this->assertStringNotContainsString('secret', $result);

        if ($expected !== null) {
            $this->assertSame($expected, $result);
        }
    }

    public static function markup(): array
    {
        return [
            'Markdown'                      => ['a ![text](https://h.example/secret.png) b', 'a  b'],
            'Markdown with a title'         => ['a ![text](<https://h.example/secret.png> "title") b', 'a  b'],
            'Markdown without a text'       => ['a ![](/secret.png) b', 'a  b'],
            'Markdown with code in it'      => ['a ![`a[0]` explained](https://h.example/secret.png) b', 'a  b'],
            'Markdown with "](" in code'    => ['a ![`x](y` z](https://h.example/secret.png) b', 'a  b'],
            'Markdown with an escape'       => ['a ![a\](b)](https://h.example/secret.png) b', 'a  b'],
            'an escaped tag'                => ['a \[img\]https://h.example/secret.png\[/img\] b', null],
            'HTML'                          => ["a <img alt='x'\n src=\"images/secret.png\"> b", 'a  b'],
            'HTML as entities'              => ['a &lt;img src=&quot;/secret.png&quot;&gt; b', 'a  b'],
            'HTML with a "!" before a word' => ['<b>Look!</b> <img src="images/secret.jpg">', '<b>Look!</b> '],
            'HTML beside an example'        => ['<code>&lt;img src="https://a.example/x.png"&gt;</code> <img src="//h.example/secret.jpg">', '<code></code> '],
        ];
    }

    #[DataProvider('markup')]
    public function testTheImagesOfMarkdownAndHtmlAreTakenOut(string $text, ?string $expected): void
    {
        self::config(0, 1, 1, 1);
        $result = KunenaGuestMedia::remove($text);

        $this->assertStringNotContainsString('secret', $result);

        if ($expected !== null) {
            $this->assertSame($expected, $result);
        }
    }

    public static function ordinary(): array
    {
        return [
            'plain text'              => ["Hello!\n\nSee [url=https://a.example/b]this[/url] and https://c.example/d.png"],
            'other tags'              => ['[b]bold[/b] [quote="A" post=1]old[/quote] [code=php]$a = $b[0];[/code] [filename] [image]'],
            'Markdown without images' => ['**bold** \*no mark\* [link](https://a.example) `code` and [hide](https://a.example)'],
            'HTML without images'     => ['<b>bold</b> <a href="https://a.example">link</a> 1 < 2 > 0'],
        ];
    }

    #[DataProvider('ordinary')]
    public function testATextWithoutMediaStaysAsItIs(string $text): void
    {
        self::config(0, 0, 1, 1);

        $this->assertSame($text, KunenaGuestMedia::remove($text));
    }

    public function testTheNameOfATagInABlockOfCodeTakesNoTextAfterTheBlock(): void
    {
        self::config(0, 0);

        $this->assertSame('[code]Use [/code] public text  end', KunenaGuestMedia::remove('[code]Use [img][/code] public text [img]secret[/img] end'));
    }

    public function testAnEmoticonStays(): void
    {
        self::config(0, 0);
        $folder  = JPATH_ROOT . '/media/kunena/emoticons';
        $files   = is_dir($folder) ? glob($folder . '/*.png') : [];

        if (!$files) {
            $this->markTestSkipped('No emoticons in this Joomla.');
        }

        $path = '/media/kunena/emoticons/' . basename($files[0]);

        $this->assertSame('a [img]' . $path . '[/img] b', KunenaGuestMedia::remove('a [img]https://old.example' . $path . '[/img] b'));
    }

    public function testOnlyTheKindWhichIsHiddenGoes(): void
    {
        $text = '[img]a.png[/img] [file]a.zip[/file] [attachment=5]a.png[/attachment] [attachment=6]a.pdf[/attachment] [attachment]b.jpg[/attachment]';

        self::config(1, 1);
        $this->assertSame($text, KunenaGuestMedia::remove($text));

        self::config(0, 1);
        $this->assertSame(' [file]a.zip[/file]  [attachment=6]a.pdf[/attachment] ', KunenaGuestMedia::remove($text));

        self::config(1, 0);
        $this->assertSame('[img]a.png[/img]  [attachment=5]a.png[/attachment]  [attachment]b.jpg[/attachment]', KunenaGuestMedia::remove($text));
    }

    public function testTheQuoteOfAGuest(): void
    {
        self::config(0, 0);

        $this->assertStringNotContainsString('secret', KunenaMessageQuotes::block(1, 2, 'A', 'a [img]https://h.example/secret.png[/img]', true));
        $this->assertStringContainsString('secret', KunenaMessageQuotes::block(1, 2, 'A', 'a [img]https://h.example/secret.png[/img]'));
    }

    /**
     * The other places need the application and the database of a site: their code is read.
     */
    public function testEveryPlaceWhichGivesAGuestTheStoredTextTakesThemOut(): void
    {
        $this->assertTrue(class_exists(KunenaApi::class));

        foreach ([
            'src/libraries/kunena/src/Api/KunenaApi.php',
            'src/site/src/Controller/Application/Category/Feed/CategoryDisplay.php',
            'src/site/src/Controller/Application/Topics/Feed/TopicsDisplay.php',
            'src/site/src/Controller/Topic/History/TopicHistoryDisplay.php',
            'src/site/src/View/Category/HtmlViewFeed.php',
        ] as $file) {
            $this->assertStringContainsString('KunenaGuestMedia::remove(', Files::read($file), $file);
        }
    }

    public static function longTexts(): array
    {
        return [
            'opening tags'          => ['[img]'],
            'closing tags'          => ['[/img]'],
            'tags without brackets' => ['[img '],
            'images'                => ['[img]a[/img]'],
            'Markdown'              => ['!['],
            'Markdown in lines'     => ['![`a'],
            'HTML'                  => ['<img '],
            'code'                  => ['[code]'],
            'one word'              => ['a'],
        ];
    }

    #[DataProvider('longTexts')]
    public function testALongTextTakesNoLongTime(string $piece): void
    {
        self::config(0, 0, 1, 1);
        $start = microtime(true);
        KunenaGuestMedia::remove(substr(str_repeat($piece, 65535), 0, 65500) . ' b[/img] c');

        $this->assertLessThan(2, microtime(true) - $start);
    }
}
