<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      HTML
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Html;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Event\Dispatcher;
use Joomla\Registry\Registry;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaMarkup;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use stdClass;

/**
 * Class KunenaHtmlParser
 *
 * @since   Kunena 6.0
 */
abstract class KunenaParser
{
    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    public static mixed $emoticons = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static mixed $relative = true;

    /**
     * Put the host in front of the root-relative URLs (one leading slash) of the double-quoted href and src attributes of
     * an HTML text. A reader outside the site (a feed) needs them absolute: Joomla puts the base URL with the folder of
     * the site in front of them, which already contain that folder.
     *
     * @param   string  $html  The HTML text.
     * @param   string  $host  The scheme, the host and the port, without a trailing slash, e.g. https://example.com.
     *
     * @since   Kunena 8.0
     */
    public static function absoluteUrls(string $html, string $host): string
    {
        return (string) preg_replace_callback(
            '/(\s(?:href|src)=")(\/(?!\/))/i',
            static fn ($matches): string => $matches[1] . $host . $matches[2],
            $html,
        );
    }

    /**
     * @param   string  $string  string
     *
     * @since   Kunena 6.0
     */
    public static function escape(string $string): string
    {
        return htmlspecialchars($string, ENT_COMPAT, 'UTF-8');
    }

    /**
     * @param   bool  $grayscale    grayscale deprecated parameter since K6.4
     * @param   bool  $emoticonbar  emoticonbar
     * @param   bool  $addPath      addPath
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getEmoticons($grayscale = false, $emoticonbar = false, $addPath = true): array
    {
        // The editors of a page (and the options of the scripts) ask for the same list: it is read once.
        static $cache = [];

        $cacheKey = (int) (bool) $grayscale . '-' . (int) (bool) $emoticonbar . '-' . (int) (bool) $addPath;

        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->createQuery()
            ->select([$db->quoteName('code'), $db->quoteName('location', 'file')])
            ->from($db->quoteName('#__kunena_smileys'));

        if ($emoticonbar) {
            $query->where($db->quoteName('emoticonbar') . ' = 1');
        }

        // The order of the backend, which the emoticon bar keeps
        $query->order([$db->quoteName('ordering') . ' ASC', $db->quoteName('id') . ' ASC']);

        $db->setQuery($query);

        $smilies = [];

        try {
            $smilies = $db->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        $smileyArray = [];
        $template    = KunenaFactory::getTemplate();

        foreach ($smilies as $smiley) {
            // The size of each picture was read here for nothing (never used): a smiley whose picture is not there (deleted by FTP,
            // a file of the folder which is no picture) threw, and every page with an editor was an error page.
            // We load all smileys in array, so we can sort them
            if ($addPath) {
                $smileyArray[$smiley->code] = $template->getSmileyPath($smiley->file);
            } else {
                $smileyArray[$smiley->code] = $smiley->file;
            }
        }

        if ($emoticonbar == 0) {
            // Don't sort when it's only for use in the emoticonbar
            array_multisort(array_keys($smileyArray), SORT_DESC, $smileyArray);
            reset($smileyArray);
        }

        return $cache[$cacheKey] = $smileyArray;
    }

    /**
     * @param   string               $txt      text
     * @param   object|null          $parent   parent
     * @param   integer|string|null  $len      len
     * @param   string               $context  context
     * @param   string               $target   target
     *
     * @return  false|string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function parseBBCode($txt, $parent = null, $len = 0, $context = '', $target = 'message')
    {
        // Not !$txt: "0" is a text too.
        if ((string) $txt === '') {
            return false;
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        $bbcode         = KunenaBBCode::getInstance(self::$relative);
        $bbcode->parent = $parent;
        $bbcode->SetLimit($len);
        $bbcode->context = $context;
        $bbcode->SetPlainMode(false);
        $txt = $bbcode->Parse($txt);
        $txt = self::prepareContent($txt, $target);

        // A message in an e-mail: an address of the site without its host (an emoticon, the profile of a mention, a link of the
        // router) points nowhere in a mail program, the emoticons were broken images and the mentions dead links.
        if ($context === 'subscription') {
            $txt = self::absoluteUrls((string) $txt, KunenaRoute::siteHost());
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return $txt;
    }

    /**
     * A text for a feed, which Joomla escapes. Without the control characters: XML has none, and one in a subject (copied from a PDF) broke the
     * whole feed.
     *
     * @param   string  $text   The text.
     * @param   bool    $title  A title: Joomla takes tags out of it, and "Price <5 euro - by: Tom" was "Price". A "<" with a space stays.
     *
     * @since   Kunena 8.0
     */
    public static function feedText(string $text, bool $title = false): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        return $title ? preg_replace('/<(?=\S)/', '< ', $text) : $text;
    }

    /**
     * An address for a feed. The letters of other languages (the option "Unicode Aliases") encoded: Joomla encodes each part of an address which
     * has them, with the "?" and the "#" in it, and the page and the post of the link were lost.
     *
     * @param   string  $url  The address.
     *
     * @since   Kunena 8.0
     */
    public static function feedLink(string $url): string
    {
        return preg_replace_callback('/[\x80-\xFF]+/', static fn (array $letters): string => rawurlencode($letters[0]), $url);
    }

    /**
     * @param   string  $txt     text
     * @param   int     $len     len
     * @param   string  $target  target
     *
     * @return  false|string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function parseText($txt, $len = 0, $target = 'title')
    {
        // Not !$txt: "0" is a text too.
        if ((string) $txt === '') {
            return false;
        }

        if ($len && StringHelper::strlen($txt) > $len) {
            $txt = StringHelper::substr($txt, 0, $len) . ' ...';
        }

        $txt = self::escape($txt);
        $txt = preg_replace('/(\S{30})/u', '\1', $txt);

        return self::prepareContent($txt, $target);
    }

    /**
     * @param   string  $txt     text
     * @param   int     $len     len
     * @param   string  $target  target
     *
     * @return  false|string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function plainBBCode(string $txt, $len = 0, $target = 'message')
    {
        // Not !$txt: "0" is a text too.
        if ($txt === '') {
            return false;
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        $bbcode = KunenaBBCode::getInstance(self::$relative);
        $bbcode->SetLimit($len);
        $bbcode->SetPlainMode(true);
        $txt = $bbcode->Parse($txt);
        $txt = self::prepareContent($txt, $target);

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return $txt;
    }

    /**
     * @param   string  $content  content
     * @param   string  $target   target
     *
     * @return  string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function &prepareContent(&$content, $target = 'body')
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        $params = self::contentPluginParams();

        if ($content && self::isContentTarget((string) $target)) {
            // The Joomla content plugins which were chosen: an empty list means all the enabled content plugins.
            $chosen = array_values(array_filter((array) $params->get('jcontentevent_plugins', [])));

            if ($chosen !== []) {
                $content = self::prepareContentWithPlugins($content, $params, 'kunena.contentprepare.' . $target, $chosen);
            } else {
                $content = HTMLHelper::_('content.prepare', $content, $params, 'kunena.contentprepare.' . $target);
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return $content;
    }

    /**
     * Do the Joomla content plugins run on a target ("Run plugins on" of the system plugin of Kunena, with the content plugins on)?
     *
     * @param   string  $target  The target (body, title, index_top...).
     *
     * @since   Kunena 8.0
     */
    public static function isContentTarget(string $target): bool
    {
        $params = self::contentPluginParams();

        // "Bodies" is the posts, and the header of a section belongs to the ones of the categories too (as it did before it had its own
        // target): the choices "body" and "section_headerdesc" did nothing.
        $targets = array_merge([$target], ['message' => ['body'], 'section_headerdesc' => ['category_headerdesc']][$target] ?? []);

        return (int) $params->get('jcontentevents', false) && array_intersect($targets, (array) $params->get('jcontentevent_target', [])) !== [];
    }

    /**
     * The settings of the system plugin of Kunena. The plugin may be disabled or missing: getPlugin() has no object to give then.
     *
     * @since   Kunena 8.0
     */
    private static function contentPluginParams(): Registry
    {
        $plugin = PluginHelper::getPlugin('system', 'kunena');

        return new Registry($plugin->params ?? null);
    }

    /**
     * Run only the chosen Joomla content plugins on the text. They are loaded in a dispatcher of their own (once for
     * the request), so the other content plugins which may be loaded in the one of the application do not run.
     *
     * @param   string    $text     The text.
     * @param   Registry  $params   The parameters for the plugins.
     * @param   string    $context  The context of the event.
     * @param   string[]  $plugins  The names (elements) of the content plugins to run.
     *
     * @since   Kunena 8.0
     */
    protected static function prepareContentWithPlugins(string $text, Registry $params, string $context, array $plugins): string
    {
        static $dispatchers = [];

        $key = implode(',', $plugins);

        if (!isset($dispatchers[$key])) {
            $dispatchers[$key] = new Dispatcher();

            foreach ($plugins as $name) {
                PluginHelper::importPlugin('content', $name, true, $dispatchers[$key]);
            }
        }

        $article       = new stdClass();
        $article->text = $text;

        $dispatchers[$key]->dispatch('onContentPrepare', new ContentPrepareEvent('onContentPrepare', [
            'context' => $context,
            'subject' => $article,
            'params'  => $params,
            'page'    => 0,
        ]));

        return (string) $article->text;
    }

    /**
     * Take the blocks of the tags (with their text) out of a BBCode text, like the parser hides them: the names of the tags in
     * any case, a block in a block of the same tag. The innermost blocks go first, until there is none left (a regular
     * expression which stops at the first closing tag left the text after an inner block, with the closing tag).
     *
     * @param   string    $txt   The text.
     * @param   string[]  $tags  The names of the tags, for example confidential and hide.
     *
     * @since   Kunena 8.0
     */
    public static function removeBlocks(string $txt, array $tags): string
    {
        // [hidetext] is [hide] for the parser (the button "Hide text" of SCEditor wrote it): it goes with it.
        if (\in_array('hide', $tags, true) && !\in_array('hidetext', $tags, true)) {
            $tags[] = 'hidetext';
        }

        // PCRE cannot read a text which is not UTF-8: nothing of it is shown.
        if (!preg_match('//u', $txt)) {
            return '';
        }

        // The parser drops the control characters, also in the name of a tag: the page hid the text of such a [hide], and the API and
        // the feeds gave it.
        $txt = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $txt);

        $names = implode('|', array_map(static fn (string $tag): string => preg_quote($tag, '/'), $tags));
        $first = null;
        $txt   = self::removeClosedBlocks($txt, '/^\[(?:(' . $names . ')[\s=\]]|\/(' . $names . ')\s*+\]|\/?(?:' . $names . ')\b)/iu', $first);

        // A block which is still open (never closed, or crossed with another block: [hide][confidential]x[/hide][/confidential]) is
        // hidden by the parser up to the end of the text: its text went into the API, the feeds and the excerpts as it was. The text
        // goes from its opening tag to the end (a little more than the page hides, never less). Only the blocks for some readers:
        // a tag of the media ([attachment] alone) is no block which hides the text after it.
        $secret = array_intersect($tags, ['confidential', 'hide', 'hidetext', 'private']);

        if ($secret === []) {
            return $txt;
        }

        $secret = implode('|', array_map(static fn (string $tag): string => preg_quote($tag, '/'), $secret));

        // A closing tag which is left behind a block: the block was closed too early, by a closing tag which is text for the parser
        // ([hide]Use [code][/hide][/code] and the password[/hide]), and the rest of its text was given. Only the parser knows which
        // closing tags are text, so all between the first block and the last closing tag goes (in such a text also what is open).
        if ($first !== null && preg_match_all('/\[\/(?:' . $secret . ')[\s\\\\]*+\]/iu', $txt, $closing, PREG_OFFSET_CAPTURE, $first)) {
            [$tag, $place] = end($closing[0]);
            $txt           = substr($txt, 0, $first) . substr($txt, $place + \strlen($tag));
        }

        // (*COMMIT) ends the search at an opening tag without a ] behind it: no whole tag comes after it, and each next opening tag
        // would read the rest of the text again to find that out.
        return (string) preg_replace('/\[(?:' . $secret . ')(?:[\s=][^\]]*+(*COMMIT))?\].*$/isu', '', $txt);
    }

    /**
     * Take the closed blocks of some tags (with their text) out of a BBCode text: the innermost blocks first, then the blocks which
     * are the innermost ones without them, until there is none left. The result is that of an expression which takes out one level
     * each time, but the text is read once, however deep the blocks are nested: the expression read the whole text again for each
     * level, and one post of thousands of nested tags kept the server busy.
     *
     * @param   string  $txt  The text.
     * @param   string  $tag  The expression of a tag at the start of a text. Group 1 is the name of an opening tag (the match ends
     *                        with the character behind the name), group 2 the name of a closing tag (the match ends with its ]).
     *                        No block goes over a tag which matches without a name.
     * @param   int|null  $first  Gives the place in the result where the first block was, null when there was none.
     *
     * @since   Kunena 8.0
     */
    public static function removeClosedBlocks(string $txt, string $tag, ?int &$first = null): string
    {
        // The blocks to take out: place => end.
        $blocks = [];

        // What is still open, see closeBlock(). A tag which nothing closes is a group without an opening tag.
        $open   = [];
        $groups = [];
        $rounds = [];

        // In the brackets of an opening tag: up to the ] only other opening tags count.
        $inside = false;

        // A tag which a block cuts off goes on behind the block: [hi[hide]x[/hide]de]. The part in front of the block and its place;
        // the parts which are followed by a [ are kept for the block which may start there (place of the [ => place and part).
        $part   = '';
        $place  = 0;
        $parts  = [];
        $length = \strlen($txt);

        for ($from = 0; $from < $length; $from = $to) {
            // The text in pieces: up to the next [ or with the next ].
            $end = $from + ($txt[$from] === '[' ? 1 : 0);
            $end += strcspn($txt, '[]', $end);
            $closed = $end < $length && $txt[$end] === ']';
            $to     = $closed ? $end + 1 : $end;
            $piece  = substr($txt, $from, $to - $from);
            $start  = $from;

            if ($part !== '' && $piece[0] === '[') {
                $parts[$from] = [$place, $part];
            } elseif ($part !== '') {
                $start = $place;
                $piece = $part . $piece;

                // The part alone ([hide) was a tag which nothing closes.
                if ($groups && end($groups) === $start) {
                    array_pop($groups);
                }
            }

            $found  = $piece[0] === '[' && preg_match($tag, $piece, $names);
            $opens  = $found ? mb_convert_case($names[1] ?? '', MB_CASE_FOLD, 'UTF-8') : '';
            $closes = $found ? mb_convert_case($names[2] ?? '', MB_CASE_FOLD, 'UTF-8') : '';
            $part   = $start < $from && !$closed && $opens === '' ? self::partOfTag($piece) : '';

            if ($opens !== '') {
                if (!$inside) {
                    $groups[] = $start;
                }

                $open[$opens][] = $start;
                $inside         = !$closed;
            } elseif ($inside) {
                $inside = !$closed;
            } elseif ($found && $closes === '') {
                $groups[] = $start;
            } elseif ($found && $groups) {
                // A closing tag (without an open block it is text).
                $group = end($groups);
                $start = self::closeBlock($closes, $group, $open, $rounds);

                // The closing tag of another block: the blocks around it are never closed.
                if ($start === null) {
                    $open   = [];
                    $groups = [];

                    continue;
                }

                // The blocks in this block go with it.
                while ($blocks && array_key_last($blocks) > $start) {
                    array_pop($blocks);
                }

                if (isset($parts[$start])) {
                    [$place, $part] = $parts[$start];
                    unset($parts[$start]);
                } elseif ($start > 0) {
                    // From the last [ in front of the block: with a ] behind it, also the one of another block, it is no part of a tag.
                    $place = (int) strrpos($txt, '[', $start - $length - 1);
                    $part  = substr($txt, $place, $start - $place);
                    $part  = preg_match($tag, $part, $names) && ($names[1] ?? '') !== '' ? '' : self::partOfTag($part);
                }

                $blocks[$start] = $to;

                // The opening tags of the group in front of the block go on to the next ].
                $inside = $start > $group;

                if (!$inside) {
                    array_pop($groups);
                }
            }
        }

        $kept  = '';
        $from  = 0;
        $first = array_key_first($blocks);

        foreach ($blocks as $start => $end) {
            $kept .= substr($txt, $from, $start - $from);
            $from  = $end;
        }

        return $kept . substr($txt, $from);
    }

    /**
     * The opening tag of a closing tag in removeClosedBlocks(). Opening tags which end with the same ] ([hide=[private]) are a group:
     * the closing tag is for the first one with its name in the last group. An opening tag which is cut off by a block is whole only
     * after the round of that block: in [hide=[private]x[/private] [hide]y[/hide] the closing tag is for the second [hide].
     *
     * @param   string                $name    The name of the closing tag.
     * @param   int                   $group   The place of the last group.
     * @param   array<string, int[]>  $open    The opening tags which are not closed yet (name => places). The ones in the block are taken out.
     * @param   array                 $rounds  The round in which a block goes, one after the last block in it (place => round). Only the rounds
     *                                         which are higher than, or as high as, all the rounds behind them are kept: the others never count.
     *
     * @return  int|null  The place of the opening tag, null when the closing tag is for no tag of the group.
     *
     * @since   Kunena 8.0
     */
    private static function closeBlock(string $name, int $group, array &$open, array &$rounds): ?int
    {
        $last = empty($open[$name]) ? -1 : end($open[$name]);

        if ($last < $group) {
            return null;
        }

        $round = 1;

        while ($rounds && (array_key_last($rounds) > $last || end($rounds) < $round)) {
            $round = max($round, array_pop($rounds) + 1);
        }

        $first = max($group, array_key_last($rounds) ?? 0);

        do {
            $start = array_pop($open[$name]);
        } while ($open[$name] && end($open[$name]) >= $first);

        foreach ($open as &$places) {
            while ($places && end($places) > $start) {
                array_pop($places);
            }
        }

        unset($places);

        $rounds[$start] = $round;

        return $start;
    }

    /**
     * The part of a tag which a piece of a text is, when the text behind it can make a tag of it: [hi, [/hide. One space at its end is
     * enough to know the tag: a closing tag may have any number of them, and each block in them would read them again.
     *
     * @param   string  $piece  The piece, without a ].
     *
     * @return  string  Empty when it is no part of a tag.
     *
     * @since   Kunena 8.0
     */
    private static function partOfTag(string $piece): string
    {
        return preg_match('/^(\[[^\s\[\]]{0,64}+\s?)\s*+$/Du', $piece, $part) ? $part[1] : '';
    }

    /**
     * @param   string  $txt     text
     * @param   int     $len     len
     * @param   bool    $html    html
     * @param   string  $target  target
     *
     * @return  false|string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function stripBBCode(string $txt, $len = 0, $html = true, $target = 'message')
    {
        // Not !$txt: "0" is a text too.
        if ($txt === '') {
            return false;
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        // The text of [private] is shown to nobody: the block goes in any case of the name of the tag (the parser in the plain
        // mode drops it, not after the opening tag [PRIVATE] was taken out below).
        $txt = self::removeBlocks($txt, ['confidential', 'hide', 'private']);

        // The quotes, the code and the images of Markdown and HTML are left out too: they were BBCode only when the text was parsed, after the
        // blocks below were taken out, so an answer to a long quote had the text of the quote as its excerpt.
        $config   = KunenaFactory::getConfig();
        $markdown = !empty($config->enableMarkdown);
        $markup   = !empty($config->enableHtml);

        if ($markdown || $markup) {
            $txt = self::removeBlocks(KunenaMarkup::toBBCode($txt, $markdown, $markup), ['confidential', 'hide', 'private']);
        }

        // The blocks which an excerpt leaves out: quotes, code, spoilers and the media. The codes of the emoticons go when the text
        // is parsed (withoutEmoticons): only the parser knows where the page shows one. The text in [color] and [url] is shown on
        // the page, so it stays (the parser in the plain mode keeps the text, or the address of a link without text): taking the
        // whole block out left the tooltip and the description of a topic empty when the post was in colour or started with a
        // link. removeBlocks() takes the names in any case and a block in a block of the same tag (the regular expressions here
        // left the text of [QUOTE] and [SPOILER], and the text after a quote in a quote).
        $txt = self::removeBlocks($txt, ['spoiler', 'code', 'attachment', 'file', 'article', 'video', 'img', 'quote', 'tweet', 'instagram', 'soundcloud', 'map', 'ebay', 'tableau']);
        $txt = preg_replace('/\[(?:attachment|image)\]/i', '', $txt);
        $txt = preg_replace('/\[PRIVATE(.*?)\]/s', '', $txt);

        if (PluginHelper::isEnabled('content', 'emailcloak')) {
            // The address only: a link with an "@" in it (https://medium.com/@name/post) is none, and what is next to an address ("(a@b.nl),")
            // stays.
            $pattern     = '~https?://[^\s\[\]<>"]+(*SKIP)(*FAIL)|[\w.+\x80-\xff-]++@[\w\x80-\xff-]++(?:\.[\w\x80-\xff-]++)++~';
            $replacement = ' ';
            $txt         = preg_replace($pattern, $replacement, $txt);
        }

        $bbcode                   = KunenaBBCode::getInstance(self::$relative);
        $bbcode->autoLink_disable = 1;
        $bbcode->withoutEmoticons = true;
        $bbcode->SetLimit($len);
        $bbcode->SetPlainMode(true);
        $bbcode->SetAllowAmpersand($html);
        $bbcode->converted = $markdown || $markup;
        $txt               = $bbcode->Parse($txt);
        $txt               = self::prepareContent($txt, $target);
        $txt               = strip_tags($txt);

        // A tag which is empty without its emoticon ([b]:)[/b]) leaves the blanks around it.
        $txt = trim(preg_replace('/ {2,}/', ' ', $txt));

        if (!$html) {
            $txt = $bbcode->UnHTMLEncode($txt);
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return $txt;
    }

    /**
     * Take the web addresses (also those without a scheme) out of a text (www.example.org, example.org/page), for the users who may not post links.
     *
     * Only the address goes: dots alone are no address ("Thanks... it works"), and the words behind it stay. The address is looked for at
     * the start of a run of its characters (and behind two dots) only: it is found there, or nowhere in the run (a long run was read again from each letter).
     *
     * @param   string  $text  The text.
     *
     * @since   Kunena 8.0
     */
    public static function removeAddresses(string $text): string
    {
        return (string) preg_replace('~(?:https?://|(?<![\da-z.-])\.*|(?<=\.\.))(?:[\da-z-]+\.)+[a-z]{2,24}(?![\da-z-])(?:[/?#:][^\s()\[\]<>"]*)?~i', '', $text);
    }
}
