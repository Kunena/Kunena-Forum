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

use DOMDocument;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;

/**
 * A SoundCloud address does not break out of the src of the frame (Kunena 7.1, #10323): a quote in it added attributes (onload...)
 * to the iframe.
 */
final class KunenaBBCodeSoundcloudTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->requireJoomla();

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

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path('src/libraries/kunena/src/BBCode/KunenaBBCode.php');
        }
    }

    public function testASoundcloudAddressCannotAddAttributesToTheFrame(): void
    {
        $parser         = (new ReflectionClass(KunenaBBCode::class))->newInstanceWithoutConstructor();
        $parser->config = (object) ['autoLink' => 0, 'autoEmbedSpotify' => 0, 'autoEmbedDeezer' => 0, 'autoEmbedSoundcloud' => 1];
        $parser->parent = (object) ['forceMinimal' => false];

        $html = $parser->parseUrl([
            'url'   => 'https://soundcloud.com/x"onload=alert(1)//',
            'text'  => 'soundcloud.com/x',
            'host'  => 'soundcloud.com',
            'path'  => '/x"onload=alert(1)//',
            'query' => '',
        ]);

        $previous = libxml_use_internal_errors(true);
        $dom      = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $iframes = $dom->getElementsByTagName('iframe');

        $this->assertSame(1, $iframes->length);
        $this->assertFalse($iframes->item(0)->hasAttribute('onload'));
        $this->assertSame(
            'https://w.soundcloud.com/player/?url=https://soundcloud.com/x"onload=alert(1)//&auto_play=false&visual=true',
            $iframes->item(0)->getAttribute('src'),
        );
    }

    /**
     * The parser of the test with the given embeds of links on (autoLink off: an address which no embed takes gets the text of
     * the link, as with the embeds off).
     *
     * @param   array<string, int>  $embeds
     */
    private function parser(array $embeds): KunenaBBCode
    {
        $parser         = (new ReflectionClass(KunenaBBCode::class))->newInstanceWithoutConstructor();
        $parser->config = (object) ($embeds + ['autoLink' => 0, 'autoEmbedSpotify' => 0, 'autoEmbedDeezer' => 0, 'autoEmbedSoundcloud' => 0, 'autoEmbedInstagram' => 0, 'autoEmbedYoutube' => 0, 'autoEmbedEbay' => 0]);
        $parser->parent = (object) ['forceMinimal' => false];

        return $parser;
    }

    private static function link(string $url): array
    {
        $parts = parse_url($url);

        return ['url' => $url, 'text' => preg_replace('#^https?://#', '', $url), 'host' => $parts['host'], 'path' => $parts['path'] ?? '', 'query' => $parts['query'] ?? ''];
    }

    /**
     * A host which only contains "soundcloud." is no site of SoundCloud: a link to soundcloud.example.org became a player of
     * SoundCloud which plays nothing, and the link was gone. So did a short link and the help pages. The site for phones is embedded.
     */
    public function testOnlyAHostOfSoundcloudIsEmbedded(): void
    {
        $parser = $this->parser(['autoEmbedSoundcloud' => 1]);

        foreach (['https://soundcloud.example.org/artist/track', 'https://on.soundcloud.com/abc', 'https://help.soundcloud.com/hc/en-us'] as $address) {
            $url = self::link($address);

            $this->assertSame($this->parser([])->parseUrl($url), $parser->parseUrl($url), 'As without the embed: ' . $address);
        }

        $this->assertStringContainsString('w.soundcloud.com/player', (string) $parser->parseUrl(self::link('https://m.soundcloud.com/artist/track')));
    }

    /**
     * An address of a host with "instagram." which is no post (help.instagram.com, a name with a dot) came back as plain text,
     * without its link: it is handled as with the embed off now. A post is still embedded.
     */
    public function testAnInstagramAddressWhichIsNoPostKeepsItsLink(): void
    {
        $parser = $this->parser(['autoEmbedInstagram' => 1]);

        $links = [
            'https://help.instagram.com/123', 'https://www.instagram.com/p/a.b', 'https://www.instagram.com/stories/kunena/123',
            'https://www.instagram.com/explore/tags/kunena', 'https://www.instagram.com/share/p/abc', 'https://www.instagram.com/explore/',
        ];

        foreach ($links as $address) {
            $url = self::link($address);

            $this->assertSame($this->parser([])->parseUrl($url), $parser->parseUrl($url), 'As without the embed: ' . $address);
        }

        $this->assertStringContainsString('<iframe src="https://www.instagram.com/p/Cx1/embed/"', (string) $parser->parseUrl(self::link('https://www.instagram.com/p/Cx1')));
        $this->assertStringContainsString('<iframe src="https://www.instagram.com/reel/Cx1/embed/"', (string) $parser->parseUrl(self::link('https://www.instagram.com/some.body/reels/Cx1/')));
        $this->assertStringContainsString('<iframe src="https://www.instagram.com/kunena/embed/"', (string) $parser->parseUrl(self::link('https://www.instagram.com/kunena/')));
    }
}
