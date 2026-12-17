<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Html
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Html;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\Config\KunenaConfig;

/**
 * The images and the files which are hidden from the guests ("Show Images for Guests" and "Show Attachments for Guests" set to No), in
 * the text of a message as it is stored. The BBCode parser hides them on the page. Where a guest gets the stored text (the REST API, a
 * feed without HTML, the edit history, the quote in his editor) it had their addresses and names.
 *
 * Text is only taken out, never converted: what is left is the text of the member. In a text which is no good BBCode a little more goes
 * than the page hides.
 *
 * @since   Kunena 8.0
 */
final class KunenaGuestMedia
{
    /**
     * Take the images and the files which are hidden from the guests out of a stored text. Only for a text which a guest gets.
     *
     * @param   string  $text  The text (BBCode, and Markdown or HTML when the forum has it on).
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function remove(string $text): string
    {
        $config = KunenaConfig::getInstance();
        $images = !$config->showImgForGuest;
        $files  = !$config->showFileForGuest;

        if ((!$images && !$files) || $text === '') {
            return $text;
        }

        // PCRE cannot read a text which is not UTF-8: nothing of it is shown, as KunenaParser::removeBlocks() does.
        if (!preg_match('//u', $text)) {
            return '';
        }

        // The parser drops the control characters, also in the name of a tag.
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        // An example in a block of code stays apart from the text around it: "[code][img][/code]" begins no image which ends after it.
        $parts = preg_split('~(\[code\b[^\[\]]*+\]|\[/code\s*+\])~i', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $part = self::removeTags($part, $images, $files);

                if ($images && $config->enableHtml) {
                    $part = self::removeHtmlImages($part);
                }

                if ($images && $config->enableMarkdown) {
                    $part = self::removeMarkdownImages($part);
                }

                $parts[$i] = $part;
            }
        }

        return implode('', $parts);
    }

    /**
     * Whether an attachment is hidden from the guests.
     *
     * @param   KunenaAttachment|null  $attachment  The attachment, null when only its name is known.
     * @param   string                 $name        The name in the text: for a tag without a (known) attachment its extension counts.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function hides(?KunenaAttachment $attachment, string $name = ''): bool
    {
        $config = KunenaConfig::getInstance();

        return self::isImage($attachment, $name) ? !$config->showImgForGuest : !$config->showFileForGuest;
    }

    /**
     * Whether an attachment is an image.
     *
     * @param   KunenaAttachment|null  $attachment  The attachment, null when only its name is known.
     * @param   string                 $name        The name in the text.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isImage(?KunenaAttachment $attachment, string $name = ''): bool
    {
        return $attachment?->exists() ? $attachment->isImage() : (bool) preg_match('/\.(?:jpe?g|jpe|png|gif|webp|avif|bmp|svg|heic|tiff?)\s*$/i', $name);
    }

    /**
     * The tags [img], [file] and [attachment]: from the opening tag to the first closing tag, as the parser reads them. Of a tag without
     * its partner the word next to it goes too: an address or a name which the parser may have read in another way.
     *
     * @param   string  $text    The text.
     * @param   bool    $images  The images are hidden.
     * @param   bool    $files   The files are hidden.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private static function removeTags(string $text, bool $images, bool $files): string
    {
        $names = implode('|', array_filter([$images ? 'img' : '', $files ? 'file' : '', 'attachment']));

        // A backslash before the bracket is an escape of Markdown, which makes a tag of it.
        if (!preg_match_all('~\[\s*+(/?)(' . $names . ')(?![\w-])~i', $text, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return $text;
        }

        // The closing tags of each name, in the order of the text.
        $closing = [];

        foreach ($tags as $tag) {
            if ($tag[1][0] !== '') {
                $closing[strtolower($tag[2][0])][] = $tag[0][1];
            }
        }

        $kept = '';
        $from = 0;

        foreach ($tags as $tag) {
            // With PREG_OFFSET_CAPTURE each match is an array of its text and its offset.
            /** @noinspection SuspiciousAssignmentsInspection */
            [$opening, $start] = $tag[0];

            // In a block which is gone already.
            if ($start < $from) {
                continue;
            }

            $name = strtolower($tag[2][0]);

            if ($tag[1][0] !== '') {
                // A closing tag without an opening tag.
                $kept .= preg_replace('/(?<!\S)\S++\s*+$/D', '', substr($text, $from, $start - $from));
                $from  = self::endOfTag($text, $start);

                continue;
            }

            while (!empty($closing[$name]) && $closing[$name][0] < $start) {
                array_shift($closing[$name]);
            }

            $kept .= substr($text, $from, $start - $from);

            if (empty($closing[$name])) {
                // An opening tag which is never closed.
                $from  = self::endOfTag($text, $start);
                $from += strcspn($text, " \t\r\n[", $from);

                continue;
            }

            $from  = self::endOfTag($text, $closing[$name][0]);
            $block = substr($text, $start, $from - $start);
            $kept .= self::shownBlock($name, $block, \strlen($opening));
        }

        return $kept . substr($text, $from);
    }

    /**
     * What a guest may see of the block of a tag: the emoticons (the editor stores them as an image), and an attachment of the kind which
     * is shown to the guests.
     *
     * @param   string  $name   The name of the tag.
     * @param   string  $block  The block, from its opening tag with its closing tag.
     * @param   int     $value  The place behind the name in the opening tag.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private static function shownBlock(string $name, string $block, int $value): string
    {
        $bracket = strpos($block, ']');
        $content = $bracket === false ? '' : trim(substr($block, $bracket + 1, max(0, strrpos($block, '[') - $bracket - 1)));

        if ($name === 'img') {
            // Rebuilt from the name of a file which is there: nothing else of the address stays.
            $emoticon = KunenaBBCode::emoticonUrl($content, Uri::root(true), JPATH_ROOT);

            return $emoticon !== null ? '[img]' . $emoticon . '[/img]' : '';
        }

        if ($name === 'attachment') {
            $id         = preg_match('/^\s*=\s*["\']?(\d+)/', substr($block, $value), $match) ? (int) $match[1] : 0;
            $attachment = $id ? KunenaAttachmentHelper::get($id) : null;

            // No other tag in it: the name of a file has none.
            return !str_contains($content, '[') && !self::hides($attachment, $content) ? $block : '';
        }

        return '';
    }

    /**
     * The place behind a tag: behind its bracket, or at the end of its line when it has none.
     *
     * @param   string  $text   The text.
     * @param   int     $start  The place of the tag.
     *
     * @return  integer
     *
     * @since   Kunena 8.0
     */
    private static function endOfTag(string $text, int $start): int
    {
        $end = $start + strcspn($text, "]\r\n", $start);

        return $end < \strlen($text) && $text[$end] === ']' ? $end + 1 : $end;
    }

    /**
     * The images of HTML, also with the characters of the tag as entities (KunenaMarkup reads both).
     *
     * @param   string  $text  The text.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private static function removeHtmlImages(string $text): string
    {
        return (string) preg_replace('/(?:<|&lt;)img\b(?:(?!>|&gt;).)*+(?:>|&gt;)?/is', '', $text);
    }

    /**
     * The images of Markdown: ![text](address). The text goes to the first "](" which is not in a piece of code or after a backslash.
     *
     * @param   string  $text  The text.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private static function removeMarkdownImages(string $text): string
    {
        return (string) preg_replace('/!\[(?:\\\\[^\n]|`[^`\n]++`|(?!\]\(|!\[)[^\\\\\n])*+\]\([^)\n]*+\)?/', '', $text);
    }
}
