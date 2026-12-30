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

namespace Kunena\Forum\Libraries\BBCode;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeFilesTrait;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeHiddenTrait;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeLinksTrait;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeMediaTrait;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeTextTrait;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Nbbc\BBCode;
use Nbbc\BBCodeLibrary;

require_once KPATH_FRAMEWORK . '/External/Nbbc/src/BBCode.php';
require_once KPATH_FRAMEWORK . '/External/Nbbc/src/BBCodeLibrary.php';
require_once KPATH_FRAMEWORK . '/External/Nbbc/src/Debugger.php';

/**
 * @since   Kunena 6.0
 */
class KunenaBBCodeLibrary extends BBCodeLibrary
{
    use BBCodeFilesTrait;
    use BBCodeHiddenTrait;
    use BBCodeLinksTrait;
    use BBCodeMediaTrait;
    use BBCodeTextTrait;

    /**
     * The bearer token to get tweet data
     *
     * @var     string
     * @since   Kunena 4.0
     */
    public $token;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $mapid = 0;

    /**
     * The codes of the emoticons of the forum (code => true), without the built-in ones of the parser. Empty when the template has
     * the emoticons turned off.
     *
     * @since   Kunena 8.0
     */
    public array $emoticons = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public $default_tag_rules = [
        'b' => [
            'simple_start' => "<b>",
            'simple_end'   => "</b>",
            'class'        => 'inline',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
            'plain_start'  => "<b>",
            'plain_end'    => "</b>",
            'allow_params' => false,
        ],
        'i' => [
            'simple_start' => "<i>",
            'simple_end'   => "</i>",
            'class'        => 'inline',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
            'plain_start'  => "<i>",
            'plain_end'    => "</i>",
            'allow_params' => false,
        ],
        'u' => [
            'simple_start' => "<u>",
            'simple_end'   => "</u>",
            'class'        => 'inline',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
            'plain_start'  => "<u>",
            'plain_end'    => "</u>",
            'allow_params' => false,
        ],
        's' => [
            'simple_start' => "<s>",
            'simple_end'   => "</s>",
            'class'        => 'inline',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
            'plain_start'  => "<s>",
            'plain_end'    => "</s>",
            'allow_params' => false,
        ],
        'pre' => [
            'simple_start' => "<pre>",
            'simple_end'   => "</pre>",
            'class'        => 'block',
            'allow_in'     => ['listitem', 'block', 'columns'],
            'plain_start'  => "<i>",
            'plain_end'    => "</i>",
        ],
        'font' => [
            'mode'     => BBCode::BBCODE_MODE_LIBRARY,
            'allow'    => ['_default' => '/^[\p{L}\p{M}\p{N}._, -]+$/Du'],
            'method'   => 'doFont',
            'class'    => 'inline',
            'allow_in' => ['listitem', 'block', 'columns', 'inline', 'link'],
        ],
        // The code in a line of Markdown and HTML (KunenaMarkup): the tags in it are text.
        'icode' => [
            'mode'         => BBCode::BBCODE_MODE_SIMPLE,
            'simple_start' => '<span style="font-family: monospace;">',
            'simple_end'   => '</span>',
            'class'        => 'inline',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
            'content'      => BBCode::BBCODE_VERBATIM,
        ],
        // A name, a hex value, or rgb()/hsl() (the colours of CKEditor are hsl(0, 75%, 60%)): the tag of such a colour was left as
        // text. So was the one of the newer colours of CSS, oklch(0.21 0.03 264), which a browser pastes with a text. No quote, no ";" and no
        // bracket in a bracket reach the style.
        'color' => [
            'mode'     => BBCode::BBCODE_MODE_ENHANCED,
            'allow'    => ['_default' => '/^(?:#?[a-zA-Z0-9._ -]+|(?:rgb|hsl)a?\(\s*[\d.]+%?(?:(?:\s*+[,\/]\s*+|[^\S ]*+ \s*+)[\d.]++%?){2,3}\s*\)|(?:(?:ok)?(?:lab|lch)|hwb|color)\([a-z0-9.%+\/ -]++\))$/D'],
            'template' => '<span style="color: {$_default/tw};">{$_content/v}</span>',
            'class'    => 'inline',
            'allow_in' => ['listitem', 'block', 'columns', 'inline', 'link'],
        ],
        'size' => [
            'mode'     => BBCode::BBCODE_MODE_LIBRARY,
            'allow'    => ['_default' => '/^[0-9.]+$/D'],
            'method'   => 'doSize',
            'class'    => 'inline',
            'allow_in' => ['listitem', 'block', 'columns', 'inline', 'link'],
        ],
        'sup' => [
            'simple_start' => "<sup>",
            'simple_end'   => "</sup>",
            'class'        => 'inline',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
            'allow_params' => false,
        ],
        'sub' => [
            'simple_start' => "<sub>",
            'simple_end'   => "</sub>",
            'class'        => 'inline',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
            'allow_params' => false,
        ],
        'spoiler' => [
            'mode'        => BBCode::BBCODE_MODE_LIBRARY,
            'method'      => 'DoSpoiler',
            'class'       => 'block',
            'allow_in'    => ['listitem', 'block', 'columns'],
            'content'     => BBCode::BBCODE_REQUIRED,
            'plain_start' => "\nSpoiler:\n<i>",
            'plain_end'   => "</i>",
        ],
        'hide' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoHide',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_REQUIRED,
            'plain_content' => [],
        ],
        // [hidetext] is [hide]: the button "Hide text" of SCEditor wrote it, and the forum showed the text to everyone.
        'hidetext' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoHide',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_REQUIRED,
            'plain_content' => [],
        ],
        'confidential' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoConfidential',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_REQUIRED,
            'plain_content' => [],
        ],
        // The parameter mode: the zoom as the map dialog of CKEditor wrote it (see mapParams()).
        'map' => [
            'mode'     => BBCode::BBCODE_MODE_LIBRARY,
            'method'   => 'DoMap',
            'class'    => 'block',
            'allow'    => ['type' => '/^[\w\d.-_]*$/', 'zoom' => '/^\d*$/', 'mode' => '/^\d*$/', 'control' => '/^\d*$/'],
            'allow_in' => ['listitem', 'block', 'columns'],
            'content'  => BBCode::BBCODE_VERBATIM,
        ],
        'ebay' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoEbay',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_start'   => "[ebay]",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        'article' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoArticle',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_REQUIRED,
            'plain_start'   => "\n[article]\n",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        'tableau' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoTableau',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_start'   => "\n[tableau]\n",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        'video' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoVideo',
            'allow'         => ['type' => '/^[\w\d.-_]*$/', 'param' => '/^[\w]*$/', 'size' => '/^\d*$/', 'width' => '/^\d*$/', 'height' => '/^\d*$/'],
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_start'   => "[video]",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        // The alt of an image is any text (several words, punctuation): the layout escapes it. A pattern of word characters only
        // refused the whole tag, which stayed as BBCode in the message.
        // Allowed in a line too: a picture in bold, coloured or larger text ended the format, the words behind it were plain.
        'img' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoImage',
            'allow'         => ['size' => '/^\d*x?\d*$/', 'alt' => '/^[^\[\]]*$/u', 'float' => '/\bleft\b|\bright\b/' ],
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns', 'inline', 'link'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_start'   => "[image]",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        'file' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoFile',
            'allow'         => ['size' => '/^\d*$/'],
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_start'   => "\n[file]\n",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        'attachment' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoAttachment',
            'allow'         => ['_default' => '/^\d*$/'],
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns', 'inline'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_start'   => "\n[attachment]\n",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        'highlight' => [
            'simple_start' => "<span style='font-weight: 700;'>",
            'simple_end'   => "</span>",
            'class'        => 'inline',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
            'plain_start'  => "<i>",
            'plain_end'    => "</i>",
        ],
        'acronym' => [
            'mode'     => BBCode::BBCODE_MODE_LIBRARY,
            'method'   => 'DoAcronym',
            'class'    => 'inline',
            'allow_in' => ['listitem', 'block', 'columns', 'inline', 'link'],
        ],
        'url' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoUrl',
            'class'         => 'link',
            'allow_in'      => ['listitem', 'block', 'columns', 'inline'],
            'content'       => BBCode::BBCODE_REQUIRED,
            'plain_content' => ['_content', '_default'],
            'plain_link'    => ['_default', '_content'],
        ],
        // The address of the plain mode is escaped (/h): it is the text of the tag, and a quote in it closed the attribute (the log
        // of the backend shows its data in the plain mode).
        'email' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'doEmail',
            'class'         => 'link',
            'allow_in'      => ['listitem', 'block', 'columns', 'inline'],
            'content'       => BBCode::BBCODE_REQUIRED,
            'plain_start'   => "<a href=\"mailto:{\$link/h}\">",
            'plain_end'     => "</a>",
            'plain_content' => ['_content', '_default'],
            'plain_link'    => ['_default', '_content'],
        ],
        // No rule "wiki" (the [[...]] of nbbc): Kunena has no wiki, and text in double brackets became a link to "/?page=..." with
        // its brackets and commas mangled ([[1,2],[3,4]]).
        'rule' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => "doRule",
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'end_tag'       => BBCode::BBCODE_PROHIBIT,
            'content'       => BBCode::BBCODE_PROHIBIT,
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'plain_start'   => "\n-----\n",
            'plain_end'     => "",
            'plain_content' => [],
        ],

        // [hr] is [rule]: SCEditor writes it (its button of the horizontal line), the reports of plg_kunena_reports have it, and the
        // help of the editor shows it. Without the rule it was shown as text.
        'hr' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => "doRule",
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'end_tag'       => BBCode::BBCODE_PROHIBIT,
            'content'       => BBCode::BBCODE_PROHIBIT,
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'plain_start'   => "\n-----\n",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        'br' => [
            'mode'          => BBCode::BBCODE_MODE_SIMPLE,
            'simple_start'  => "<br>\n",
            'simple_end'    => "",
            'class'         => 'inline',
            'allow_in'      => ['listitem', 'block', 'columns', 'inline', 'link'],
            'end_tag'       => BBCode::BBCODE_PROHIBIT,
            'content'       => BBCode::BBCODE_PROHIBIT,
            'before_tag'    => "s",
            'after_tag'     => "s",
            'plain_start'   => "\n",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        'left' => [
            'simple_start'  => "\n<div class=\"bbcode_left\" style=\"text-align:left\">\n",
            'simple_end'    => "\n</div>\n",
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'right' => [
            'simple_start'  => "\n<div class=\"bbcode_right\" style=\"text-align:right\">\n",
            'simple_end'    => "\n</div>\n",
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'center' => [
            'simple_start'  => "\n<div class=\"bbcode_center\" style=\"text-align:center\">\n",
            'simple_end'    => "\n</div>\n",
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        // The button Justify of both editors writes it: the post showed the tag as text.
        'justify' => [
            'simple_start'  => "\n<div class=\"bbcode_justify\" style=\"text-align:justify\">\n",
            'simple_end'    => "\n</div>\n",
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        // A block, so that a list may be in it (the list ended the tag, and was left to right again).
        'rtl' => [
            'simple_start' => '<div style="direction: rtl;">',
            'simple_end'   => '</div>',
            'class'        => 'block',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
        ],
        // SCEditor writes it for text pasted from Word and PowerPoint: the post showed the tag as text.
        'ltr' => [
            'simple_start' => '<div style="direction: ltr;">',
            'simple_end'   => '</div>',
            'class'        => 'block',
            'allow_in'     => ['listitem', 'block', 'columns', 'inline', 'link'],
        ],
        'indent' => [
            'simple_start'  => "\n<div class=\"bbcode_indent\" style=\"margin-left:4em\">\n",
            'simple_end'    => "\n</div>\n",
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'table' => [
            'simple_start'  => "\n<table>",
            'simple_end'    => "</table>\n",
            'class'         => 'table',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'end_tag'       => BBCode::BBCODE_REQUIRED,
            'content'       => BBCode::BBCODE_REQUIRED,
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'tr' => [
            'simple_start'  => "\n<tr>",
            'simple_end'    => "</tr>\n",
            'class'         => 'tr',
            'allow_in'      => ['table'],
            'end_tag'       => BBCode::BBCODE_REQUIRED,
            'content'       => BBCode::BBCODE_REQUIRED,
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'th' => [
            'simple_start'  => "<th>",
            'simple_end'    => "</th>",
            'class'         => 'columns',
            'allow_in'      => ['tr'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'td' => [
            'simple_start'  => "<td>",
            'simple_end'    => "</td>",
            'class'         => 'columns',
            'allow_in'      => ['tr'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'columns' => [
            'simple_start'  => "\n<table class=\"bbcode_columns\"><tbody><tr><td class=\"bbcode_column bbcode_firstcolumn\">\n",
            'simple_end'    => "\n</td></tr></tbody></table>\n",
            'class'         => 'columns',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'end_tag'       => BBCode::BBCODE_REQUIRED,
            'content'       => BBCode::BBCODE_REQUIRED,
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'nextcol' => [
            'simple_start'  => "\n</td><td class=\"bbcode_column\">\n",
            'class'         => 'nextcol',
            'allow_in'      => ['columns'],
            'end_tag'       => BBCode::BBCODE_PROHIBIT,
            'content'       => BBCode::BBCODE_PROHIBIT,
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "",
        ],
        'code' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoCode',
            'class'         => 'code',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'before_tag'    => "sns",
            'after_tag'     => "n",
            'before_endtag' => "sn",
            'after_endtag'  => "sns",
            'plain_start'   => "\n<b>Code:</b>\n",
            'plain_end'     => "\n",
        ],
        'quote' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => "DoQuote",
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n<b>Quote:</b>\n",
            'plain_end'     => "\n",
        ],
        'list' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoList',
            'class'         => 'list',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'ul' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoList',
            'default'       => ['_default' => 'disc'],
            'class'         => 'list',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        'ol' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoList',
            'allow'         => ['_default' => '/^[\d\w]*$/'],
            'default'       => ['_default' => '1'],
            'class'         => 'list',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'before_tag'    => "sns",
            'after_tag'     => "sns",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n",
            'plain_end'     => "\n",
        ],
        '*' => [
            'simple_start'  => "<li>",
            'simple_end'    => "</li>\n",
            'class'         => 'listitem',
            'allow_in'      => ['list'],
            'end_tag'       => BBCode::BBCODE_OPTIONAL,
            'before_tag'    => "s",
            'after_tag'     => "s",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n * ",
            'plain_end'     => "\n",
        ],
        'li' => [
            'simple_start'  => "<li>",
            'simple_end'    => "</li>\n",
            'class'         => 'listitem',
            'allow_in'      => ['listitem', 'block', 'columns', 'list'],
            'before_tag'    => "s",
            'after_tag'     => "s",
            'before_endtag' => "sns",
            'after_endtag'  => "sns",
            'plain_start'   => "\n * ",
            'plain_end'     => "\n",
        ],
        'terminal' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoTerminal',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'class'         => 'code',
            'allow'         => ['colortext' => '/^|#[0-9a-fA-F]+|[a-zA-Z]+$/'],
            'before_tag'    => "sns",
            'after_tag'     => "sn",
            'before_endtag' => "ns",
            'after_endtag'  => "sns",
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_start'   => "\nTerminal:\n",
            'plain_end'     => "\n",
        ],
        // The content as it was written: the address of a tweet was made a link first, with a shortened text without its number.
        'tweet' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoTweet',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_content' => [],
        ],
        'soundcloud' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoSoundcloud',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_VERBATIM,
            'plain_start'   => "[soundcloud]",
            'plain_end'     => "",
            'plain_content' => [],
        ],
        // As the tweet: the content was made a link first, with a shortened text, and the address was lost in the e-mails.
        'instagram' => [
            'mode'     => BBCode::BBCODE_MODE_LIBRARY,
            'method'   => 'DoInstagram',
            'allow_in' => ['listitem', 'block', 'columns'],
            'class'    => 'block',
            'allow'    => ['colortext' => '/^[\w\d.-_]*$/'],
            'content'  => BBCode::BBCODE_VERBATIM,
        ],
        'private' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoPrivate',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_REQUIRED,
            'plain_content' => [],
        ],
        // The plain text (excerpts, tooltips, the description of the page, the digest, the search index) has the name, as the page
        // shows it: "Thanks [mention]John[/mention] for" was "Thanks  for". It is a link in a sentence (inline): as a block it ended the
        // bold, the size or the colour around it.
        'mention' => [
            'mode'        => BBCode::BBCODE_MODE_LIBRARY,
            'method'      => 'DoMention',
            'class'       => 'inline',
            'allow_in'    => ['listitem', 'block', 'columns', 'inline'],
            'content'     => BBCode::BBCODE_REQUIRED,
            'plain_start' => '@',
            'plain_end'   => '',
        ],
    ];

    public $config;

    public $templateParams;

    public $me;

    /**
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function __construct()
    {
        $this->config         = KunenaFactory::getConfig();
        $this->templateParams = KunenaFactory::getTemplate()->params;
        $this->me             = KunenaUserHelper::getMyself();

        if (!$this->templateParams->get('disableEmoticons', '0')) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select([$db->quoteName('code'), $db->quoteName('location')])
                ->from($db->quoteName('#__kunena_smileys'));
            $db->setQuery($query);
            $smileys = $db->loadObjectList();

            $template = KunenaFactory::getTemplate();

            foreach ($smileys as $smiley) {
                $this->default_smileys[$smiley->code] = $template->getSmileyPath($smiley->location);
                $this->emoticons[$smiley->code]       = true;
            }
        }

        // Translate plain text "Quote:"
        $this->default_tag_rules['quote']['plain_start'] = Text::_('COM_KUNENA_LIB_BBCODE_QUOTE_TITLE');
    }

    // Format a [list] tag, which is complicated by the number of different
    // ways a list can be started.  The following parameters are allowed:
    //
    //   [list]           Unordered list, using default marker
    //   [list=circle]    Unordered list, using circle marker
    //   [list=disc]      Unordered list, using disc marker
    //   [list=square]    Unordered list, using square marker
    //
    //   [list=1]         Ordered list, numeric, starting at 1
    //   [list=A]         Ordered list, capital letters, starting at A
    //   [list=a]         Ordered list, lowercase letters, starting at a
    //   [list=I]         Ordered list, capital Roman numerals, starting at I
    //   [list=i]         Ordered list, lowercase Roman numerals, starting at i
    //   [list=greek]     Ordered list, lowercase Greek letters, starting at alpha
    //   [list=01]        Ordered list, two-digit numeric with 0-padding, starting at 01

    // Format a [size] tag by producing a <span> with a style with a different font-size.

    /**
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    protected function getMessage()
    {
        if (empty($this->parent)) {
            return false;
        }

        if ($this->parent instanceof KunenaMessage) {
            return $this->parent;
        }

        return $this->parent->message ?? false;
    }
}
