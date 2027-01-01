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

namespace Kunena\Tests\Unit\Libraries\Kunena\Seo;

use FilesystemIterator;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionProperty;

/**
 * The Open Graph and X card tags of the pages of the forum: one tag of each name, no empty tag, the large card only for an image
 * of the content which is large enough, the size of an image of the site, and no file outside the folder of the site.
 */
final class KunenaSocialMetaTest extends UnitTestCase
{
    private const string HOST = 'https://forum.test';

    private array $saved = [];

    private string $root = '';

    protected function setUp(): void
    {
        $this->requireJoomla();

        $this->replace(Uri::class, 'root', ['prefix' => self::HOST, 'path' => '/site']);
        $this->replace(Uri::class, 'base', ['prefix' => self::HOST, 'path' => '/site']);

        // A folder of the site with a large and a small image.
        $this->root = sys_get_temp_dir() . '/kunena-social-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/media/kunena/attachments', 0777, true);
        imagepng(imagecreatetruecolor(640, 360), $this->root . '/media/kunena/attachments/large image.png');
        imagepng(imagecreatetruecolor(100, 80), $this->root . '/media/kunena/attachments/small.png');
        file_put_contents(\dirname($this->root) . '/kunena-outside.png', (string) file_get_contents($this->root . '/media/kunena/attachments/small.png'));
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as [$property, $value]) {
            $property->setValue(null, $value);
        }

        $this->saved = [];

        if ($this->root !== '' && is_dir($this->root)) {
            foreach (['large image.png', 'small.png'] as $file) {
                @unlink($this->root . '/media/kunena/attachments/' . $file);
            }

            @rmdir($this->root . '/media/kunena/attachments');
            @rmdir($this->root . '/media/kunena');
            @rmdir($this->root . '/media');
            @rmdir($this->root);
            @unlink(\dirname($this->root) . '/kunena-outside.png');
        }
    }

    private function replace(string $class, string $name, mixed $value): void
    {
        $property      = new ReflectionProperty($class, $name);
        $this->saved[] = [$property, $property->getValue()];
        $property->setValue(null, $value);
    }

    /**
     * The tags as name => [content, attribute], each name once.
     *
     * @param   array<int, array{string, string, string}>  $tags
     */
    private static function byName(array $tags): array
    {
        $names = array_column($tags, 0);
        self::assertSame(array_unique($names), $names, 'A tag is given twice.');

        return array_combine($names, array_map(static fn (array $tag): array => [$tag[1], $tag[2]], $tags));
    }

    public function testTheTagsOfATopic(): void
    {
        $tags = self::byName(KunenaSocialMeta::tags([
            'type'          => 'article',
            'url'           => self::HOST . '/site/forum/1-topic',
            // A "<" is text (Joomla escapes the tags of the page): the title of a shared link was cut there.
            'title'         => 'Q&A if a<b here',
            'description'   => "Some\n text",
            'image'         => self::HOST . '/site/media/kunena/attachments/large%20image.png',
            'imageWidth'    => 640,
            'imageHeight'   => 360,
            'largeImage'    => true,
            'siteName'      => 'The Site',
            'publishedTime' => '2024-05-06T07:08:09+00:00',
            'section'       => 'News',
            'author'        => self::HOST . '/site/forum/user/5',
        ]));

        $this->assertSame(['The Site', 'property'], $tags['og:site_name']);
        $this->assertSame(['article', 'property'], $tags['og:type']);
        $this->assertSame(['Q&A if a<b here', 'property'], $tags['og:title']);
        $this->assertSame(['Some text', 'property'], $tags['og:description']);
        $this->assertSame(['640', 'property'], $tags['og:image:width']);
        $this->assertSame(['360', 'property'], $tags['og:image:height']);
        $this->assertSame(['2024-05-06T07:08:09+00:00', 'property'], $tags['article:published_time']);
        $this->assertSame(['News', 'property'], $tags['article:section']);
        $this->assertSame([self::HOST . '/site/forum/user/5', 'property'], $tags['article:author']);
        $this->assertSame(['summary_large_image', 'name'], $tags['twitter:card']);
        $this->assertSame(['Q&A if a<b here', 'name'], $tags['twitter:title']);
        $this->assertSame(['Some text', 'name'], $tags['twitter:description']);
        $this->assertSame($tags['og:image'][0], $tags['twitter:image'][0]);
        $this->assertArrayNotHasKey('article:modified_time', $tags);
        $this->assertArrayNotHasKey('profile:username', $tags);
    }

    public function testTheSmallCardWithoutALargeImageOfTheContent(): void
    {
        $image = ['image' => self::HOST . '/a.png', 'imageWidth' => 640, 'imageHeight' => 360];

        // An avatar or the image of the forum, a small image, an image of an unknown size, no image.
        $this->assertSame('summary', self::byName(KunenaSocialMeta::tags($image))['twitter:card'][0]);
        $this->assertSame('summary', self::byName(KunenaSocialMeta::tags(['largeImage' => true, 'imageWidth' => 200] + $image))['twitter:card'][0]);
        $this->assertSame('summary', self::byName(KunenaSocialMeta::tags(['largeImage' => true, 'imageWidth' => 0] + $image))['twitter:card'][0]);
        $this->assertSame('summary', self::byName(KunenaSocialMeta::tags(['largeImage' => true]))['twitter:card'][0]);
    }

    public function testAnEmptyTagIsLeftOut(): void
    {
        $tags = self::byName(KunenaSocialMeta::tags(['url' => self::HOST . '/x', 'title' => 'Private']));

        $this->assertSame(['og:type', 'og:url', 'og:title', 'twitter:card', 'twitter:title'], array_keys($tags));
    }

    public function testTheTagsOfAProfile(): void
    {
        $tags = self::byName(KunenaSocialMeta::tags(['type' => 'profile', 'title' => 'Jane', 'username' => 'Jane', 'gender' => 'female']));

        $this->assertSame(['profile', 'property'], $tags['og:type']);
        $this->assertSame(['Jane', 'property'], $tags['profile:username']);
        $this->assertSame(['female', 'property'], $tags['profile:gender']);
        $this->assertArrayNotHasKey('article:published_time', $tags);

        // An unknown gender is no gender (the text of the language was given).
        $this->assertArrayNotHasKey('profile:gender', self::byName(KunenaSocialMeta::tags(['type' => 'profile', 'gender' => 'unknown'])));
    }

    public function testALongDescriptionIsCutAtAWord(): void
    {
        $tags = self::byName(KunenaSocialMeta::tags(['description' => str_repeat('abcdefghi ', 50)]));

        $this->assertLessThanOrEqual(300, mb_strlen($tags['og:description'][0]));
        $this->assertStringEndsWith('abcdefghi…', $tags['og:description'][0]);
    }

    public function testTheSocialTags(): void
    {
        foreach (['og:title', 'twitter:card', 'article:section', 'profile:gender', 'OG:image'] as $name) {
            $this->assertTrue(KunenaSocialMeta::isSocialTag($name), $name);
        }

        foreach (['robots', 'description', 'og', 'keywords'] as $name) {
            $this->assertFalse(KunenaSocialMeta::isSocialTag($name), $name);
        }
    }

    public function testTheSizeOfAnImageOfTheSite(): void
    {
        $this->assertSame([640, 360], KunenaSocialMeta::imageSize(self::HOST . '/site/media/kunena/attachments/large%20image.png?v=2', $this->root));
        $this->assertSame([100, 80], KunenaSocialMeta::imageSize('/site/media/kunena/attachments/small.png', $this->root));
        $this->assertSame([100, 80], KunenaSocialMeta::imageSize('media/kunena/attachments/small.png', $this->root));
    }

    public function testNoSizeOfAnImageOfAnotherSiteOrOutsideTheSite(): void
    {
        $this->assertSame([0, 0], KunenaSocialMeta::imageSize('https://other.test/site/media/kunena/attachments/small.png', $this->root));
        $this->assertSame([0, 0], KunenaSocialMeta::imageSize(self::HOST . '/site/../kunena-outside.png', $this->root));
        $this->assertSame([0, 0], KunenaSocialMeta::imageSize(self::HOST . '/site/media/%2e%2e/%2e%2e/%2e%2e/kunena-outside.png', $this->root));
        $this->assertSame([0, 0], KunenaSocialMeta::imageSize(self::HOST . '/site/media/kunena/attachments/missing.png', $this->root));
        $this->assertSame([0, 0], KunenaSocialMeta::imageSize(self::HOST . '/site/media/kunena/attachments', $this->root));
        $this->assertSame([0, 0], KunenaSocialMeta::imageSize('', $this->root));
    }

    /**
     * A site without search engine friendly addresses has the page in the parameters: without them every shared topic had the
     * address of the home page of the site.
     */
    public function testTheAddressOfAPageKeepsTheParametersWhichNameIt(): void
    {
        $this->assertTrue(method_exists(KunenaSocialMeta::class, 'pageUrl'));

        $url = self::HOST . '/index.php?option=com_kunena&view=topic&catid=3&id=9&Itemid=5';

        $this->assertSame($url, KunenaSocialMeta::pageUrl(new Uri($url . '&limitstart=20&utm_source=mail&id2[]=1')));
        $this->assertSame(self::HOST . '/forum/main/9-topic', KunenaSocialMeta::pageUrl(new Uri(self::HOST . '/forum/main/9-topic?start=6&fbclid=x')));
        $this->assertSame(self::HOST . '/index.php?view=topic', KunenaSocialMeta::pageUrl(new Uri(self::HOST . '/index.php?view=topic&id[]=9')));
    }

    /**
     * Every page of the forum with these tags takes its address from pageUrl(): Uri::current() has no parameters.
     */
    public function testNoPageTakesTheAddressWithoutItsParameters(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/site/src/Controller'), FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $this->assertStringNotContainsString('Uri::current()', (string) file_get_contents($file->getPathname()), $file->getPathname());
        }
    }

    /**
     * The canonical address of a page has no query, but on a site without search engine friendly addresses the page is in it: every topic
     * had the address of the home page.
     */
    public function testTheCanonicalAddressNamesThePage(): void
    {
        $this->requireJoomla();

        foreach (['src/site/src/Controller/Topic/Item/TopicItemDisplay.php', 'src/site/src/Controller/Topic/Form/Reply/TopicFormReplyDisplay.php', 'src/libraries/kunena/src/Controller/Application/Display.php'] as $file) {
            $this->assertStringContainsString('KunenaSocialMeta::canonicalUrl(', Files::read($file));
        }

        $this->assertSame('/forum/general/12-topic', KunenaSocialMeta::canonicalUrl('/forum/general/12-topic?us=search&amp;utm_source=x'));
        $this->assertSame('/forum/general/12-topic', KunenaSocialMeta::canonicalUrl('/forum/general/12-topic'));
        $this->assertSame('', KunenaSocialMeta::canonicalUrl(null));
        $this->assertSame(
            '/index.php?option=com_kunena&amp;view=topic&amp;catid=3&amp;id=12&amp;Itemid=101',
            KunenaSocialMeta::canonicalUrl('/index.php?option=com_kunena&amp;view=topic&amp;catid=3&amp;id=12&amp;utm_source=x&amp;Itemid=101'),
        );
    }
}
