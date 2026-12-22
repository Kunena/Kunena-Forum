<?php

/**
 * Kunena Component
 *
 * @package    Kunena.Framework
 * @subpackage Icons
 *
 * @copyright  Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link       https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Icons;

\defined('_JEXEC') or die();

use DOMDocument;
use Kunena\Forum\Libraries\Tools\KunenaTopicIcons;

/**
 * Class KunenaSvgIcons
 *
 * @since   Kunena 6.0
 */
class KunenaSvgIcons
{
    /**
     * The markup of the icons which were loaded in this request: an icon is read and parsed once, not for every button of every
     * message (a topic page asks for the same few icons hundreds of times).
     *
     * @var    string[]
     * @since  Kunena 8.0
     */
    private static array $loaded = [];

    /**
     * Class load svg icon.
     *
     * @param   string  $svgname  Name of SVG file to load
     * @param   string  $group    Load the svg location
     * @param   string  $iconset  Load iconset when topicIcons
     *
     * @return string
     *
     * @since   Kunena 6.0
     */
    public static function loadsvg(string $svgname, string $group = 'default', string $iconset = 'default'): string
    {
        if (empty($svgname)) {
            return '';
        }

        $key = $group . '|' . $iconset . '|' . $svgname;

        return self::$loaded[$key] ??= self::read($svgname, $group, $iconset);
    }

    /**
     * The icons which are on a page more than once are defined once: each copy becomes a reference (<use>) to a symbol, and the
     * symbols are in one hidden SVG at the end. The index of a forum with 500 categories had the same folder icon 502 times (357 KB
     * of its 914 KB of HTML were copies of 15 icons), which the browser parsed and kept as elements.
     *
     * An icon is left as it is when it has ids, definitions, styles, a title or another SVG in it, or no viewBox: a copy of those
     * could not be a plain reference. Also when its viewBox does not start at 0 0 (female.svg starts at 1582.8676 -62.4635): the
     * <use> draws the symbol from 0,0 of the copy, so such an icon moved, or fell outside the picture.
     *
     * @param   string  $html  The HTML of the page of the forum.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function sprite(string $html): string
    {
        if (!preg_match_all('#<svg\b([^>]*)>(.*?)</svg>#s', $html, $matches, PREG_SET_ORDER)) {
            return $html;
        }

        $copies = [];

        foreach ($matches as $match) {
            $copies[$match[0]] = ($copies[$match[0]] ?? 0) + 1;
        }

        $symbols = [];
        $uses    = [];

        foreach ($matches as [$svg, $attributes, $inner]) {
            if (isset($uses[$svg]) || $copies[$svg] < 2 || !preg_match('/\sviewBox="([^"]*)"/', $attributes, $viewBox)) {
                continue;
            }

            if (!preg_match('/^\s*[+-]?(?:0+\.?0*|\.0+)[\s,]+[+-]?(?:0+\.?0*|\.0+)[\s,]/', $viewBox[1] . ' ')) {
                continue;
            }

            if (preg_match('/<(svg|defs|style|script|title|use|symbol|foreignObject|linearGradient|radialGradient|clipPath|mask|pattern|filter)\b|\sid\s*=/i', $attributes . $inner)) {
                continue;
            }

            $id           = 'ksvg-' . substr(md5($svg), 0, 12);
            $symbols[]    = '<symbol id="' . $id . '" viewBox="' . $viewBox[1] . '">' . $inner . '</symbol>';
            $uses[$svg]   = '<svg' . $attributes . '><use href="#' . $id . '"></use></svg>';
        }

        if (!$uses) {
            return $html;
        }

        return strtr($html, $uses) . '<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false" style="display:none">'
            . implode('', $symbols) . '</svg>';
    }

    /**
     * Are the icons of this page defined once (sprite())? Only on an HTML page which is opened as a page: JSON, raw and feeds stay as
     * they are, and so does a page which a script fetches (X-Requested-With) to take a part of it into the open page (the refresh,
     * the filters and the pages of the lists of topics and of the index, the filters of the moderation log). That part would refer to
     * symbols which are at the end of the fetched page, not in the open one, and its icons would be empty.
     *
     * @param   string  $documentType   The type of the document of the request.
     * @param   string  $requestedWith  The header X-Requested-With of the request.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function spritesPage(string $documentType, string $requestedWith): bool
    {
        return $documentType === 'html' && $requestedWith === '';
    }

    /**
     * Read the markup of an icon from its file.
     *
     * @param   string  $svgname  Name of SVG file to load
     * @param   string  $group    Load the svg location
     * @param   string  $iconset  Load iconset when topicIcons
     *
     * @return  string  The svg element, or an empty string when the file cannot be read.
     *
     * @since   Kunena 8.0
     */
    private static function read(string $svgname, string $group, string $iconset): string
    {
        // The name of one folder of the icon sets, as a category keeps it ("/default" of the old versions is "default").
        $iconset = KunenaTopicIcons::setName($iconset);

        if ($group == 'default') {
            $file = JPATH_SITE . '/media/kunena/core/svg/' . $svgname;
        } elseif ($group == 'social') {
            $file = JPATH_SITE . '/media/kunena/core/images/social/' . $svgname;
        } elseif ($group == 'systemtopicIcons') {
            $file = JPATH_SITE . '/media/kunena/topic_icons/' . $iconset . '/system/svg/' . $svgname;

            if (!file_exists($file . '.svg')) {
                $file = JPATH_SITE . '/media/kunena/core/svg/' . $svgname;
            }
        } elseif ($group == 'usertopicIcons') {
            $file = JPATH_SITE . '/media/kunena/topic_icons/' . $iconset . '/user/svg/' . $svgname;

            if (!file_exists($file . '.svg')) {
                $file = JPATH_SITE . '/media/kunena/core/svg/' . $svgname;
            }
        } else {
            $file = JPATH_SITE . '/' . $group . $svgname;
        }

        $iconfile = new DOMDocument();

        if ($iconfile->load($file . '.svg')) {
            return $iconfile->saveHTML($iconfile->getElementsByTagName('svg')[0]);
        }

        return '';
    }
}
