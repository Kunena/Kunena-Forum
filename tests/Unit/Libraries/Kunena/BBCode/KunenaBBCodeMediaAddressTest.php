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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The addresses which the members put into the media tags, as they copy them from the browser: the post shows the media or the
 * address, never nothing.
 */
class KunenaBBCodeMediaAddressTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        class_exists(KunenaBBCode::class);

        foreach (
            [[KunenaConfig::class, 'instance'], [KunenaTemplate::class, '_instances'], [Factory::class, 'application'], [Uri::class, 'root'],
                [Uri::class, 'base'], [Uri::class, 'instances']] as [$class, $name]
        ) {
            $property      = new ReflectionProperty($class, $name);
            $this->saved[] = [$property, $property->getValue()];
        }

        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->config());

        foreach (['root', 'base'] as $name) {
            (new ReflectionProperty(Uri::class, $name))->setValue(null, ['prefix' => 'https://forum.test', 'path' => '']);
        }

        (new ReflectionProperty(Uri::class, 'instances'))->setValue(null, ['SERVER' => new Uri('https://forum.test/')]);

        $app = $this->createStub(CMSApplication::class);
        $app->method('getInput')->willReturn(new Input([]));
        $app->method('getIdentity')->willReturn(self::bare(User::class, ['id' => 5]));
        Factory::$application = $app;

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('isHmvc')->willReturn(false);
        $template->method('getTemplatePaths')->willReturn([]);
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['aurelia' => $template]);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as [$property, $value]) {
            $property->setValue(null, $value);
        }
    }

    private function config(): KunenaConfig
    {
        return self::bare(KunenaConfig::class, ['config' => [
            'template'            => 'aurelia', 'debug' => 0, 'autoLink' => 0, 'trimLongUrls' => 0, 'bbcodeImgSecure' => 'text', 'showImgForGuest' => 1,
            'autoEmbedSpotify'    => 0, 'autoEmbedDeezer' => 0, 'autoEmbedSoundcloud' => 0, 'autoEmbedInstagram' => 0, 'autoEmbedYoutube' => 0,
            'autoEmbedEbay'       => 1, 'autoEmbedBluesky' => 0, 'ebayApiKey' => '', 'ebayCertId' => '', 'linkPreview' => 0,
        ]]);
    }

    private function parser(): KunenaBBCode
    {
        $parser          = self::bare(KunenaBBCode::class, ['config' => $this->config()]);
        $parser->context = null;
        $parser->parent  = (object) [];

        return $parser;
    }

    private function library(): KunenaBBCodeLibrary
    {
        return self::bare(KunenaBBCodeLibrary::class, ['templateParams' => new Registry(), 'config' => $this->config()]);
    }

    public static function vimeo(): array
    {
        return [
            'a video'               => ['https://vimeo.com/76979871', '76979871'],
            'a video of a channel'  => ['https://vimeo.com/channels/staffpicks/76979871', '76979871'],
            'a video of a group'    => ['https://vimeo.com/groups/motion/videos/76979871', '76979871'],
            'the page of a member'  => ['https://vimeo.com/staff', null],
        ];
    }

    /**
     * A video of a channel, and any other page of Vimeo, became a player without a video: "no number" was a match too.
     */
    #[DataProvider('vimeo')]
    public function testAnAddressOfVimeo(string $url, ?string $id): void
    {
        $html = (string) $this->library()->DoVideo($this->parser(), BBCode::BBCODE_OUTPUT, 'video', null, [], $url);

        if ($id !== null) {
            $this->assertStringContainsString('src="https://player.vimeo.com/video/' . $id . '?', $html);
        } else {
            $this->assertStringNotContainsString('<iframe', $html);
            $this->assertStringContainsString('href="' . $url . '"', $html);
        }
    }

    public static function tweets(): array
    {
        return [
            'an address of X'          => ['https://x.com/joe/status/1850000000000000000', '1850000000000000000'],
            'an address of Twitter'    => ['https://twitter.com/joe/status/585000000000000000?s=20', '585000000000000000'],
            'the address on a phone'   => ['https://mobile.twitter.com/joe/status/585000000000000000', '585000000000000000'],
            'the number'               => ['585000000000000000', '585000000000000000'],
        ];
    }

    /**
     * The tag [tweet] with the address of the tweet, as it is copied from the browser, showed nothing.
     */
    #[DataProvider('tweets')]
    public function testTheAddressOfATweet(string $content, string $id): void
    {
        $parser                      = $this->parser();
        $parser->parent->forceMinimal = true;

        $this->assertStringContainsString('/status/' . $id . '"', (string) $this->library()->DoTweet($parser, BBCode::BBCODE_OUTPUT, 'tweet', null, [], $content));
    }

    public function testAnotherTextInATweetIsNotLost(): void
    {
        $show = fn (string $content): string => (string) $this->library()->DoTweet($this->parser(), BBCode::BBCODE_OUTPUT, 'tweet', null, [], $content);

        $this->assertStringContainsString('href="https://example.org/status/12"', $show('https://example.org/status/12'));
        $this->assertSame('not a tweet', $show('not a tweet'));
    }

    /**
     * A link to eBay with /itm/ but without the number of an item disappeared from the post.
     */
    public function testALinkToEbayWithoutANumberStays(): void
    {
        $url = 'https://www.ebay.com/itm/some-title';

        $this->assertStringContainsString(
            'www.ebay.com/itm/some-title',
            (string) $this->parser()->parseUrl(['url' => $url, 'text' => $url, 'host' => 'www.ebay.com', 'path' => '/itm/some-title'])
        );
    }

    public static function images(): array
    {
        return [
            'JPEG' => ['https://e.com/a.jpg', true],
            'WebP' => ['https://e.com/a.webp', true],
            'AVIF' => ['https://e.com/a.AVIF', true],
            'SVG'  => ['https://e.com/a.svg', false],
            'PHP'  => ['https://e.com/a.php', false],
        ];
    }

    /**
     * An image from another site in the formats which the forum takes as uploads (WebP, AVIF) was shown as its address with the default of
     * "Display Images With Non-standard File Extensions".
     */
    #[DataProvider('images')]
    public function testTheFormatsOfAnImage(string $url, bool $shown): void
    {
        $parser                   = $this->parser();
        $parser->autoLink_disable = 0;
        $parser->SetSmileyURL('');
        $parser->SetSmileyDir('');
        $html                     = (string) $this->library()->DoImage($parser, BBCode::BBCODE_OUTPUT, 'img', null, ['_tag' => '[img]', '_endtag' => '[/img]'], $url);

        $this->assertSame($shown, $html !== $url, $html);
    }
}
