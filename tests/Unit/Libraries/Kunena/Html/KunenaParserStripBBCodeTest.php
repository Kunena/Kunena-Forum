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

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use stdClass;

/**
 * The plain text of a post (stripBBCode()), from which the tooltips of the links, the description of a topic, the feeds and the
 * search index are made: the text in [color] and [url] was taken out with its tags (a post in colour or which started with a
 * link had an empty tooltip and description), and the blocks which are left out were only found in lower case and not in a
 * block of the same tag (the text of [QUOTE] and [SPOILER] was shown, and the text after a quote in a quote).
 */
final class KunenaParserStripBBCodeTest extends UnitTestCase
{
    private const string HOST = 'https://forum.test';

    /**
     * The values of the properties which the test replaces, to put back afterwards (in the reverse order).
     */
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        // The parser is in the folder External of the library.
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        // Loading KunenaRoute (for the links) runs KunenaRoute::initialize(), which stops at once for the command line.
        if (!class_exists(KunenaRoute::class, false)) {
            $cli = $this->createStub(CMSApplicationInterface::class);
            $cli->method('isClient')->willReturn(true);
            $this->replace(KunenaConfig::class, 'instance', $this->bare(KunenaConfig::class));
            $this->replace(Factory::class, 'application', $cli);
            class_exists(KunenaRoute::class);
        }

