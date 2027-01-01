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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\Cache;
use Joomla\CMS\Cache\CacheController;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\DI\Container;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Api\KunenaApiReply;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLinks;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * The links which the parser makes of a message, for the link rules of the replies of the REST API: they were checked with patterns
 * which read the text in another way than the parser, so a reply had links on the page which the rules did not see. Every message is
 * also rendered as the page does it, with the layouts of Aurelia.
 */
final class KunenaBBCodeLinksTest extends UnitTestCase
{
    private const string SITE = '198.51.100.1';

    /**
     * No option which asks another site for something: the tests never look up a name or connect.
     */
    private const array CONFIG = [
        'autoLink'            => 1,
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
        'autoEmbedBluesky'    => 0,
        'bbcodeImgSecure'     => 'text',
        'imageHeight'         => 800,
        'showImgForGuest'     => 1,
        'lightbox'            => 0,
        'ownDomains'          => '',
        'linkPreviewBlock'    => '',
        'template'            => 'aurelia',
        'debug'               => 0,
    ];

    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        // The file of KunenaBBCode loads the parser from the folder of the library.
        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        // The library of the tags is in the file of KunenaBBCode.
        class_exists(KunenaBBCode::class);

        $config      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->saved = [
            'config'      => $config->getValue(),
            'templates'   => (new ReflectionProperty(KunenaTemplate::class, '_instances'))->getValue(),
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'container'   => Factory::$container,
            'base'        => (new ReflectionProperty(Uri::class, 'base'))->getValue(),
            'root'        => (new ReflectionProperty(Uri::class, 'root'))->getValue(),
        ];

        // Loading KunenaRoute reads the menu of the application: not for the command line.
        if (!class_exists(KunenaRoute::class, false)) {
            $cli = $this->createStub(CMSApplication::class);
            $cli->method('isClient')->willReturn(true);
            $config->setValue(null, self::bare(KunenaConfig::class));
            Factory::$application = $cli;
            class_exists(KunenaRoute::class);
        }

        $member        = self::bare(User::class);
        $member->id    = 50;
        $member->guest = 0;

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $site = $this->createStub(CMSApplication::class);
        $site->method('isClient')->willReturn(false);
        $site->method('getLanguage')->willReturn($language);
        $site->method('getDocument')->willReturn($this->createStub(Document::class));
        $site->method('getInput')->willReturn(new Input([]));
        $site->method('getIdentity')->willReturn($member);

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('getTemplatePaths')->willReturnCallback(static fn (string $path): array => [Files::path('src/site/template/aurelia/' . $path)]);

