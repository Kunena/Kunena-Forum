<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Seo
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Seo;

\defined('_JEXEC') or die();

use Joomla\CMS\Uri\Uri;

/**
 * The Open Graph and X (Twitter) card tags of a page of the forum, as a list of [name, content, attribute] for
 * KunenaControllerDisplay::setMetaData(). The values are plain text: Joomla escapes them when it renders the head.
 *
 * @see     https://ogp.me
 * @see     https://developer.x.com/en/docs/x-for-websites/cards/overview/markup
 *
 * @since   Kunena 8.0
 */
abstract class KunenaSocialMeta
{
    /**
     * The smallest image of a large card of X (summary_large_image): a smaller one is shown as the small card.
     */
    public const int LARGE_WIDTH = 300;

    public const int LARGE_HEIGHT = 157;

    /**
     * The names of the tags which the switch "Open Graph and X card tags" of the configuration turns off.
     *
     * @param   string  $name  The name of a meta tag.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isSocialTag(string $name): bool
    {
        return (bool) preg_match('/^(?:og|twitter|article|profile):/i', $name);
    }

    /**
     * The canonical address of a page: its address without the query, which has the filters and the tracking parameters. On a site without
     * search engine friendly addresses the page itself is in the query: cut off, every topic told the search engines that it was a copy of
     * the home page.
     *
     * @param   string|null  $url  The address of the page, as KunenaRoute::_() gives it (with &amp;).
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function canonicalUrl(?string $url): string
    {
        $uri = new Uri(htmlspecialchars_decode((string) $url));

        return $uri->getVar('option') === null ? explode('?', trim((string) $url), 2)[0] : htmlspecialchars(self::pageUrl($uri));
    }

    /**
     * The address of a page for the sites which share it: without the page number, the filters and the tracking parameters. The
     * parameters which name the page stay: a site without search engine friendly addresses has the page in them, every shared
     * topic had the address of the home page.
     *
     * @param   Uri|null  $uri  The address of the request.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function pageUrl(?Uri $uri = null): string
    {
        $uri ??= Uri::getInstance();
        $url  = $uri->toString(['scheme', 'host', 'port', 'path']);
        $keep = array_intersect_key(
            $uri->getQuery(true),
            array_flip(['option', 'view', 'layout', 'mode', 'catid', 'id', 'userid', 'Itemid', 'lang'])
        );
        $keep = array_filter($keep, 'is_scalar');

        return $url . ($keep ? '?' . http_build_query($keep) : '');
    }

    /**
     * The tags of a page.
     *
     * @param   array  $page  title, description, url, type (website, article, profile), image (an absolute address),
     *                        imageWidth and imageHeight (0 when not known), imageAlt, largeImage (the image is the image of
     *                        the content, not an avatar nor the image of the forum: it may be a large card), siteName, and
     *                        the tags of the type: publishedTime, modifiedTime, section, author (article), username, gender
     *                        (male or female, profile).
     *
     * @return  array  A list of [name, content, attribute]; a tag without a value is left out.
     *
     * @since   Kunena 8.0
     */
    public static function tags(array $page): array
    {
        $page += [
            'title'         => '',
            'description'   => '',
            'url'           => '',
            'type'          => 'website',
            'image'         => '',
            'imageWidth'    => 0,
            'imageHeight'   => 0,
            'imageAlt'      => '',
            'largeImage'    => false,
            'siteName'      => '',
            'publishedTime' => '',
            'modifiedTime'  => '',
            'section'       => '',
            'author'        => '',
            'username'      => '',
            'gender'        => '',
        ];

        $title       = self::clean((string) $page['title']);
        $description = self::clean((string) $page['description'], 300);
        $image       = (string) $page['image'];
        $width       = max(0, (int) $page['imageWidth']);
        $height      = max(0, (int) $page['imageHeight']);
        $hasSize     = $width > 0 && $height > 0;
        $large       = $image !== '' && $page['largeImage'] && $hasSize && $width >= self::LARGE_WIDTH && $height >= self::LARGE_HEIGHT;

        $tags = [
            ['og:site_name', self::clean((string) $page['siteName']), 'property'],
            ['og:type', (string) $page['type'], 'property'],
            ['og:url', (string) $page['url'], 'property'],
            ['og:title', $title, 'property'],
            ['og:description', $description, 'property'],
            ['og:image', $image, 'property'],
        ];

        if ($image !== '' && $hasSize) {
            $tags[] = ['og:image:width', (string) $width, 'property'];
            $tags[] = ['og:image:height', (string) $height, 'property'];
        }

        if ($image !== '') {
            $tags[] = ['og:image:alt', self::clean((string) $page['imageAlt'] ?: $title), 'property'];
        }

        if ($page['type'] === 'article') {
            $tags[] = ['article:published_time', (string) $page['publishedTime'], 'property'];
            $tags[] = ['article:modified_time', (string) $page['modifiedTime'], 'property'];
            $tags[] = ['article:section', self::clean((string) $page['section']), 'property'];
            $tags[] = ['article:author', (string) $page['author'], 'property'];
        }

        if ($page['type'] === 'profile') {
            $tags[] = ['profile:username', self::clean((string) $page['username']), 'property'];
            $tags[] = ['profile:gender', \in_array($page['gender'], ['male', 'female'], true) ? $page['gender'] : '', 'property'];
        }

        $tags[] = ['twitter:card', $large ? 'summary_large_image' : 'summary', 'name'];
        $tags[] = ['twitter:title', $title, 'name'];
        $tags[] = ['twitter:description', $description, 'name'];
        $tags[] = ['twitter:image', $image, 'name'];

        if ($image !== '') {
            $tags[] = ['twitter:image:alt', self::clean((string) $page['imageAlt'] ?: $title), 'name'];
        }

        return array_values(array_filter($tags, static fn (array $tag): bool => $tag[1] !== ''));
    }