        // The address of the request and of the site, an application without plugins, the configuration and the template:
        // what the parser needs without a site.
        $config = $this->bare(KunenaConfig::class, ['config' => [
            'boardTitle'          => 'The Board',
            'template'            => 'aurelia',
            'debug'               => 0,
            'fallbackEnglish'     => 0,
            'autoLink'            => 1,
            'enableMarkdown'      => 0,
            'enableHtml'          => 0,
            'trimLongUrls'        => 0,
            'smartLinking'        => 0,
            'linkPreview'         => 0,
            'linkPreviewMax'      => 0,
            'autoEmbedYoutube'    => 0,
            'autoEmbedSpotify'    => 0,
            'autoEmbedDeezer'     => 0,
            'autoEmbedSoundcloud' => 0,
            'autoEmbedInstagram'  => 0,
            'autoEmbedEbay'       => 0,
            'ownDomains'          => '',
        ]]);

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => 1]);
        $template->method('getTemplatePaths')->willReturn([Files::path('src/site/template/aurelia/layouts/bbcode/url')]);

        $this->replace(Uri::class, 'instances', ['SERVER' => new Uri(self::HOST . '/forum/topic?x=1')]);
        $this->replace(Uri::class, 'root', ['prefix' => self::HOST, 'path' => '']);
        $this->replace(Uri::class, 'base', ['prefix' => self::HOST, 'path' => '']);
        $this->replace(PluginHelper::class, 'plugins', []);
        $this->replace(KunenaConfig::class, 'instance', $config);
        $this->replace(KunenaTemplate::class, '_instances', ['aurelia' => $template]);

        $language    = $this->createStub(Language::class);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $application->method('getLanguage')->willReturn($language);
        $application->method('getInput')->willReturn(new Input([]));
        $application->method('isClient')->willReturn(false);
        $this->replace(Factory::class, 'application', $application);
        $this->replace(Factory::class, 'language', $language);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->saved) as [$property, $object, $value]) {
            $property->setValue($object, $value);
        }

        $this->saved = [];
    }

    private function replace(string|object $target, string $name, mixed $value): void
    {
        $property      = new ReflectionProperty($target, $name);
        $object        = \is_object($target) ? $target : null;
        $this->saved[] = [$property, $object, $property->getValue($object)];
        $property->setValue($object, $value);
    }

    /**
     * Give the shared parser the emoticons of a forum, read from the database as for a page. tearDown() takes them away again.
     */
    private function loadEmoticons(): void
    {
        $parser = KunenaBBCode::getInstance((new ReflectionProperty(KunenaParser::class, 'relative'))->getValue());

        $database = new class () extends EmptyDatabase {
            public function loadObjectList($key = '', $class = stdClass::class): array
            {
                return array_map(
                    static fn (string $code): stdClass => (object) ['code' => $code, 'location' => 'emoticon.png'],
                    [':)', ':D', ':rolleyes:', ':neutral:'],
                );
            }
        };
        $container = new Container();
        $container->share(DatabaseInterface::class, $database);
        $container->alias('DatabaseDriver', DatabaseInterface::class);
        $this->replace(Factory::class, 'container', $container);

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => 0]);
        $template->method('getSmileyPath')->willReturn('media/kunena/emoticons/emoticon.png');
        $this->replace(KunenaTemplate::class, '_instances', ['aurelia' => $template]);

        $library = new KunenaBBCodeLibrary();
        $this->replace($parser, 'defaults', $library);
        $this->replace($parser, 'smileys', $library->default_smileys);
        $this->replace($parser, 'smiley_regex', false);
        // The parser was made with the emoticons turned off.
        $this->replace($parser, 'enable_smileys', true);
    }

    /**
     * The BBCode of a post, its plain text.
     */
    public static function posts(): array
    {
        return [
            // The text which is shown on the page stays.
            'a word in colour'        => ['Hello [color=red]important[/color] world', 'Hello important world'],
            'a post in colour'        => ['[color=#ff0000]Everything in red[/color]', 'Everything in red'],
            'the text of a link'      => ['See [url=https://x.test/doc]the manual[/url] please', 'See the manual please'],
            'a post which is a link'  => ['[url=https://x.test/doc]Read this first[/url]', 'Read this first'],
            'a link without a text'   => ['See [url]https://x.test/doc[/url] please', 'See https://x.test/doc please'],
            'formatting'              => ['[b]bold[/b] and [size=5]big[/size]', 'bold and big'],
            // The blocks which are left out, in any case and in a block of the same tag.
            'a quote'                 => ['[quote="Bob" post=12]old[/quote] new answer', 'new answer'],
            'a quote in capitals'     => ['[QUOTE]old[/QUOTE] new answer', 'new answer'],
            'a quote in a quote'      => ['[quote][quote]oldest[/quote]older[/quote] new answer', 'new answer'],
            'a spoiler in capitals'   => ['Open [SPOILER]the ending[/SPOILER] text', 'Open text'],
            'a spoiler in a spoiler'  => ['[spoiler][spoiler]a[/spoiler]the ending[/spoiler] text', 'text'],
            'code in capitals'        => ['Try [CODE]echo 1;[/CODE] this', 'Try this'],
            'code with a type'        => ['Try [code type=php]echo 1;[/code] this', 'Try this'],
            'an image in capitals'    => ['[IMG]https://x.test/a.png[/IMG] caption', 'caption'],
            'an image in a link'      => ['[url=https://x.test][img]https://x.test/a.png[/img][/url] caption', 'https://x.test caption'],
            'an attachment'           => ['Look [attachment=5]file.jpg[/attachment] here [ATTACHMENT] now', 'Look here now'],
            'a longer name of a tag'  => ['pre [codex] b [/code] post', 'pre [codex] b [/code] post'],
            'a map'                   => ['Meet at [map]Eindhoven, Arcachonhof 8[/map] today', 'Meet at today'],
            'a map in capitals'       => ['Meet at [MAP type=roadmap zoom=10]Eindhoven[/MAP] today', 'Meet at today'],
            'an item of eBay'         => ['Buy [ebay]123456789[/ebay] now', 'Buy now'],
            'eBay in capitals'        => ['Buy [EBAY]123456789[/EBAY] now', 'Buy now'],
            'a file'                  => ['Read [file name=a.pdf size=100]https://x.test/a.pdf[/file] first', 'Read first'],
            'a chart of Tableau'      => ['Look at [tableau]https://x.test/views/a[/tableau] today', 'Look at today'],
            // The template has the emoticons turned off: the page shows the codes too.
            'emoticons turned off'    => ['Hello :) :rolleyes:', 'Hello :) :rolleyes:'],
            // The text for some readers only.
            'hidden text'             => ['open [hide]secret[/hide] [PRIVATE]secret[/PRIVATE] end', 'open end'],
        ];
    }

    #[DataProvider('posts')]
    public function testThePlainTextOfAPost(string $bbcode, string $expected): void
    {
        $this->assertSame($expected, KunenaParser::stripBBCode($bbcode, 0, false));
    }

    /**
     * The BBCode of a post with codes of emoticons, its plain text.
     */
    public static function emoticons(): array
    {
        $same = static fn (string $text): array => [$text, $text];

        return [
            // The page shows an emoticon.
            'with media'                  => ['Nog een keer met spatie :rolleyes: :neutral: [video]https://x.test/v[/video] [map]Eindhoven, Arcachonhof 8[/map]', 'Nog een keer met spatie'],
            'in a sentence'               => ['CK Editor en emoticons wat gaat er fout? :rolleyes: kweenie. Werkt gewoon.', 'CK Editor en emoticons wat gaat er fout? kweenie. Werkt gewoon.'],
            'in a tag'                    => ['a [b]:)[/b] b', 'a b'],
            'in a tag at the start'       => ['[b]:)[/b] b', 'b'],
            'only emoticons'              => [':) :D', ''],
            'next to encoded text'        => ['Tom & "Jerry" :) <3', 'Tom & "Jerry" <3'],
            // The page shows the text.
            'a time and addresses'        => $same('At 10:30 see http://x.test/a and https://x.test/:D now'),
            'in a word'                   => $same('word:) and :Dx'),
            'codes of the parser'         => $same('Drive D: is full :/ really'),
            'in a link'                   => ['[url=https://x.test]manual :)[/url] :) end', 'manual :) end'],
            'in a link in capitals'       => ['[URL=https://x.test]manual :)[/URL] :) end', 'manual :) end'],
            'in a tag in a link'          => ['[url=https://x.test][b]manual :)[/b][/url] :) end', 'manual :) end'],
            'in a link without a text'    => ['[url]https://x.test/:D[/url] :D', 'https://x.test/:D'],
        ];
    }

    /**
     * The codes of the emoticons of the forum are left out where the page shows an emoticon: the excerpt of an answer and the
     * description of a topic had ":rolleyes:" in them.
     */
    #[DataProvider('emoticons')]
    public function testTheEmoticonsAreLeftOut(string $bbcode, string $expected): void
    {
        $this->loadEmoticons();

        $this->assertSame($expected, KunenaParser::stripBBCode($bbcode, 0, false));
    }

    /**
     * The parser is shared with the posts of the page: they keep their emoticons after a plain text. getInstance() switches them on
     * again for the next text, so also after a parse which threw.
     */
    public function testTheEmoticonsAreBackAfterThePlainText(): void
    {
        $this->loadEmoticons();

        $this->assertSame('Hello', KunenaParser::stripBBCode('Hello :)', 0, false));
        $this->assertSame('Hello :)', KunenaParser::plainBBCode('Hello :)'));

        $relative = (new ReflectionProperty(KunenaParser::class, 'relative'))->getValue();

        KunenaBBCode::getInstance($relative)->withoutEmoticons = true;
        $this->assertFalse(KunenaBBCode::getInstance($relative)->withoutEmoticons);

        KunenaParser::stripBBCode('Hello :)', 0, false);
        $html = KunenaParser::parseBBCode('Hello :)');

        $this->assertStringContainsString('<img', $html);
        $this->assertStringContainsString('alt=":)"', $html);
    }

    /**
     * The plain text has no tags any more, and a "<" in it is one which the member typed: strip_tags() on it ended the text there ("I <3
     * this forum" became "I" in the digest, the popups and the report of a spammer).
     */
    public function testNoTagsAreTakenOutOfThePlainTextAgain(): void
    {
        $this->assertSame('I <3 this forum', KunenaParser::stripBBCode('I [b]<3[/b] this forum', 0, false));

        foreach (['src/libraries/kunena/src/Email/KunenaDigest.php', 'src/libraries/kunena/src/Notification/KunenaPopupNotification.php', 'src/site/src/Controllers/TopicController.php'] as $file) {
            $source = Files::read($file);
            $this->assertStringContainsString('stripBBCode(', $source, $file);
            $this->assertDoesNotMatchRegularExpression('/strip_tags\((?:html_entity_decode|KunenaParser::stripBBCode)\(/', $source, $file);
        }
    }

    /**
     * The text 0 is a text, which PHP takes for an empty one: the option 0 of a poll and a topic with the subject 0 had no text on the
     * page, and an edit of a post to 0 deleted the post (its HTML was false).
     */
    public function testTheTextZeroIsShown(): void
    {
        $this->assertSame('0', KunenaParser::parseText('0'));
        $this->assertSame('0', KunenaParser::parseBBCode('0'));
        $this->assertSame('0', KunenaParser::stripBBCode('0'));
        $this->assertSame('0', KunenaParser::plainBBCode('0'));

        foreach (['parseText', 'parseBBCode', 'stripBBCode', 'plainBBCode'] as $method) {
            $this->assertFalse(KunenaParser::$method(''), $method);
        }

        $this->assertFalse(KunenaParser::parseText(null));
        $this->assertFalse(KunenaParser::parseBBCode(null));
    }

    public function testAnExcerptOfAPostWhichStartsWithATagIsCut(): void
    {
        $excerpt = KunenaParser::stripBBCode('[b]Welcome[/b] ' . str_repeat('to the forum of the club ', 20), 50, false);

        $this->assertStringStartsWith('Welcome to the forum', $excerpt);
        $this->assertStringEndsWith('...', $excerpt);
        $this->assertLessThanOrEqual(53, \strlen($excerpt), $excerpt);
    }

    public function testAnExcerptOfATextWithoutSpacesIsNotEmpty(): void
    {
        $text    = str_repeat('这是一个很长的中文消息没有空格', 10);
        $excerpt = KunenaParser::stripBBCode($text, 100, false);

        $this->assertSame(mb_substr($text, 0, 100) . '...', $excerpt);
    }

    /**
     * The plain text of a post is made with the parser which also writes the posts of the page. For a text in HTML it tells the
     * parser to leave "&" as it is, and it left the parser that way: every post shown later in the request kept its "&" and its
     * single quotes unescaped. The parser escapes again when it is asked for the next text.
     */
    public function testTheParserEscapesAgainAfterThePlainText(): void
    {
        $relative = (new ReflectionProperty(KunenaParser::class, 'relative'))->getValue();

        KunenaParser::stripBBCode('Tom & Jerry', 0, true);

        $parser = KunenaBBCode::getInstance($relative);

        $this->assertFalse($parser->GetAllowAmpersand());
        $this->assertSame('Tom &amp; Jerry&#039;s', $parser->htmlEncode("Tom & Jerry's"));
    }

    public static function markup(): array
    {
        return [
            'a quote of Markdown'  => ['enableMarkdown', "> Jane said this\n> and that\n\nMy answer", 'My answer'],
            'code of Markdown'     => ['enableMarkdown', "Try\n\n```php\necho 1;\n```\n\nthis", 'Try this'],
            'an image of Markdown' => ['enableMarkdown', '![pic](https://x.test/a.png) caption', 'caption'],
            'no Markdown'          => ['enableMarkdown', 'a \\*star\\* **bold**', 'a *star* bold'],
            'a quote of HTML'      => ['enableHtml', '<blockquote>old</blockquote>My answer', 'My answer'],
            'code of HTML'         => ['enableHtml', 'Try <pre>echo 1;</pre> this', 'Try this'],
        ];
    }

    /**
     * With Markdown or HTML turned on the excerpt of an answer was the text of the quote above it.
     */
    #[DataProvider('markup')]
    public function testTheBlocksOfMarkdownAndHtmlAreLeftOut(string $option, string $text, string $expected): void
    {
        $config = new ReflectionProperty(KunenaConfig::class, 'config');
        $config->setValue(KunenaConfig::getInstance(), [$option => 1] + $config->getValue(KunenaConfig::getInstance()));

        $this->assertSame($expected, trim(preg_replace('/\s+/', ' ', KunenaParser::stripBBCode($text, 0, false))));
    }

    /**
     * With the plugin of Joomla which hides e-mail addresses an excerpt has none, and only they go: a link with an "@" and the text next to
     * an address went too.
     */
    public function testOnlyTheAddressesAreTakenOut(): void
    {
        $this->replace(PluginHelper::class, 'plugins', [(object) ['type' => 'content', 'name' => 'emailcloak', 'params' => '{}', 'id' => 1]]);

        $texts = [
            'Mail jan.jansen+forum@example.org now'         => 'Mail now',
            'Ask her(ann@example.org),then wait.'           => 'Ask her( ),then wait.',
            'Read https://medium.test/@ann/a-post.html now' => 'Read https://medium.test/@ann/a-post.html now',
            '[b]ann@example.co.uk[/b] end'                  => 'end',
        ];

        $this->assertSame(array_values($texts), array_map(static fn (string $text): string => (string) KunenaParser::stripBBCode($text, 0, false), array_keys($texts)));
    }
}
