<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\BBCode\Library;

\defined('_JEXEC') or die();

// phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- The parser of NBBC calls the methods of the tags by the names in the list of the tags (DoQuote...).

use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Nbbc\BBCode;
use Nbbc\BBCodeLibrary;

/**
 * The tags of the text: code, lists, quotes, sizes, spoilers, tables and the terminal. A part of the KunenaBBCodeLibrary.
 *
 * @psalm-require-extends BBCodeLibrary
 *
 * @since   Kunena 8.0
 */
trait BBCodeTextTrait
{
    /**
     * [acronym=World Health Organization]WHO[/acronym]. Without its text there is no tooltip: it was "false".
     *
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 8.0
     */
    public function DoAcronym($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        $title = trim((string) $default);

        if ($title === '') {
            return $content;
        }

        return '<span class="bbcode_acronym" data-bs-toggle="tooltip" title="' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $content . '</span>';
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoCode($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        $language = self::codeLanguage(isset($params['type']) && $params['type'] !== '' ? $params['type'] : $default);
        $class    = $language !== '' ? ' class="language-' . htmlspecialchars($language, ENT_QUOTES, 'UTF-8') . '"' : '';

        // With the setting off no Joomla call is made; e-mails (a context) and JSON, raw or feed output get no assets.
        if (!empty($bbcode->config->highlightCode) && empty($bbcode->context)) {
            $document = Factory::getApplication()->getDocument();

            if ($document instanceof HtmlDocument) {
                // The full address of the site, as KunenaTemplate::addScript() gives it: the asset manager does not find a path
                // which starts with the folder of a site in a subfolder (/forum/media/...), and drops the asset.
                $media = Uri::root() . 'media/kunena/core/';
                $wa    = $document->getWebAssetManager();
                $wa->registerAndUseStyle('kunena.highlightjs', $media . 'highlightjs/styles/github-dark.min.css');
                $wa->registerAndUseScript('kunena.highlightjs', $media . 'highlightjs/highlight.min.js', [], ['defer' => true]);
                $wa->registerAndUseScript('kunena.highlight-code', $media . 'js/highlight-code.js', [], ['defer' => true], ['kunena.highlightjs']);
            }
        }

        // The content of a verbatim tag is already encoded by the parser: htmlspecialchars(..., ENT_QUOTES) in
        // BBCode::processVerbatimTag(). It is inserted as it is, neither decoded nor encoded a second time.
        // Blanks behind the tag belong to the code (the indent of its first line), but not when the line ends there.
        $content = preg_replace('/^[ \t]+\n/', '', (string) $content);

        return "\n<div class=\"bbcode_code\">\n<div class=\"bbcode_code_head\">Code:</div>\n<pre class=\"bbcode_code_body\"><code"
            . $class . '>' . $content . "</code></pre>\n</div>\n";
    }

    /**
     * The language of a code block, as highlight.js reads it from a class "language-...": lowercase letters, digits, "_"
     * and "-", at most 32 characters. Any other value is rejected whole, and the block gets no language.
     *
     * @param   mixed  $value  The language the member typed ([code=x] or [code type=x]), not encoded.
     *
     * @return  string  The language, or an empty string.
     *
     * @since   Kunena 8.0
     */
    public static function codeLanguage($value): string
    {
        if (!\is_string($value)) {
            return '';
        }

        $value = strtolower(trim($value));

        return preg_match('/^[a-z0-9_-]{1,32}$/D', $value) ? $value : '';
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     */
    public function DoList($bbcode, $action, $name, $default, $params, $content)
    {
        // Allowed list styles, straight from the CSS 2.1 spec.  The only prohibited
        // list style is that with image-based markers, which often slows down web sites.
        $list_styles    = ['1' => 'decimal', '01' => 'decimal-leading-zero', 'i' => 'lower-roman', 'I' => 'upper-roman', 'a' => 'lower-alpha', 'A' => 'upper-alpha'];
        $ci_list_styles = ['circle' => 'circle', 'disc' => 'disc', 'square' => 'square', 'greek' => 'lower-greek', 'armenian' => 'armenian', 'georgian' => 'georgian'];
        $ul_types       = ['circle' => 'circle', 'disc' => 'disc', 'square' => 'square'];
        $default        = trim($default);

        if (!$default) {
            $tag_rule = $bbcode->getRule($name);

            if (isset($tag_rule['default'])) {
                $default = $tag_rule['default']['_default'];
            } else {
                $default = $tag_rule['default'] = [];
            }
        }

        if ($action == BBCode::BBCODE_CHECK) {
            if (!\is_string($default) || \strlen($default) === 0) {
                return true;
            }

            if (isset($list_styles[$default])) {
                return true;
            }

            if (isset($ci_list_styles[strtolower($default)])) {
                return true;
            }

            return false;
        }

        // Choose a list element (<ul> or <ol>) and a style.
        $type = '';
        $elem = 'ul';

        if (!\is_string($default) || \strlen($default) === 0) {
            $elem = 'ul';
        } elseif ($default === '1') {
            $elem = 'ol';
        } elseif (isset($list_styles[$default])) {
            $elem = 'ol';
            $type = $list_styles[$default];
        } else {
            $default = strtolower($default);

            if (isset($ul_types[$default])) {
                $elem = 'ul';
                $type = $ul_types[$default];
            } elseif (isset($ci_list_styles[$default])) {
                $elem = 'ol';
                $type = $ci_list_styles[$default];
            }
        }

        // Generate the HTML for it.
        if (\strlen($type)) {
            return "\n<$elem class=\"bbcode_list\" style=\"list-style-type:$type\">\n$content</$elem>\n";
        }

        return "\n<$elem class=\"bbcode_list\">\n$content</$elem>\n";
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function DoQuote($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // SCEditor writes the tag without the quotation marks ([quote=Jane post=12 userid=5]): the parser gives the post and the user as
        // parameters of their own then, and every quoted reply of that editor lost the link to the quoted post.
        foreach (['post', 'userid'] as $name) {
            if (isset($default, $params[$name]) && ctype_digit((string) $params[$name]) && !preg_match('/\b' . $name . '=\d/', $default)) {
                $default .= ' ' . $name . '=' . $params[$name];
            }
        }

        $default  = isset($default) ? htmlspecialchars($default, ENT_COMPAT, 'UTF-8') : false;

        $matches = [];
        preg_match('/userid=(\d+)/', $default, $matches);

        $userid = 0;
        foreach ($matches as $match) {
            if (is_numeric($match)) {
                $userid = (int) $match;
            }
        }

        $username = '';
        $msglink  = '';

        if ($userid > 0) {
            // The name of the tag for a user who is deleted (escaped above): the quote showed " wrote:" alone.
            $username = KunenaUserHelper::get($userid)->getName() ?: (preg_match('/^(.*?)\s+(?:post|userid)=\d+/', $default, $gone) ? trim($gone[1]) : '');
        } elseif ($default && preg_match('/^(.*?)\s+post=\d+/', $default, $guest)) {
            // A message of a guest (userid=0): the name is the one in the tag (escaped above). The quote showed " wrote:" alone.
            $username = trim($guest[1]);
        }

        $matches_post = [];
        preg_match('/post=(\d+)/', $default, $matches_post);

        $postid = 0;
        foreach ($matches_post as $match) {
            if (is_numeric($match)) {
                $postid = (int) $match;
            }
        }

        if ($postid > 0) {
            $message = KunenaMessageHelper::get($postid);

            // Only a link to a message which the reader may read: its address names the category and the subject of the topic.
            if ($message->exists() && $message->isAuthorised('read')) {
                // In an e-mail the address of the site in the configuration, as its other links: the host of the request is the one which the
                // author of the post used.
                $host    = !empty($bbcode->context) ? KunenaRoute::siteHost() : Uri::getInstance()->toString(['scheme', 'host', 'port']);
                $msglink = $host . $message->getUrl(null, false);

                // The name is the one of the linked message, not the user of the tag: a quote typed by hand put the name of any member
                // on any text (with the link to a real message), and the quotes of a post made anonymous since still named its author.
                $username = (int) $message->userid > 0
                    ? KunenaUserHelper::get((int) $message->userid)->getName((string) $message->name)
                    : htmlspecialchars((string) $message->name, ENT_COMPAT, 'UTF-8');
            } elseif ($username !== '') {
                $username .= ' ' . Text::_('COM_KUNENA_POST_WROTE') . ': ';
            }
        }

        // Support bbcode quote tag done in K5.1 and first versions of K5.2
        if ($userid === 0 && $postid === 0) {
            // $default was escaped at the start of the method: escaped again, "Tom & Jerry" showed as "Tom &amp; Jerry".
            $user  = $default ?: false;

            if ($user) {
                $username = $user . " " . Text::_('COM_KUNENA_POST_WROTE') . ': ';
            }

            $msglink = '';
        }

        $layout = KunenaLayout::factory('BBCode/Quote');

        if ($layout->getPath()) {
            return (string) $layout
                ->set('username', $username)
                ->set('msglink', $msglink)
                ->set('content', $content);
        }

        return '';
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoSize($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        if ($default == 200) {
            $default = 6;
        } elseif ($default == 150) {
            $default = 4;
        } elseif ($default == 100) {
            $default = 3;
        } elseif ($default == 85) {
            $default = 2;
        } elseif ($default == 50) {
            $default = 1;
        }

        $layout = KunenaLayout::factory('BBCode/Size');

        if ($layout->getPath()) {
            return (string) $layout
                ->set('content', $content)
                ->set('size', $default);
        }

        return false;
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoSpoiler($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        if (!empty($bbcode->lost_start_tags[$name]) && !$bbcode->was_limited) {
            return "[{$name}]{$content}";
        }

        // Only the title in activity streams and in the e-mails: its button needs a script, so the reader could not open it there, and a mail
        // program which does not know the style of the box showed the text at once.
        if (!empty($bbcode->parent->forceMinimal) || !empty($bbcode->context)) {
            // The title is the text of the member as it was written: it is encoded here.
            return '[' . ($default ? htmlspecialchars((string) $default, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : Text::_('COM_KUNENA_BBCODE_SPOILER')) . ']';
        }

        $document = Factory::getApplication()->getDocument();
        $title    = $default ?: Text::_('COM_KUNENA_BBCODE_SPOILER');
        $hidden   = ($document instanceof HtmlDocument);

        $layout = KunenaLayout::factory('BBCode/Spoiler');

        if ($layout->getPath()) {
            // Not the script of a Tableau view, which draws it: the view in a spoiler was empty.
            $content = preg_replace('#<script(?! type="module" src="https://public\.tableau\.com/)(.*?)>(.*?)</script(.*?)>#is', '', $content);

            return (string) $layout
                ->set('title', htmlspecialchars($title, ENT_COMPAT, 'UTF-8'))
                ->set('hidden', $hidden)
                ->set('content', $content)
                ->set('params', $params);
        }

        return false;
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function doTableau($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        if (!$content) {
            return '';
        }

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            return '[tableau]';
        }

        // A mail program runs no script: the view was an empty box.
        if (!empty($bbcode->context)) {
            return self::minimalLink((string) $content);
        }

        // The width is always 100%. A height can be given in the tag, 0 means automatic.
        $maxwidth  = 0;
        $maxheight = (isset($params["height"]) && is_numeric($params["height"])) ? (int) $params["height"] : 0;

        $names = self::tableauNames((string) $content);

        if ($names !== null) {
            [$vizualization, $vizualizationTab] = $names;

            $layout = KunenaLayout::factory('BBCode/Tableau');

            if ($layout->getPath()) {
                return (string) $layout
                    ->set('params', $params)
                    ->set('width', $maxwidth)
                    ->set('height', $maxheight)
                    ->set('vizualization', $vizualization)
                    ->set('vizualizationTab', $vizualizationTab);
            }
        }

        // Another address (the page of a member, as the browser shows it) as a link, like the other media: the post lost it.
        return self::minimalLink((string) $content);
    }

    /**
     * The workbook and the sheet of an address of Tableau Public (https://public.tableau.com/views/<workbook>/<sheet>?...).
     * Both are printed into attributes of the embed code, so they are plain names only: letters, digits, "_", "-" and ".".
     * Anything else (a quote, a space, a further "/") is no address of a view, and nothing is shown.
     *
     * @param   string  $content  The content of the tag.
     *
     * @return  array|null  The workbook and the sheet, or null.
     *
     * @since   Kunena 8.0
     */
    public static function tableauNames(string $content): ?array
    {
        if (!preg_match('#^https://public\.tableau\.com/views/([\w.\-]+)/([\w.\-]+)(?:[?\#].*)?$#Ds', trim($content), $matches)) {
            return null;
        }

        foreach ([$matches[1], $matches[2]] as $name) {
            // "." and ".." are parts of a path, not names.
            if (trim($name, '.') === '') {
                return null;
            }
        }

        return [$matches[1], $matches[2]];
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoTerminal($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        $layout = KunenaLayout::factory('BBCode/Terminal');

        // The colour of the text is a hexadecimal colour, with or without #, like [terminal colortext="#00ff00"]. Without it, or with a
        // colour which is no colour, the start colour is used: the text of the user is never dropped.
        $color = ltrim(trim((string) ($params['colortext'] ?? '')), '#');

        if (!preg_match('/^(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $color)) {
            $color = 'ffffff';
        }

        $params['colortext'] = '#' . $color;

        if ($layout->getPath()) {
            return (string) $layout
                ->set('content', $content)
                ->set('params', $params);
        }

        return false;
    }
}
