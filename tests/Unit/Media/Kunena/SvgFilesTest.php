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

namespace Kunena\Tests\Unit\Media\Kunena;

use DOMDocument;
use DOMXPath;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The SVG files of the media. Six had a DOCTYPE without its system identifier (an inspection removed the address of the DTD), which
 * is no XML: KunenaSvgIcons::loadsvg() read nothing and the icon was missing (instagram, the moved topic, ebay, friendfeed, qq,
 * weibo), and a browser shows no image of such a file. The icons are written into the page, so the ids and the classes of their
 * styles are the ones of the page: every icon had "Layer_1", and two icons could take the gradients or the colours of each other.
 */
final class SvgFilesTest extends UnitTestCase
{
    private const string SVG = 'http://www.w3.org/2000/svg';

    /**
     * The folders whose icons KunenaSvgIcons writes into the page.
     */
    private const array INLINE = ['src/media/kunena/core/svg', 'src/media/kunena/core/images/social', 'src/media/kunena/topic_icons'];

    /**
     * @return  string[]  The SVG files under a folder of the checkout, by their path in the checkout.
     */
    private static function files(string $folder): array
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path($folder))) as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'svg') {
                $files[] = $folder . '/' . str_replace('\\', '/', substr($file->getPathname(), \strlen(Files::path($folder)) + 1));
            }
        }

        sort($files);

        return $files;
    }

    private static function load(string $file): ?DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded   = $document->loadXML(Files::read($file), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $document : null;
    }

    public function testEverySvgIsAnSvgDocument(): void
    {
        $files = self::files('src/media/kunena');

        $this->assertGreaterThan(300, \count($files));

        foreach ($files as $file) {
            $document = self::load($file);

            $this->assertInstanceOf(DOMDocument::class, $document, $file . ' is XML');
            $this->assertSame('svg', $document->documentElement->localName, $file);
            $this->assertSame(self::SVG, $document->documentElement->namespaceURI, $file);
            $this->assertTrue($document->documentElement->hasAttribute('viewBox'), $file . ' has a viewBox (it can be sized)');
            $this->assertNull($document->doctype, $file . ' has no DOCTYPE (an SVG needs no DTD)');
        }
    }

    public function testAnIconOfThePageHasOnlyTheIdsWhichItUses(): void
    {
        foreach (self::INLINE as $folder) {
            foreach (self::files($folder) as $file) {
                $source = Files::read($file);

                foreach ((new DOMXPath(self::load($file)))->query('//@id') as $id) {
                    $this->assertMatchesRegularExpression(
                        '/url\(\s*#' . preg_quote($id->value, '/') . '\s*\)|href="#' . preg_quote($id->value, '/') . '"/',
                        $source,
                        $file . ': the id ' . $id->value . ' is used',
                    );
                }
            }
        }
    }

    public function testTwoIconsOfThePageShareNoIdAndNoClassOfAStyle(): void
    {
        $owners = [];

        foreach (self::INLINE as $folder) {
            foreach (self::files($folder) as $file) {
                $xpath = new DOMXPath(self::load($file));
                $names = [];

                foreach ($xpath->query('//@id') as $id) {
                    $names[] = '#' . $id->value;
                }

                foreach ($xpath->query('//*[local-name()="style"]') as $style) {
                    preg_match_all('/\.(-?[_a-zA-Z][\w-]*)/', $style->textContent, $classes);

                    foreach ($classes[1] as $class) {
                        $names[] = '.' . $class;
                    }
                }

                foreach (array_unique($names) as $name) {
                    $owners[$name][] = $file;
                }
            }
        }

        foreach ($owners as $name => $files) {
            $this->assertCount(1, $files, $name . ' is in ' . implode(', ', $files));
        }
    }

    /**
     * An icon has the colour of the text beside it: these were black in every theme, so nobody saw them on a dark page.
     */
    public function testAnIconOfTheProfileHasTheColourOfTheText(): void
    {
        foreach (['minus', 'plus', 'birthday-cake', 'male', 'female'] as $name) {
            $svg = Files::read('src/media/kunena/core/svg/' . $name . '.svg');

            $this->assertMatchesRegularExpression('/<svg[^>]* fill="currentColor"/', $svg, $name);
            $this->assertStringNotContainsString('#000', $svg, $name);
        }

        // The buttons of the karma are icons: their title is the only name they have.
        $this->assertStringContainsString("\$url, \$karmaIcon, \$title)", Files::read('src/site/template/aurelia/layouts/widget/karma/default.php'));
    }

    /**
     * The RSS icon has the colour of its link: its own orange was hardly visible on a light page (a contrast of 1.7 to 1 at the foot of every page).
     */
    public function testTheRssIconHasTheColourOfItsLink(): void
    {
        $icon = Files::read('src/media/kunena/core/svg/rss.svg');

        $this->assertStringContainsString('fill="currentColor"', $icon);
        $this->assertStringNotContainsString('color: orange', $icon);
    }
}
