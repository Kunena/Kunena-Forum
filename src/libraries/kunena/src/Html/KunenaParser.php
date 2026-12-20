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
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Registry\Registry;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use stdClass;

/**
 * Class KunenaHtmlParser
 *
 * @since   Kunena 6.0
 */
abstract class KunenaParser
{
    /**
     * @var     null
     * @since   Kunena 6.0
     */
    public static $emoticons = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static $relative = true;

    /**
     * @param   bool  $grayscale    grayscale deprecated parameter since K6.4
     * @param   bool  $emoticonbar  emoticonbar
     * @param   bool  $addPath      addPath
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getEmoticons($grayscale = false, $emoticonbar = false, $addPath = true): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->createQuery()
            ->select([$db->quoteName('code'), $db->quoteName('location', 'file')])
            ->from($db->quoteName('#__kunena_smileys'));

        if ($emoticonbar == true) {
            $query->where($db->quoteName('emoticonbar') . ' = 1');
        }

        $db->setQuery($query);

        try {
            $smilies = $db->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        $smileyArray = [];
        $template    = KunenaFactory::getTemplate();

        foreach ($smilies as $smiley) {
            $newstring = substr($smiley->file, -4);

            if ($newstring == '.svg') {
                $emoticon         = new stdClass();
                $emoticon->path   = $template->getSmileyPath($smiley->file);
                $emoticon->width  = 32;
                $emoticon->height = 32;
                $emoticon->type   = 'svg';
            } else {
                $smileyProperties = KunenaImage::getImageFileProperties($template->getSmileyPath($smiley->file));
                $emoticon         = new stdClass();
                $emoticon->path   = $template->getSmileyPath($smiley->file);
                $emoticon->width  = $smileyProperties->width;
                $emoticon->height = $smileyProperties->height;
                $emoticon->type   = $smileyProperties->type;
            }

            // We load all smileys in array, so we can sort them
            if ($addPath) {
                $smileyArray [$smiley->code] = $template->getSmileyPath($smiley->file);
            } else {
                $smileyArray [$smiley->code] = $smiley->file;
            }
        }

        if ($emoticonbar == 0) {
            // Don't sort when it's only for use in the emoticonbar
            array_multisort(array_keys($smileyArray), SORT_DESC, $smileyArray);
            reset($smileyArray);
        }

        return $smileyArray;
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
        if (!$txt) {
            return false;
        }

        if ($len && StringHelper::strlen($txt) > $len) {
            $txt = StringHelper::substr($txt, 0, $len) . ' ...';
        }

        $txt = self::escape($txt);
        $txt = preg_replace('/(\S{30})/u', '\1', $txt);
        $txt = self::prepareContent($txt, $target);

        return $txt;
    }

    /**
     * @param   string  $string  string
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public static function escape(string $string): string
    {
        return htmlspecialchars($string, ENT_COMPAT, 'UTF-8');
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
        $config       = KunenaFactory::getConfig()->getPlugin('plg_system_kunena');
        $events       = (int) $config->get('jcontentevents', false);
        $event_target = (array) $config->get('jcontentevent_target', []);

        $name   = '';
        $plugin = PluginHelper::getPlugin('content');

        foreach ($plugin as $value) {
            $name = \is_array($value->name);
        }

        if ($events && \in_array($target, $event_target)) {
            $row       = new stdClass();
            $row->text =& $content;

            // Run events
            $params = new Registry();
            $params->set('ksource', 'kunena');

            PluginHelper::importPlugin('content');
            Factory::getApplication()->triggerEvent('onContentPrepare', [$name, &$row, &$params, 0]);
            $content = $row->text;
        }

        return $content;
    }

    /**
     * @param   string  $txt      text
     * @param   null    $parent   parent
     * @param   int     $len      len
     * @param   string  $context  context
     * @param   string  $target   target
     *
     * @return  false|string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function parseBBCode($txt, $parent = null, $len = 0, $context = '', $target = 'message')
    {
        if (!$txt) {
            return false;
        }

        KunenaProfiler::getInstance() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        $bbcode         = KunenaBbcode::getInstance(self::$relative);
        $bbcode->parent = $parent;
        $bbcode->SetLimit($len);
        $bbcode->context = $context;
        $bbcode->SetPlainMode(false);
        $txt = $bbcode->Parse($txt);
        $txt = self::prepareContent($txt, $target);

        KunenaProfiler::getInstance() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $txt;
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
        if (!$txt) {
            return false;
        }

        $bbcode = KunenaBbcode::getInstance(self::$relative);
        $bbcode->SetLimit($len);
        $bbcode->SetPlainMode(true);
        $txt = $bbcode->Parse($txt);
        $txt = self::prepareContent($txt, $target);

        return $txt;
    }

    /**
     * Take the blocks of the tags (with their text) out of a BBCode text, like the parser hides them: the names of the tags in
     * any case, a block in a block of the same tag. The innermost blocks go first, until there is none left (a regular
     * expression which stops at the first closing tag left the text after an inner block, with the closing tag).
     *
     * @param   string    $txt   The text.
     * @param   string[]  $tags  The names of the tags, for example confidential and hide.
     *
     * @return  string
     *
     * @since   Kunena 6.4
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

        $names = implode('|', array_map(static fn ($tag) => preg_quote($tag, '/'), $tags));
        $first = null;
        $txt   = self::removeClosedBlocks($txt, '/^\[(?:(' . $names . ')[\s=\]]|\/(' . $names . ')\s*+\]|\/?(?:' . $names . ')\b)/iu', $first);

        // A block which is still open (never closed, or crossed with another block: [hide][confidential]x[/hide][/confidential]) is
        // hidden by the parser up to the end of the text: its text went into the API, the feeds and the excerpts as it was. The text
        // goes from its opening tag to the end (a little more than the page hides, never less). Only the blocks for some readers:
        // a tag of the media ([attachment] alone) is no block which hides the text after it.
        $secret = array_intersect($tags, ['confidential', 'hide', 'hidetext', 'private']);

        if (!$secret) {
            return $txt;
        }

        $secret = implode('|', array_map(static fn ($tag) => preg_quote($tag, '/'), $secret));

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
     * @return  string
     *
     * @since   Kunena 6.4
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
            $end    = $from + ($txt[$from] === '[' ? 1 : 0);
            $end    = $end + strcspn($txt, '[]', $end);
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
                    $open = $groups = [];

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
     * @param   string  $name    The name of the closing tag.
     * @param   int     $group   The place of the last group.
     * @param   array   $open    The opening tags which are not closed yet (name => places). The ones in the block are taken out.
     * @param   array   $rounds  The round in which a block goes, one after the last block in it (place => round). Only the rounds
     *                           which are higher than, or as high as, all the rounds behind them are kept: the others never count.
     *
     * @return  int|null  The place of the opening tag, null when the closing tag is for no tag of the group.
     *
     * @since   Kunena 6.4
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
     * @since   Kunena 6.4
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
        if (!$txt) {
            return false;
        }

        // The hidden parts go like the parser hides them: the names of the tags in any case, a block in a block. The text of [private]
        // is shown to nobody.
        $txt = self::removeBlocks($txt, ['confidential', 'hide', 'private']);
        $txt = preg_replace('/\[color(.*?)\](.*?)\[\/color\]/s', '', $txt);
        $txt = preg_replace('/\[spoiler\](.*?)\[\/spoiler\]/s', '', $txt);
        $txt = preg_replace('/\[code(.*?)\](.*?)\[\/code]/s', '', $txt);
        $txt = preg_replace('/\[attachment(.*?)\](.*?)\[\/attachment]/s', '', $txt);
        $txt = preg_replace('/\[attachment]/s', '', $txt);
        $txt = preg_replace('/\[article\](.*?)\[\/article]/s', '', $txt);
        $txt = preg_replace('/\[video(.*?)\](.*?)\[\/video]/s', '', $txt);
        $txt = preg_replace('/\[img(.*?)\](.*?)\[\/img]/s', '', $txt);
        $txt = preg_replace('/\[image]/s', '', $txt);
        $txt = preg_replace('/\[url(.*?)\](.*?)\[\/url]/s', '', $txt);
        $txt = preg_replace('/\[quote(.*?)\](.*?)\[\/quote]/s', '', $txt);
        $txt = preg_replace('/\[spoiler(.*?)\](.*?)\[\/spoiler]/s', '', $txt);
        $txt = preg_replace('/\[tweet(.*?)\](.*?)\[\/tweet]/s', '', $txt);
        $txt = preg_replace('/\[instagram(.*?)\](.*?)\[\/instagram]/s', '', $txt);
        $txt = preg_replace('/\[soundcloud(.*?)\](.*?)\[\/soundcloud]/s', '', $txt);
        $txt = preg_replace('/\[PRIVATE(.*?)\]/s', '', $txt);

        if (PluginHelper::isEnabled('content', 'emailcloak')) {
            $pattern     = "/[^@\s]*@[^@\s]*\.[^@\s]*/";
            $replacement = ' ';
            $txt         = preg_replace($pattern, $replacement, $txt);
        }

        $bbcode                   = KunenaBBCode::getInstance(self::$relative);
        $bbcode->autoLink_disable = 1;
        $bbcode->SetLimit($len);
        $bbcode->SetPlainMode(true);
        $bbcode->SetAllowAmpersand($html);
        $txt = $bbcode->Parse($txt);
        $txt = self::prepareContent($txt, $target);
        $txt = strip_tags($txt);

        if (!$html) {
            $txt = $bbcode->UnHTMLEncode($txt);
        }

        return $txt;
    }
}