        $config->setValue(null, self::bare(KunenaConfig::class, ['config' => self::CONFIG]));
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['aurelia' => $template]);
        Factory::$application = $site;
        Factory::$language    = $language;
        Factory::$container   = (new Container())->set('config', new Registry([]));

        // The site is at https://198.51.100.1/forum/.
        (new ReflectionProperty(Uri::class, 'base'))->setValue(null, ['prefix' => 'https://' . self::SITE, 'path' => '/forum']);
        (new ReflectionProperty(Uri::class, 'root'))->setValue(null, ['prefix' => 'https://' . self::SITE, 'path' => '/forum']);
    }

    protected function tearDown(): void
    {
        if (!$this->saved) {
            return;
        }

        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, $this->saved['templates']);
        Factory::$application = $this->saved['application'];
        Factory::$language    = $this->saved['language'];
        Factory::$container   = $this->saved['container'];
        (new ReflectionProperty(Uri::class, 'base'))->setValue(null, $this->saved['base']);
        (new ReflectionProperty(Uri::class, 'root'))->setValue(null, $this->saved['root']);
    }

    /**
     * A parser as its constructor makes it, without the plugins and the smileys of the database.
     *
     * @param   class-string<KunenaBBCode>  $class
     */
    private static function parser(string $class, array $options = []): KunenaBBCode
    {
        $config  = self::bare(KunenaConfig::class, ['config' => $options + self::CONFIG]);
        $library = self::bare(KunenaBBCodeLibrary::class, ['config' => $config, 'me' => self::bare(KunenaUser::class, ['_exists' => true])]);
        $parser  = self::bare($class, ['config' => $config]);

        (new ReflectionMethod(BBCode::class, '__construct'))->invoke($parser);
        (new ReflectionProperty(KunenaBBCode::class, 'defaults'))->setValue($parser, $library);
        (new ReflectionProperty(KunenaBBCode::class, 'tag_rules'))->setValue($parser, $library->default_tag_rules);
        $parser->SetEnableSmileys(false);
        $parser->SetDetectURLs(true);
        $parser->SetURLPattern([$parser, 'parseUrl']);
        $parser->SetURLTarget('_blank');

        return $parser;
    }

    private static function find(string $message, array $options = []): array
    {
        return self::parser(KunenaBBCodeLinks::class, $options)->find($message);
    }

    /**
     * The addresses of the links of a message on the page.
     *
     * @return  string[]
     */
    private static function page(string $message, array $options = [], ?string &$html = null): array
    {
        $html = (string) self::parser(KunenaBBCode::class, $options)->parse($message);
        preg_match_all('/<a\s[^>]*href="([^"]*)"/', $html, $matches);

        return array_map(static fn (string $url): string => html_entity_decode($url, ENT_QUOTES), $matches[1]);
    }

    /**
     * The message, the addresses of its links on the page, the options.
     */
    public static function messages(): array
    {
        $ip = 'https://203.0.113.5';

        return [
            // The messages which passed the rules.
            'a control character in the name' => ["[u\x01rl=203.0.113.5]x[/u\x01rl]", ['http://203.0.113.5']],
            'a space after the name'          => ['[url =203.0.113.5]x[/url]', ['http://203.0.113.5']],
            'a space and the address'         => ['[url ]203.0.113.5[/url ]', ['http://203.0.113.5']],
            'the text [code x] is no tag'     => ["[code x]$ip/a $ip/b[/code]", [$ip . '/a', $ip . '/b']],
            'an end tag with a space'         => ["[code]$ip/a[/code ]", [$ip . '/a']],
            'a slash and a backslash'         => ['[url=/\203.0.113.5]x[/url]', ['/\203.0.113.5']],
            'letters which are not ASCII'     => ["www.ex\u{e4}mple.example", ["http://www.ex\u{e4}mple.example"]],
            'Markdown with a backslash'       => ['www\.spam\.example', ['http://www.spam.example'], ['enableMarkdown' => 1]],
            'a tag of HTML in the name'       => ['[u<p>rl=203.0.113.5]x[/u<p>rl]', ['http://203.0.113.5'], ['enableHtml' => 1]],

            // The links which they saw.
            'a url tag'                       => ["[url=$ip/a]x[/url]", [$ip . '/a']],
            'a url tag with the address'      => ["[url]{$ip}/a?b=c&d=e[/url]", [$ip . '/a?b=c&d=e']],
            'an address with a quote and a <' => ['[url]203.0.113.5/a"b<c>d[/url]', ['http://203.0.113.5/a"bd']],
            'the address is its own text'     => ["[url=$ip]{$ip}[/url]", [$ip]],
            'an address in the text'          => ["See $ip/a.", [$ip . '/a']],
            'in other tags'                   => ["[b][url=$ip/a]x[/url][/b] [url=$ip/b][i]y[/i][/url]", [$ip . '/a', $ip . '/b']],
            'a url tag which is open'         => ["[url=$ip/a]x", [$ip . '/a']],
            'a page of the site'              => ['[url=/forum/topic]x[/url]', ['/forum/topic']],
            'the address of a tag is no link' => ["[quote=\"$ip/a\"]{$ip}/b[/quote]", [$ip . '/b']],

            // The links in the tags which the page shows in another way.
            'quote'                         => ['[quote="John"][url =203.0.113.5]x[/url][/quote]', ['http://203.0.113.5']],
            'spoiler'                       => ["[spoiler=a][url =203.0.113.5]x[/url] {$ip}[/spoiler]", ['http://203.0.113.5', $ip]],
            'hide'                          => ["[hide][url =203.0.113.5]x[/url] {$ip}[/hide]", ['http://203.0.113.5', $ip]],
            'a list'                        => ["[list=1][*]{$ip}/a[*][url ]203.0.113.5[/url][/list]", [$ip . '/a', 'http://203.0.113.5']],
            'a table and its cells'         => ["[table][tr][td]{$ip}[/td][/tr][/table]", [$ip]],
            'size, colour and font'         => ["[size=3][color=red][font=Arial]{$ip}[/font][/color][/size]", [$ip]],
            'after a tableau'               => ["[tableau]x[/tableau] $ip", [$ip]],
            'after a tableau which is open' => ["[tableau]x $ip [url =203.0.113.5]y[/url]", [$ip, 'http://203.0.113.5']],

            // No link on the page.
            'a block of code'                 => ["[code]$ip/a [url=$ip]x[/url][/code]", []],
            'a block of code with a language' => ["[code type=php]{$ip}[/code] [CODE=php]{$ip}[/CODE]", []],
            'an address which is none'        => ['[url=javascript:alert(1)]x[/url]', []],
            'a domain name'                   => ['The file of spam.example is index.php', []],
            'the option auto-linking is off'  => ["$ip [url=$ip/a]x[/url]", [$ip . '/a'], ['autoLink' => 0]],
        ];
    }

    #[DataProvider('messages')]
    public function testTheLinksAreThoseOfThePage(string $message, array $links, array $options = []): void
    {
        $this->assertSame($links, self::page($message, $options, $html), $html);
        $this->assertSame(['links' => $links, 'images' => [], 'emails' => []], self::find($message, $options));
    }

    /**
     * The message, the addresses which are shown as a card, the options. The other links stay links in their sentence.
     */
    public static function cards(): array
    {
        $ip = 'https://203.0.113.5';

        return [
            'the whole message'         => [$ip, [$ip]],
            'a line of its own'         => ["Have a look:\n{$ip}/a\nWhat do you think?", [$ip . '/a']],
            'a line with spaces'        => ["Look:\r\n  {$ip}/a  \r\nNice", [$ip . '/a']],
            'two lines'                 => ["{$ip}/a\n{$ip}/b", [$ip . '/a', $ip . '/b']],
            'bold on a line of its own' => ["Look:\n[b]{$ip}[/b]\nNice", [$ip]],
            'a quote around it'         => ["Hello [quote]{$ip}[/quote] world", [$ip]],
            'in the centre'             => ["Hello[center]{$ip}[/center]", [$ip]],
            'after a quote'             => ["[quote]Hello[/quote]\n{$ip}", [$ip]],
            'an item of a list'         => ["[list][*]{$ip}[*]See {$ip}/a[/list]", [$ip]],
            'an address without http'   => ["www.example.net", ['http://www.example.net']],
            'Markdown'                  => ["Look:\n\n{$ip}\n\nNice", [$ip], ['enableMarkdown' => 1]],

            'in brackets in a sentence'  => ["if this website ({$ip}) [b]works[/b]", []],
            'at the end of a sentence'   => ["Have a look at {$ip}/a", []],
            'at the start of a sentence' => ["{$ip}/a is nice", []],
            'with a full stop'           => ["Look:\n{$ip}/a.", []],
            'bold in a sentence'         => ["See [b]{$ip}[/b] now", []],
            'after bold text'            => ["[b]See[/b] {$ip}", []],
            'before bold text'           => ["{$ip} [b]works[/b]", []],
            'two addresses on a line'    => ["{$ip}/a {$ip}/b", []],
            'in a sentence of a list'    => ["[list][*]if ([i]{$ip}[/i]) works[/list]", []],
            'the option is off'          => [$ip, [], ['linkPreview' => 0]],
        ];
    }

    /**
     * A link in the middle of a sentence became a card too, which cut the sentence in two.
     */
    #[DataProvider('cards')]
    public function testOnlyALinkOnALineOfItsOwnIsACard(string $message, array $cards, array $options = []): void
    {
        $cache = $this->createStub(Cache::class);
        $cache->method('get')->willReturn(json_encode([
            'card' => ['title' => 'A page', 'description' => '', 'image' => '', 'site' => 'example.net'],
            'time' => time(),
        ]));

        $controller        = $this->createStub(CacheController::class);
        $controller->cache = $cache;

        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($controller);
        Factory::$container->set(CacheControllerFactoryInterface::class, $factory);

        self::page($message, $options + ['linkPreview' => 1, 'linkPreviewMax' => 5], $html);

        preg_match_all('/kbbcode-linkcard"[^>]*>\s*<a\s[^>]*href="([^"]*)"/', (string) $html, $matches);
        $this->assertSame($cards, $matches[1], (string) $html);
    }

    /**
     * Messages whose address is in the attribute of a tag in the [url] tag: the page reads the address from the HTML of the content.
     */
    public static function hiddenAddresses(): array
    {
        return [
            // The message, its links on the page, the options.
            'a fragment in an acronym' => ['[url ][acronym=\'">203.0.113.5/#<b "\']Offer[/acronym][/url ]', 1],
            'a host in an acronym'     => ['[url ][acronym=\'">203.0.113.5<b "\']/Offer[/acronym][/url ]', 1],
            'a path in an acronym'     => ['[url ][acronym=\'">203.0.113.5/x<x \']Cheap offer here[/acronym][/url]', 1],
            'the alt of an image'      => ['[url ][img alt=\'" >203.0.113.5<b "\']/a.png[/img][/url ]', 1],
            'a quote in an image'      => ['[url ][img alt=\'"\']/a"[/img]203.0.113.5[/url ]', 1],
            'an acronym and HTML'      => ["[u<p>rl ][acronym='&quot;&gt;203.0.113.5/#&lt;b &quot;']Offer[/acronym][/u<p>rl ]", 1, ['enableHtml' => 1]],
            'the address in bold'      => ['[url ][b]203.0.113.5[/b][/url ]', 1],
            'the tag which is open'    => ['[url ][acronym=\'">203.0.113.5/#<b "\']Offer', 1],
            // The text of [url][b]x[/b][/url] counted too.
            'text which is no address' => ['[url ][b]no address[/b][/url ]', 0],
        ];
    }

    #[DataProvider('hiddenAddresses')]
    public function testAnAddressWhichOnlyThePageKnowsIsOneOfAnotherSite(string $message, int $page, array $options = []): void
    {
        $links = self::page($message, $options, $html);

        $this->assertSame($page, KunenaApiReply::otherSites($links, self::SITE), $html);
        $this->assertSame([''], self::find($message, $options)['links']);
        $this->assertSame(1, KunenaApiReply::otherSites(self::find($message, $options)['links'], self::SITE));

        // The maximum of links, and the rule of the new users.
        $parser = self::parser(KunenaBBCodeLinks::class, $options);

        $this->assertSame(0, self::refused(str_repeat($message . "[/acronym][/url]\n", 10), false, 10, $parser));
        $this->assertSame(400, self::refused(str_repeat($message . "[/acronym][/url]\n", 11), false, 10, $parser));
        $this->assertSame(403, self::refused($message, true, null, $parser));
    }

    private static function refused(string $message, bool $noLinks, ?int $maxLinks, KunenaBBCodeLinks $parser): int
    {
        try {
            KunenaApiReply::checkLinks($message, self::SITE, $noLinks, $maxLinks, $parser);
        } catch (RuntimeException $e) {
            return $e->getCode();
        }

        return 0;
    }

    public static function images(): array
    {
        $image = 'https://203.0.113.5/a.png';

        return [
            'an image is a link to itself'   => ["[img]{$image}[/img]", [$image], [$image]],
            'an image without a scheme'      => ['[img size=100]//203.0.113.5/a.png[/img]', ['//203.0.113.5/a.png'], ['//203.0.113.5/a.png']],
            'an image in a link is one link' => ["[url=/forum][img]{$image}[/img][/url]", ['/forum'], [$image]],
            'an image of Markdown'           => ["![a]($image)", [$image], [$image]],
            'an address which is no image'   => ['[img]a.png[/img]', [], []],
            'a video which is not embedded'  => ['[video]https://203.0.113.5/a.avi?b="c&d=e[/video]', ['https://203.0.113.5/a.avi?b="c&d=e'], []],
            'a text in a video tag'          => ['[video]203.0.113.5[/video]', [], []],
            'a tweet of another host'        => ['[tweet]https://203.0.113.5/a[/tweet]', ['https://203.0.113.5/a'], []],
            'a sound of another host'        => ['[soundcloud]https://203.0.113.5/a[/soundcloud]', ['https://203.0.113.5/a'], []],
        ];
    }

    #[DataProvider('images')]
    public function testTheImagesAndTheVideos(string $message, array $links, array $images): void
    {
        $options = ['enableMarkdown' => 1];

        $this->assertSame($links, self::page($message, $options, $html), $html);
        $this->assertSame(['links' => $links, 'images' => $images, 'emails' => []], self::find($message, $options));
    }

    /**
     * Every [email] tag counts for the new users, as in the text of the message: also in a message of which only the parser makes one.
     */
    public function testTheEmailAddresses(): void
    {
        $message = '[em<p>ail]a@spam<p>.example[/em<p>ail] [em<p>ail=b@spam<p>.example]x[/em<p>ail]';

        $this->assertFalse(KunenaApiReply::hasLinksOrImages($message));
        $this->assertSame(['links' => [], 'images' => [], 'emails' => ['a@spam.example', 'b@spam.example']], self::find($message, ['enableHtml' => 1]));
        $this->assertSame(403, self::refused($message, true, null, self::parser(KunenaBBCodeLinks::class, ['enableHtml' => 1])));
        $this->assertSame(0, self::refused($message, false, 0, self::parser(KunenaBBCodeLinks::class, ['enableHtml' => 1])));
    }

    /**
     * The tags for which the site makes a link: none of the poster, and nothing is asked of a template, the database or another site.
     */
    public function testTheTagsOfTheSiteHaveNoLinkOfThePoster(): void
    {
        $message = '[tweet]123[/tweet] [ebay]123[/ebay] [map]London[/map] [article]5[/article] [attachment=3]a.png[/attachment] [hr]'
            . ' [mention userid=5]John[/mention] [quote="John post=12"]Hello[/quote] [terminal]ls[/terminal] [file]a.zip[/file]';

        $this->assertSame(['links' => [], 'images' => [], 'emails' => []], self::find($message));
    }

    /**
     * What a message is made of, the page never has more links to other sites than the parser of the rules finds: random messages of
     * the tags and the characters with which a link was hidden (the same ones in every run).
     */
    public function testThePageHasNeverMoreLinks(): void
    {
        $random = new Randomizer(new Mt19937(8));
        $pieces = [
            '[url ]', '[/url ]', '[url]', '[/url]', '[url=203.0.113.5]', '[url ="/\\203.0.113.5"]', '[url=/forum]', '[url="index.php?a=b"]', '[url=INDEX.PHP?@203.0.113.5]',
            '[acronym=\'">', '[acronym=\'"\']', '[acronym="\'>203.0.113.5<b \'"]', '[/acronym]', '<b "\']', "<x ']", '[img alt=\'"', '[img]', '[img size=5]', "']", '[/img]',
            '203.0.113.5', 'http://203.0.113.5/a', '//203.0.113.5', '/a.png', 'www.spam.example', '&quot;', '&gt;', '&#39;', '"', "'", '<', '>', ']', '[', '=', ' ', "\n", '@', '#', '?', 'x',
            '[b]', '[/b]', '[color=red]', '[/color]', '[size=3]', '[/size]', '[font=Arial]', '[/font]', '[br]', '[rtl]', '[/rtl]', '[quote="a"]', '[/quote]', '[spoiler]', '[/spoiler]',
            '[hide]', '[/hide]', '[list]', '[*]', '[/list]', '[code]', '[code x]', '[/code]', '[tableau]', '[/tableau]', '[video]', '[/video]', '[soundcloud]', '[/soundcloud]',
            '<p>', '[u<p>rl ]', '[/u<p>rl ]', '<a href="http://203.0.113.5">', '</a>', '**', '`', '\\',
        ];
        $links  = 0;

        for ($i = 0; $i < 3000; $i++) {
            $message = '';

            for ($j = $random->getInt(2, 14); $j > 0; $j--) {
                $message .= $pieces[$random->getInt(0, \count($pieces) - 1)];
            }

            $options = ['enableHtml' => $i % 3 === 1 ? 1 : 0, 'enableMarkdown' => $i % 3 === 2 ? 1 : 0];
            $page    = KunenaApiReply::otherSites(self::page($message, $options, $html), self::SITE);
            $links += $page;

            $this->assertGreaterThanOrEqual($page, KunenaApiReply::otherSites(self::find($message, $options)['links'], self::SITE), $message . "\n\n" . $html);
        }

        $this->assertGreaterThan(1000, $links);
    }

    public function testAParserFindsTheLinksOfEachMessage(): void
    {
        $parser = self::parser(KunenaBBCodeLinks::class);

        // A tag which is open keeps the auto-linking off for the rest of its message only.
        $parser->find('[tableau]x');
        $this->assertSame(['https://203.0.113.5'], $parser->find('https://203.0.113.5')['links']);
        $this->assertSame([], $parser->find('no link')['links']);
    }

    /**
     * Both rules of the API with the messages of the report, also when PCRE has no JIT.
     */
    #[DataProvider('jit')]
    public function testTheRulesOfTheApiSeeTheLinks(string $jit): void
    {
        $before = (string) \ini_get('pcre.jit');
        ini_set('pcre.jit', $jit);

        try {
            $parser = self::parser(KunenaBBCodeLinks::class);
            $many   = str_repeat('https://203.0.113.5/a ', 3000) . 'https://' . self::SITE . '/forum/b';

            $this->assertSame(0, self::refused('[code]' . $many . '[/code]', false, 0, $parser));
            $this->assertSame(0, self::refused('[code x]' . $many . '[/code]', false, 3000, $parser));
            $this->assertSame(400, self::refused('[code x]' . $many . '[/code]', false, 2999, $parser));

            $this->assertSame(0, self::refused('[url =203.0.113.5]x[/url]', false, 1, $parser));
            $this->assertSame(400, self::refused('[url =203.0.113.5]x[/url]', false, 0, $parser));

            $fields = KunenaApiReply::fields(['topic_id' => 62, 'message' => "[u\x01rl=203.0.113.5]Offer[/u\x01rl]"]);

            $this->assertSame(403, self::refused($fields['message'], true, 10, $parser));
            $this->assertSame(400, self::refused($fields['message'], false, 0, $parser));
            $this->assertSame(0, self::refused('Hello', true, 0, $parser));
        } finally {
            ini_set('pcre.jit', $before);
        }
    }

    public static function jit(): array
    {
        return ['JIT' => ['1'], 'no JIT' => ['0']];
    }

    /**
     * Who may post any number of links: the message is not parsed for him.
     */
    public function testNoRuleNoParser(): void
    {
        $parser = $this->createMock(KunenaBBCodeLinks::class);
        $parser->expects($this->never())->method('find');

        KunenaApiReply::checkLinks('https://203.0.113.5', self::SITE, false, null, $parser);
    }

    /**
     * The address of a tweet in its tag, as it is copied from the browser: with "Trim long URLs" the automatic link shortened it before the
     * tag read it, and the post had a broken link instead of the tweet.
     */
    #[DataProvider('tweets')]
    public function testTheAddressOfATweetIsRead(array $options): void
    {
        $url = 'https://x.com/some_long_name_of_a_user/status/1234567890123456789';

        self::page("[tweet]{$url}[/tweet]", $options, $html);

        $this->assertStringContainsString('href="https://x.com/i/status/1234567890123456789"', $html);
    }

    public static function tweets(): array
    {
        return [
            'the address as it is' => [[]],
            'long links trimmed'   => [['trimLongUrls' => 1, 'trimLongUrlsFront' => 10, 'trimLongUrlsBack' => 5]],
        ];
    }

    /**
     * The address of a video of YouTube whose number is not its first value: the post had a link instead of the video.
     */
    public function testTheNumberOfAVideoMayBeAnyValueOfItsAddress(): void
    {
        foreach (['?v=abcdefghijk&t=5', '?app=desktop&v=abcdefghijk'] as $query) {
            self::page("[video]https://www.youtube.com/watch{$query}[/video]", [], $html);

            $this->assertStringContainsString('/embed/abcdefghijk', $html, $query);
        }
    }

    /**
     * A link with an address which the forum refuses stays as it was written, whatever the option of YouTube says: its address was lost.
     */
    public function testALinkWithARefusedAddressStaysAsItIs(): void
    {
        foreach ([0, 1] as $youtube) {
            foreach (['[url=localhost:8080/admin]Test server[/url]', 'Use [url=address] to link', '[url=address]'] as $message) {
                self::page($message, ['autoEmbedYoutube' => $youtube], $html);

                $this->assertSame($message, trim(html_entity_decode(strip_tags($html))), "YouTube $youtube");
            }
        }
    }
}