    /**
     * The width and the height of an image of the site (an address under the root of the site, or a path from it), or [0, 0]
     * when it is not a file of the site (an image of another site is not fetched).
     *
     * @param   string       $url   The address of the image.
     * @param   string|null  $root  The folder of the site (JPATH_SITE).
     *
     * @return  int[]  [width, height]
     *
     * @since   Kunena 8.0
     */
    public static function imageSize(string $url, ?string $root = null): array
    {
        $root ??= \defined('JPATH_SITE') ? JPATH_SITE : '';
        $path   = self::localPath($url, $root);

        if ($path === null) {
            return [0, 0];
        }

        $size = @getimagesize($path);

        return $size ? [(int) $size[0], (int) $size[1]] : [0, 0];
    }

    /**
     * The file of an address of the site, or null: an address of another site, a path which leaves the folder of the site, a
     * missing file.
     *
     * @param   string  $url   The address.
     * @param   string  $root  The folder of the site.
     *
     * @return  string|null
     *
     * A file under the folder of the site, never an address of another server nor a stream of PHP (for the taint analysis of Psalm).
     * @noinspection PhpUndefinedClassInspection The taint kinds of Psalm 7 (url_*), which PhpStorm reads as classes.
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_component
     *
     * @since   Kunena 8.0
     */
    public static function localPath(string $url, string $root): ?string
    {
        if ($url === '' || $root === '') {
            return null;
        }

        $relative = null;

        if (!preg_match('#^[a-z][a-z0-9+.-]*:|^//#i', $url)) {
            // A path of the site: from its root folder (Uri::root(true) is the folder of the site in the host).
            $base     = rtrim(Uri::root(true), '/');
            $path     = '/' . ltrim($url, '/');
            $relative = $base !== '' && str_starts_with($path, $base . '/') ? substr($path, \strlen($base)) : $path;
        } else {
            foreach ([Uri::root(), Uri::base()] as $prefix) {
                $prefix = rtrim((string) $prefix, '/') . '/';

                if (stripos($url, $prefix) === 0) {
                    $relative = substr($url, \strlen($prefix));
                    break;
                }
            }
        }

        if ($relative === null) {
            return null;
        }

        // No way out of the folder of the site ("..", a null byte). The folders of the site may be links (a development site),
        // so the path is checked by its parts, not by realpath().
        $relative = str_replace('\\', '/', rawurldecode((string) strtok($relative, '?#')));

        if ($relative === '' || str_contains($relative, "\0") || \in_array('..', explode('/', $relative), true)) {
            return null;
        }

        $file = rtrim($root, '/\\') . '/' . ltrim($relative, '/');

        return is_file($file) ? $file : null;
    }

    /**
     * A text on one line, cut at a word. It is plain text, which Joomla escapes: a "<" is part of it (strip_tags() cut the title "PHP 8
     * <Joomla 6: which one?" of a shared link).
     *
     * @param   string  $text    The text.
     * @param   int     $length  The most characters (0: all).
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function clean(string $text, int $length = 0): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($length > 0 && mb_strlen($text) > $length) {
            $cut  = mb_substr($text, 0, $length - 1);
            $word = mb_strrpos($cut, ' ');
            $text = rtrim($word > $length / 2 ? mb_substr($cut, 0, $word) : $cut, " ,.;:-") . '…';
        }

        return $text;
    }
}
