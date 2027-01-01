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
final class KunenaBBCodeMediaAddressTest extends UnitTestCase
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
            // The number of a showcase, an event or a group was the one of any other video.
            'a showcase'            => ['https://vimeo.com/showcase/7008490', null],
            'a video in a showcase' => ['https://vimeo.com/showcase/7008490/video/76979871', '76979871'],
            'an event'              => ['https://vimeo.com/event/4154130', null],
            'a group'               => ['https://vimeo.com/groups/12345', null],
            'a film'                => ['https://vimeo.com/ondemand/film/76979871', '76979871'],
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
            (string) $this->parser()->parseUrl(['url' => $url, 'text' => $url, 'host' => 'www.ebay.com', 'path' => '/itm/some-title']),
        );
    }

    public static function players(): array
    {
        return [
            'YouTube'    => ['autoEmbedYoutube', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
            'SoundCloud' => ['autoEmbedSoundcloud', 'https://soundcloud.com/artist/track'],
            'Instagram'  => ['autoEmbedInstagram', 'https://www.instagram.com/p/abc123'],
            'Spotify'    => ['autoEmbedSpotify', 'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC'],
            'Deezer'     => ['autoEmbedDeezer', 'https://www.deezer.com/track/3135556'],
            'Bluesky'    => ['autoEmbedBluesky', 'https://bsky.app/profile/did:plc:z72i7hdynmk6r22z27h6tvur/post/3l6oveex3ii2l'],
        ];
    }

    /**
     * A link in the e-mail to the subscribers stays an address: it became a player in a frame, which the mail programs remove, so
     * the reader of the mail saw nothing of the link.
     */
    #[DataProvider('players')]
    public function testALinkIsNoPlayerInAMail(string $option, string $url): void
    {
        $params = parse_url($url) + ['url' => $url, 'text' => $url];
        $parser = $this->parser();
        $config = (new ReflectionProperty(KunenaConfig::class, 'config'));
        $config->setValue($parser->config, [$option => 1] + $config->getValue($parser->config));

        $this->assertStringContainsString('<iframe', (string) $parser->parseUrl($params), 'the page of the topic');

        $parser->context = 'subscription';
        $html            = (string) $parser->parseUrl($params);

        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringContainsString($url, $html);
    }

    public static function playerTags(): array
    {
        return [
            'SoundCloud'                => ['DoSoundcloud', 'https://soundcloud.com/artist/track', 'https://soundcloud.com/artist/track'],
            'Instagram'                 => ['DoInstagram', 'https://www.instagram.com/p/abc123', 'https://www.instagram.com/p/abc123'],
            'Instagram, the code only'  => ['DoInstagram', 'abc123', 'abc123'],
        ];
    }

    /**
     * The same for the tags, in the mails and (Instagram) in the activity streams.
     */
    #[DataProvider('playerTags')]
    public function testATagIsNoPlayerInAMailOrAnActivityStream(string $tag, string $content, string $text): void
    {
        $mail          = $this->parser();
        $mail->context = 'subscription';
        $stream        = $this->parser();
        $stream->parent->forceMinimal = true;

        foreach ([$mail, $stream] as $parser) {
            $html = (string) $this->library()->{$tag}($parser, BBCode::BBCODE_OUTPUT, '', '', [], $content);

            $this->assertStringNotContainsString('<iframe', $html);
            $this->assertStringContainsString($text, $html);
        }
    }

    /**
     * The address of Instagram itself has no path: a PHP warning, on every view of the post.
     */
    public function testTheAddressOfInstagramItselfIsALink(): void
    {
        $this->assertSame(
            '<a href="https://www.instagram.com" rel="nofollow noopener noreferrer" target="_blank">https://www.instagram.com</a>',
            $this->library()->DoInstagram($this->parser(), BBCode::BBCODE_OUTPUT, 'instagram', '', [], 'https://www.instagram.com'),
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

    /**
     * The address of Tableau as the browser shows it is no address of a view: the post showed nothing.
     */
    public function testAnotherAddressOfTableauIsALink(): void
    {
        $url  = 'https://public.tableau.com/app/profile/joe/viz/Sales/Sheet1';
        $html = (string) $this->library()->doTableau($this->parser(), BBCode::BBCODE_OUTPUT, 'tableau', null, [], $url);

        $this->assertStringContainsString('href="' . $url . '"', $html);
    }

    /**
     * The addresses of the share buttons: the key of an unlisted video of Vimeo was left out (the player refuses the video without it), and
     * the short address of Dailymotion was a link.
     */
    public function testTheAddressesOfTheShareButtons(): void
    {
        $video = fn (string $url): string => (string) $this->library()->DoVideo($this->parser(), BBCode::BBCODE_OUTPUT, 'video', null, [], $url);

        $this->assertStringContainsString('src="https://player.vimeo.com/video/76979871?color=ff0179&amp;h=0a1b2c3d4e"', $video('https://vimeo.com/76979871/0a1b2c3d4e?share=copy'));
        $this->assertStringContainsString('ff0179&amp;h=0a1b2c3d4e"', $video('https://player.vimeo.com/video/76979871?badge=0&amp;h=0a1b2c3d4e'));
        $this->assertStringContainsString('/video/76979871?color=ff0179&amp;h=1234567890"', $video('https://vimeo.com/76979871/1234567890'), 'A key of digits only.');

        foreach (['showcase/7008490/video/76979871', 'album/7008490/video/76979871', 'groups/114/videos/76979871', 'ondemand/film2/76979871', 'channels/staff/76979871', 'groups/shorts/videos/76979871', '76979871#t=10'] as $path) {
            $this->assertStringContainsString('/video/76979871?', $video('https://vimeo.com/' . $path));
        }

        $this->assertStringNotContainsString(';h=', strstr($video('https://vimeo.com/76979871'), 'ff0179'), 'A public video.');
        $this->assertStringContainsString('https://www.dailymotion.com/embed/video/x8abcd', $video('https://dai.ly/x8abcd'));
    }
}
