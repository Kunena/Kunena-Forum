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

/**
 * Converts Markdown and a safe subset of HTML into BBCode.
 *
 * The BBCode parser stays the only place which creates HTML for a message: everything which is not understood stays
 * plain text, and plain text is escaped by the parser. Links and images are only converted when their address is
 * an http(s) address, a mail address or a path of the site, so "javascript:" and "data:" addresses never get through.
 *
 * Existing BBCode is not touched: code blocks and links are protected, so a message in BBCode looks the same with
 * and without this conversion.
 *
 * @since   Kunena 8.0
 */
final class KunenaMarkup
{
    /**
     * The deepest quote in a quote which Markdown makes.
     *
     * @since   Kunena 8.0
     */
    private const int MAX_QUOTE_DEPTH = 10;

    /**
     * The address of a Markdown link (a part of an expression with the delimiter /). A bracket with its partner is a part of it
     * (https://en.wikipedia.org/wiki/Joomla_(CMS)): the address ended at the first closing bracket.
     *
     * @since   Kunena 8.0
     */
    private const string ADDRESS = '(?=[^\s)>])[^\s()>]*+(?:\([^\s()<>]*+\)[^\s()>]*+){0,20}[^\s)>]*';

    /**
     * The value of an attribute of an HTML tag.
     *
     * @param   string  $tag   The tag.
     * @param   string  $name  The attribute.
     *
     * @return  string|null  Null without the attribute, or without quotes around its value.
     *
     * @since   Kunena 8.0
     */
    private static function attribute(string $tag, string $name): ?string
    {
        return preg_match('~' . $name . '\s*+=\s*+(["\'])(.*?)\1~is', $tag, $m) ? $m[2] : null;
    }

    /**
     * Replace each tag with its content, up to the first closing tag of its name. The text is read once: an expression with an opening tag,
     * any text and a closing tag reads the rest of the text again for each tag which is never closed, so a long post of such tags kept
     * the server busy.
     *
     * @param   string         $text     The text.
     * @param   string         $start    The expression for the start of the opening tag, with its name as the first group.
     * @param   string         $end      The character which ends the opening tag.
     * @param   string         $close    The closing tag, with %s for the name; empty for a tag without content.
     * @param   callable       $replace  Gives the new text of the block, its opening tag, its content and its place in the text.
     * @param   callable|null  $accept   Tells for an opening tag whether it is replaced, null: each one is.
     *
     * @since   Kunena 8.0
     */
    private static function blocks(string $text, string $start, string $end, string $close, callable $replace, ?callable $accept = null): string
    {
        $lower = strtolower($text);
        $never = [];
        $out   = '';
        $from  = 0;
        $at    = 0;

        while (preg_match($start, $text, $m, PREG_OFFSET_CAPTURE, $at)) {
            $begin = $m[0][1];
            $name  = strtolower($m[1][0]);
            $at    = $begin + \strlen($m[0][0]);

            // No closing tag of this name was behind an earlier one: there is none here either.
            if (isset($never[$name])) {
                continue;
            }

            $inner = strpos($text, $end, $at);

            if ($inner === false) {
                break;
            }

            $inner++;
            $tag = substr($text, $begin, $inner - $begin);

            if ($accept && !$accept($tag)) {
                $at = $inner;

                continue;
            }

            $closing = \sprintf($close, $name);
            $stop    = $close === '' ? $inner : strpos($lower, $closing, $inner);

            if ($stop === false) {
                $never[$name] = true;

                continue;
            }

            $at   = $stop + \strlen($closing);
            $out .= substr($text, $from, $begin - $from) . $replace(substr($text, $begin, $at - $begin), $tag, substr($text, $inner, $stop - $inner), $begin);
            $from = $at;
        }

        return $out . substr($text, $from);
    }

    /**
     * Pieces of text which are protected against the conversion, restored at the end.
     *
     * @since   Kunena 8.0
     */
    private array $store = [];

    /**
     * The marks of Markdown at the end of an address (* and ~~), with the end of the sentence behind them. An underscore can be the
     * end of an address and stays in it.
     *
     * @param   string  $url  The address as it is in the text.
     *
     * @return  string  The marks, or an empty text.
     *
     * @since   Kunena 8.0
     */
    private function closingMarks(string $url): string
    {
        $address = rtrim($url, '*~.,;:!?)');
        $end     = substr($url, \strlen($address));

        // What comes before the first mark (a full stop, a bracket) belongs to the address, as without marks.
        return preg_match('/(?:\*|~~).*$/s', $end, $m) ? $m[0] : '';
    }

    /**
     * Code with the text of the code as a verbatim BBCode block.
     *
     * @param   string  $code      The code.
     * @param   string  $language  The language of the code, only letters and digits are kept.
     *
     * @since   Kunena 8.0
     */
    private function codeBlock(string $code, string $language = ''): string
    {
        // The code must not be able to end the block, neither with a block of BBCode in it, which is a protected piece by now.
        $code     = str_ireplace('[/code]', '[ /code]', $this->restore(trim($code, "\n")));
        $language = preg_replace('/[^A-Za-z0-9+#_-]/', '', $language);

        return $this->stash('[code' . ($language !== '' ? '=' . $language : '') . ']' . $code . '[/code]');
    }

    /**
     * Code in a line. With a bracket in it the tag [icode], in which a tag is text: `$row[0]` lost its brackets, and `[hide]` hid the rest.
     *
     * @param   string  $code  The code.
     *
     * @since   Kunena 8.0
     */
    private function codeInLine(string $code): string
    {
        $code = $this->restore($code);

        // Not a whole hidden block: its text is for some readers only, also between two backticks.
        if (!str_contains($code, '[') || preg_match('~\[(hidetext|hide|confidential|private)\b.*\[/\1\]~is', $code)) {
            return $this->stash('[font=monospace]' . $code . '[/font]');
        }

        return $this->stash('[icode]' . str_ireplace('[/icode]', '[ /icode]', $code) . '[/icode]');
    }

    /**
     * The language of the code of a tag as <code class="language-php">.
     *
     * @param   string  $tag  The tag.
     *
     * @return  string  Empty without a language.
     *
     * @since   Kunena 8.0
     */
    private static function codeLanguage(string $tag): string
    {
        preg_match_all('~class\s*+=\s*+["\']([^"\']*+)["\']~i', $tag, $classes);

        foreach ($classes[1] as $class) {
            if (preg_match('~language-([A-Za-z0-9+#_-]+)~i', $class, $m)) {
                return $m[1];
            }
        }

        return '';
    }

    /**
     * @param   string  $text      The message.
     * @param   bool    $markdown  Understand Markdown.
     * @param   bool    $html      Understand a safe subset of HTML.
     *
     * @since   Kunena 8.0
     */
    private function convert(string $text, bool $markdown, bool $html): string
    {
        // The markers used for the protected pieces must not be in the message.
        $text = str_replace(["\x1A", "\x1B", "\r\n", "\r"], ['', '', "\n", "\n"], $text);

        // Code is never converted: existing BBCode code, and the code of Markdown and HTML.
        // The parser shows the text of [icode] as it is too: the tags which were made of its Markdown were read as text.
        $text = self::blocks($text, '~\[(code|noparse|terminal|icode)\b~i', ']', '[/%s]', fn (string $block): string => $this->stash($block));

        if ($markdown) {
            // A quote or another box has no line breaks at its tags (the button Quote, the editors): Markdown which needs a line of its own (code, a table,
            // a list, a heading) gets one. A closing ``` of the quote opened a code block which took [/quote] and the answer behind it.
            // The parser takes these line breaks away again. Not a box which starts and ends in one line of a list, a heading or a table.
            $boxes = '(?:quote|spoiler|hide|hidetext|confidential|private|left|center|right|justify)\b';
            $block = '(?:`{3}|\~{3}|\||#{1,6}\s|[-*+]\s|\d+[.)]\s)';
            $text  = self::replace('~(\[' . $boxes . '[^\]\n]*+\])(?=' . $block . ')~i', static fn (array $m): string => $m[1] . "\n", $text);
            $text  = self::replace('~^([ \t]*' . $block . '(?:(?!\[' . $boxes . ')[^\n])*?)(?=\[/' . $boxes . '\])~mi', static fn (array $m): string => $m[1] . "\n", $text);

            $text = $this->fencedCode($text);
        }

        if ($html) {
            $text = $this->html($text);
        }

        // Links and other tags with an address are protected, the address must stay as it is.
        $text = self::blocks(
            $text,
            '~\[(url|img|video|file|attachment|email|map|ebay|mention)\b~i',
            ']',
            '[/%s]',
            fn (string $block): string => $this->stash($block),
        );

        // The name in a quote and the title of a box are no Markdown: a quote of the user "_john_" had a tag in its name. A link with
        // such a word ([quote me](https://...)) is no tag.
        $text = self::replace('~\[quote[=\s][^\]\n]*+(*SKIP)\](?!\()~i', fn (array $m): string => $this->stash($m[0]), $text);

        // The marks behind an address close the bold or struck text around it (**https://...**): they are no part of the address, nor the
        // end of the code or of the cell in which it stands. The address of a Markdown link is read with its link, and left out as a
        // whole: the search went on inside it, and every link to an address with "www." was text.
        $text = self::replace(
            '~(?:\]\([ \t]*+<?|<)(?:https?://|www\d{0,3}\.)[^\s<>\[\]"`|]++(*SKIP)(*FAIL)|\b(?:https?://|www\d{0,3}\.)[^\s<>\[\]"`|]+~i',
            function (array $m): string {
                $marks = $this->closingMarks($m[0]);

                return $this->stash(substr($m[0], 0, \strlen($m[0]) - \strlen($marks))) . $marks;
            },
            $text,
        );

        if ($markdown) {
            // A hidden block is read on its own: an item of a list, a quote or a cell in it closed what was around the block, and with it the block.
            // A spoiler too: the next line of one in an item of a list closed the item, and its text was shown.
            $text = self::blocks(
                $text,
                '~\[(hidetext|hide|confidential|private|spoiler(?=\]|[=\s][^\]\n]*+\](?!\()))\b~i',
                ']',
                '[/%s]',
                fn (string $block, string $tag, string $inner, int $begin): string
                    => $this->stash($tag . $this->hiddenText($inner, self::quoteLevels($text, $begin)) . '[/' . strtolower(preg_replace('/\W.*/s', '', substr($tag, 1))) . ']'),
            );
            // The title of a spoiler which was left open.
            $text = self::replace('~\[spoiler[=\s][^\]\n]*+(*SKIP)\](?!\()~i', fn (array $m): string => $this->stash($m[0]), $text);
            $text = $this->markdown($text);
        }

        return $this->restore($text);
    }

    /**
     * Markdown code between lines with three backticks or tildes.
     *
     * @param   string  $text  The message.
     *
     * @since   Kunena 8.0
     */
    private function fencedCode(string $text): string
    {
        $lines = explode("\n", $text);
        $count = \count($lines);

        // The lines which can end a block: the number of the line, by the character of the marks, with the number of marks.
        $closing = ['`' => [], '~' => []];

        foreach ($lines as $number => $line) {
            if (preg_match('/^[ \t]{0,3}((`|~)\2{2,})[`~]*[ \t]*$/', $line, $m)) {
                $closing[$m[2]][] = [$number, \strlen($m[1])];
            }
        }

        // The text was read to its end again for each line which starts a block without an end. No end for a number of marks is no end for
        // more marks either, and none for the lines which follow.
        $none = ['`' => PHP_INT_MAX, '~' => PHP_INT_MAX];
        $next = ['`' => 0, '~' => 0];
        $out  = [];

        for ($i = 0; $i < $count; $i++) {
            $end = null;

            // The last line starts no block.
            if ($i < $count - 1 && preg_match('/^[ \t]{0,3}((`|~)\2{2,})[ \t]*([^`]*)$/', $lines[$i], $m)) {
                $mark  = $m[2];
                $marks = \strlen($m[1]);

                while (isset($closing[$mark][$next[$mark]]) && $closing[$mark][$next[$mark]][0] <= $i) {
                    $next[$mark]++;
                }

                // Tildes which are more than the ones of the end belong to the name of the language.
                for ($least = $mark === '~' ? 3 : $marks; $marks >= $least && $end === null; $marks--) {
                    for ($k = $next[$mark]; $marks < $none[$mark] && isset($closing[$mark][$k]); $k++) {
                        if ($closing[$mark][$k][1] >= $marks) {
                            $end = $closing[$mark][$k][0];

                            break;
                        }
                    }

                    if ($end === null) {
                        $none[$mark] = min($none[$mark], $marks);
                    }
                }
            }

            if ($end === null) {
                $out[] = $lines[$i];

                continue;
            }

            $out[] = $this->codeBlock(implode("\n", \array_slice($lines, $i + 1, $end - $i - 1)), trim($m[3]));
            $i     = $end;
        }

        return implode("\n", $out);
    }

    /**
     * The text of a hidden block. In a quote its lines have the ">" of the quote: they are marks of that quote, not of one in the block.
     *
     * @param   string  $text    The text of the block.
     * @param   int     $levels  The number of quotes in which the block starts.
     *
     * @since   Kunena 8.0
     */
    private function hiddenText(string $text, int $levels): string
    {
        if ($levels > 0 && str_contains($text, "\n")) {
            $text = $this->fencedCode(self::replace('/(?<=\n)(?:[ \t]{0,3}>[ \t]?){1,' . $levels . '}/', '', $text));
        }

        return $this->markdown($text, $levels);
    }

    /**
     * The safe subset of HTML.
     *
     * @param   string  $text  The message.
     *
     * @since   Kunena 8.0
     */
    private function html(string $text): string
    {
        // Code blocks.
        $text = self::blocks(
            $text,
            '~<(pre)\b~i',
            '>',
            '</%s>',
            function (string $block, string $tag, string $code): string {
                $code     = trim($code, " \t\n\r\v\f");
                $language = '';

                if (preg_match('~^<code\b[^>]*+>~i', $code, $m)) {
                    $code     = substr($code, \strlen($m[0]));
                    $language = self::codeLanguage($m[0]);
                }

                if (strcasecmp(substr($code, -7), '</code>') === 0) {
                    $code = substr($code, 0, -7);
                }

                return $this->codeBlock(htmlspecialchars_decode(strip_tags($code), ENT_QUOTES), $language);
            },
        );

        // Code in a line.
        $text = self::blocks(
            $text,
            '~<(code)\b~i',
            '>',
            '</%s>',
            fn (string $block, string $tag, string $code): string => $this->codeInLine(htmlspecialchars_decode(strip_tags($code), ENT_QUOTES)),
        );

        // An editor can store the characters of a tag as entities: they are the tag again before it is converted.
        $text = str_ireplace(['&lt;', '&gt;', '&quot;', '&#039;', '&#39;', '&nbsp;'], ['<', '>', '"', "'", "'", ' '], $text);

        // Links and images, with an address which is checked.
        $text = self::blocks(
            $text,
            '~<(a)(?=\s)~i',
            '>',
            '</%s>',
            static function (string $block, string $tag, string $label): string {
                $url = self::safeUrl((string) self::attribute($tag, 'href'));

                return $url === null ? $label : '[url=' . $url . ']' . $label . '[/url]';
            },
            static fn (string $tag): bool => self::attribute($tag, 'href') !== null,
        );
        $text = self::blocks(
            $text,
            '~<(img)(?=\s)~i',
            '>',
            '',
            static function (string $tag): string {
                $url = self::safeUrl((string) self::attribute($tag, 'src'));

                return $url === null ? '' : '[img]' . $url . '[/img]';
            },
            static fn (string $tag): bool => self::attribute($tag, 'src') !== null,
        );

        // Headings.
        $sizes = ['h1' => 6, 'h2' => 5, 'h3' => 4, 'h4' => 3, 'h5' => 3, 'h6' => 2];
        $text  = self::blocks(
            $text,
            '~<(h[1-6])\b~i',
            '>',
            '</%s>',
            static fn (string $block, string $tag, string $title): string => "\n[size=" . $sizes[strtolower(substr($tag, 1, 2))] . '][b]' . $title . "[/b][/size]\n",
        );

        // Tags with the same meaning in BBCode. The attributes of these tags are dropped.
        $pairs = [
            'b'     => 'b', 'strong' => 'b', 'i' => 'i', 'em' => 'i', 'u' => 'u', 's' => 's', 'strike' => 's', 'del' => 's',
            'sup'   => 'sup', 'sub' => 'sub', 'blockquote' => 'quote', 'ul' => 'ul', 'ol' => 'ol', 'li' => 'li',
            'table' => 'table', 'tr' => 'tr', 'th' => 'th', 'td' => 'td',
        ];

        foreach ($pairs as $tag => $bbcode) {
            $text = self::replace('~<' . $tag . '(?:\s[^<>]*)?>~i', '[' . $bbcode . ']', $text);
            $text = self::replace('~</' . $tag . '\s*>~i', '[/' . $bbcode . ']', $text);
        }

        // The parts of a table have no tag in BBCode: they were shown as text.
        $text = self::replace('~</?(?:thead|tbody|tfoot)(?:\s[^<>]*)?>~i', '', $text);

        // Paragraphs and line breaks.
        $text = self::replace('~</p\s*>~i', "\n\n", $text);
        $text = self::replace('~<p(?:\s[^<>]*)?>~i', '', $text);
        $text = self::replace('~<br\s*/?>~i', "\n", $text);
        $text = self::replace('~</?div(?:\s[^<>]*)?>~i', "\n", $text);
        $text = self::replace('~<hr\s*/?>~i', "\n", $text);

        // The ampersand of an address or a text, the parser escapes the result again.
        return str_ireplace('&amp;', '&', $text);
    }

    /**
     * Markdown in a line of text: code, links, images, bold, italic and strikethrough.
     *
     * @param   string  $text  The text.
     *
     * @since   Kunena 8.0
     */
    private function inline(string $text): string
    {
        // Code in a line, before the backslashes: in code they are text (a regular expression, a path of Windows lost them). One in front of the
        // mark makes it plain text.
        $text = self::replace('/(?<!\\\\)`([^`\n]+)`/', fn (array $m): string => $this->codeInLine($m[1]), $text);

        // A backslash makes the next character plain text.
        $text = self::replace('/\\\\([\\\\`*_{}\[\]()#+\-.!>|~])/', fn (array $m): string => $this->stash($m[1]), $text);

        // The item of a BBCode list is a tag: with two of them in a line ([list][*]a[*]b[/list]) their stars were the marks of italic text.
        $text = self::replace('/\[\*\](?!\()/', fn (array $m): string => $this->stash($m[0]), $text);

        // Images and links: the address must be allowed. After a try which fails the search goes on behind its text (SKIP): the brackets in it
        // have the same end, and a long row of them was read again from each one.
        $text = self::replace(
            '/!\[[^\]\n]*+(*SKIP)\]\(\s*<?(' . self::ADDRESS . ')>?(?:\s+"[^"\n]*")?\s*\)/',
            function (array $m): string {
                $url = self::safeUrl($m[1]);

                return $url === null ? $m[0] : $this->stash('[img]' . $url . '[/img]');
            },
            $text,
        );
        $text = self::replace(
            '/\[([^\]\n]++)(*SKIP)\]\(\s*<?(' . self::ADDRESS . ')>?(?:\s+"[^"\n]*")?\s*\)/',
            function (array $m): string {
                $url = self::safeUrl($m[2]);

                return $url === null ? $m[0] : $this->stash('[url=' . $url . ']' . $this->inline($m[1]) . '[/url]');
            },
            $text,
        );
        $text = self::replace(
            '/<((?:https?:\/\/|mailto:)[^\s<>]+)>/i',
            function (array $m): string {
                $url = self::safeUrl($m[1]);

                return $url === null ? $m[0] : $this->stash('[url]' . $url . '[/url]');
            },
            $text,
        );

        // The cells of a BBCode table are texts of their own: the star in one cell was the end of the italic text of another one.
        $parts = preg_split('~(\[/?(?:table|tr|td|th)\b[^\]]*\])~i', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        return implode('', array_map(self::emphasis(...), $parts));
    }

    /**
     * Bold, italic and strikethrough in a text without cells, code and links.
     *
     * @param   string  $text  The text.
     *
     * @since   Kunena 8.0
     */
    private static function emphasis(string $text): string
    {
        // An underscore inside a word is not a mark.
        // Italic text which begins with a bold part (***bold** and more*): the bold tag was opened first and closed first, and the rest was not italic.
        $text = self::replace('/(?<![\w*])\*{3}(?=[^\s*])([^*]++)(?<=\S)\*\*(?!\*)([^*]++)(?<=\S)\*(?![\w*])/', '[i][b]$1[/b]$2[/i]', $text);
        // Italic text at the end of a bold part, or all of it (**bold *both***, ***both***): the first two of the three stars closed the bold text,
        // so its tags were crossed, and the BBCode check listed the message.
        $text = self::replace('/(?<![\w*])\*\*(?=\S)([^*]*+)(?<!\w)\*(?=[^\s*])([^*]++)(?<=\S)\*{3}(?!\*)/', '[b]$1[i]$2[/i][/b]', $text);
        $text = self::marks($text, '/\*\*(?=\S)/', '/(?<=\S)\*\*/', 2, 'b');
        // (Of every alphabet: in a Cyrillic name of a file they were marks.)
        $text = self::marks($text, '/(?<![\w])__(?=\S)/u', '/(?<=\S)__(?![\w])/u', 2, 'b');
        $text = self::marks($text, '/(?<![\w*])\*(?=[^\s*])/', '/(?<=[^\s*])\*(?![\w*])/', 1, 'i');
        $text = self::marks($text, '/(?<![\w])_(?=[^\s_])/u', '/(?<=[^\s_])_(?![\w])/u', 1, 'i');

        return self::marks($text, '/~~(?=\S)/', '/(?<=\S)~~/', 2, 's');
    }

    /**
     * Is an item behind empty lines one of the open lists: deeper than the last list, or of the same kind as the list it goes to.
     *
     * @param   array   $stack   The open lists (type, indent), the deepest one last.
     * @param   int     $indent  The indent of the item.
     * @param   string  $type    ol or ul.
     *
     * @since   Kunena 8.0
     */
    private function continuesList(array $stack, int $indent, string $type): bool
    {
        if ($indent > end($stack)['indent']) {
            return true;
        }

        // The same way to the list of the item as in markdown().
        while (\count($stack) > 1 && $indent < end($stack)['indent']) {
            array_pop($stack);
        }

        return end($stack)['type'] === $type;
    }

    /**
     * An item of a Markdown list.
     *
     * @param   string  $line  The line.
     *
     * @return  array{int, string, string, int}|null  The indent, the kind of the list (ol or ul), the text and the number; null for another line.
     *
     * @since   Kunena 8.0
     */
    private function listItem(string $line): ?array
    {
        if (!preg_match('/^([ \t]*)([-*+]|\d{1,9}[.)])[ \t]+(.+)$/', $line, $m) || preg_match('/^[ \t]*([-*_])([ \t]*\1){2,}[ \t]*$/', $line)) {
            return null;
        }

        return [\strlen(str_replace("\t", '    ', $m[1])), ctype_digit($m[2][0]) ? 'ol' : 'ul', $m[3], (int) $m[2]];
    }

    /**
     * Markdown, line by line: headings, quotes, lists and tables. The text of the lines is converted by inline().
     *
     * @param   string  $text   The message.
     * @param   int     $depth  The number of quotes around the text.
     *
     * @since   Kunena 8.0
     */
    private function markdown(string $text, int $depth = 0): string
    {
        $lines = explode("\n", $text);
        $out   = [];

        /** @var list<array<string, mixed>> $stack The open lists (filled below; the closure takes it by reference). */
        $stack = [];
        $count = \count($lines);

        $closeLists = static function () use (&$out, &$stack): void {
            while ($stack) {
                $list  = array_pop($stack);
                $out[] = '[/li][/' . $list['type'] . ']';
            }
        };

        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];

            // List item.
            // A list starts with 1: "2. No, that is wrong" (an answer to the second question) was shown as "1. No, that is wrong". Such a line
            // stays text, with its number. So does a 0.
            $found = $this->listItem($line);

            if ($found && ($found[1] === 'ul' || $found[3] === 1 || ($stack && $this->continuesList($stack, $found[0], $found[1])))) {
                [$indent, $type, $content] = $found;
                $item                      = '[li]' . $this->inline($content);

                if (!$stack || $indent > end($stack)['indent']) {
                    $stack[] = ['type' => $type, 'indent' => $indent];
                    $out[]   = '[' . $type . ']' . $item;
                } else {
                    while (\count($stack) > 1 && $indent < end($stack)['indent']) {
                        $list  = array_pop($stack);
                        $out[] = '[/li][/' . $list['type'] . ']';
                    }

                    // An item of the other kind starts a list of its own: a number behind a bullet was a bullet, and the next number was text.
                    if (end($stack)['type'] === $type) {
                        $out[] = '[/li]' . $item;

                        continue;
                    }

                    // Less deep than the list which ended here, but still deeper than this one: the new list is in its item.
                    if ($indent <= end($stack)['indent']) {
                        $list  = array_pop($stack);
                        $out[] = '[/li][/' . $list['type'] . ']';
                    }

                    $stack[] = ['type' => $type, 'indent' => $indent];
                    $out[]   = '[' . $type . ']' . $item;
                }

                continue;
            }

            // Empty lines before the next item of the same list do not end it: each item was a list of its own, and every number was 1.
            if ($stack && trim($line) === '') {
                $next = $i + 1;

                while ($next < $count && trim($lines[$next]) === '') {
                    $next++;
                }

                $found = $next < $count ? $this->listItem($lines[$next]) : null;

                if ($found && $this->continuesList($stack, $found[0], $found[1])) {
                    $i = $next - 1;

                    continue;
                }
            }

            $closeLists();

            // Heading. The marks at its end are closing marks only behind a space: "What is new in C#" lost its last letter.
            if (preg_match('/^[ \t]{0,3}(#{1,6})[ \t]+(.+?)(?:[ \t]++#++)?[ \t]*+$/', $line, $m)) {
                $sizes = [1 => 6, 2 => 5, 3 => 4, 4 => 3, 5 => 3, 6 => 2];
                $out[] = '[size=' . $sizes[\strlen($m[1])] . '][b]' . $this->inline($m[2]) . '[/b][/size]';

                continue;
            }

            // Quote: all following lines which start with ">". Every level copies the text of the quote, so the levels are
            // limited: thousands of ">" used all the memory of the page. Deeper marks stay text.
            if ($depth < self::MAX_QUOTE_DEPTH && preg_match('/^[ \t]{0,3}>[ \t]?(.*)$/', $line, $m)) {
                $quote = [$m[1]];

                while ($i + 1 < $count && preg_match('/^[ \t]{0,3}>[ \t]?(.*)$/', $lines[$i + 1], $next)) {
                    $quote[] = $next[1];
                    $i++;
                }

                // Code of more lines is found only now, without the ">" of its lines: its marks were shown, and its text was Markdown.
                $out[] = '[quote]' . $this->markdown($this->fencedCode(implode("\n", $quote)), $depth + 1) . '[/quote]';

                continue;
            }

            // Table: a row with a pipe, followed by the row with the dashes. One dash in a column is enough ("|:-:|" and "|--|" were text), but
            // a row without a pipe needs three: a "-" alone is no table.
            if (str_contains($line, '|') && $i + 1 < $count && preg_match('/^(?=.*(?:\||-{3}))[ \t]*\|?[ \t]*:?-+:?[ \t]*(\|[ \t]*:?-+:?[ \t]*)*\|?[ \t]*$/', $lines[$i + 1])
                // A line of dashes only is the row of one column: below "Volvo | 2004 | 200000 km" it is a separating line, which was lost.
                && (str_contains($lines[$i + 1], '|') || \count(self::cells($line)) === 1)) {
                $rows = ['[tr]' . $this->tableCells($line, 'th') . '[/tr]'];
                $i++;

                while ($i + 1 < $count && str_contains($lines[$i + 1], '|')) {
                    $i++;
                    $rows[] = '[tr]' . $this->tableCells($lines[$i], 'td') . '[/tr]';
                }

                $out[] = '[table]' . implode("\n", $rows) . '[/table]';

                continue;
            }

            $out[] = $this->inline($line);
        }

        $closeLists();

        return implode("\n", $out);
    }

    /**
     * Replace the text between two marks of Markdown by a tag. The text is read once: an
     * expression reads the rest of the line again for each mark which is never closed.
     *
     * @param   string  $text   A line of text.
     * @param   string  $open   The expression for the opening mark.
     * @param   string  $close  The expression for the closing mark.
     * @param   int     $size   The number of characters of a mark.
     * @param   string  $tag    The tag of BBCode.
     *
     * @since   Kunena 8.0
     */
    private static function marks(string $text, string $open, string $close, int $size, string $tag): string
    {
        $out  = '';
        $from = 0;

        // At least one character is between the marks (a whole one: PCRE refuses a start inside a letter of more bytes). No closing mark behind
        // this one: neither behind the next ones.
        while (
            preg_match($open, $text, $begin, PREG_OFFSET_CAPTURE, $from)
            && $begin[0][1] + $size < \strlen($text)
            && preg_match($close, $text, $end, PREG_OFFSET_CAPTURE, $begin[0][1] + $size + \strlen(mb_substr(substr($text, $begin[0][1] + $size, 4), 0, 1, 'UTF-8')))
        ) {
            $start = $begin[0][1] + $size;
            $out .= substr($text, $from, $begin[0][1] - $from) . "[$tag]" . substr($text, $start, $end[0][1] - $start) . "[/$tag]";
            $from = $end[0][1] + $size;
        }

        return $out . substr($text, $from);
    }

    /**
     * The number of quotes (">") at the start of the line of a place in the text.
     *
     * @param   string  $text   The text.
     * @param   int     $place  The place.
     *
     * @since   Kunena 8.0
     */
    private static function quoteLevels(string $text, int $place): int
    {
        $line = $place > 0 ? strrpos($text, "\n", $place - 1 - \strlen($text)) : false;

        preg_match('/\G(?:[ \t]{0,3}>[ \t]?)*/', substr($text, $line === false ? 0 : $line + 1, 200), $m);

        return min(self::MAX_QUOTE_DEPTH, substr_count($m[0] ?? '', '>'));
    }

    /**
     * Replace in a text. A text which the expression can not read (PHP gives null then) stays as it is: the whole message was empty.
     *
     * @param   string           $pattern      The expression.
     * @param   string|callable  $replacement  The new text, or the function which gives it.
     * @param   string           $text         The text.
     *
     * @since   Kunena 8.0
     */
    private static function replace(string $pattern, string|callable $replacement, string $text): string
    {
        return (\is_string($replacement) ? preg_replace($pattern, $replacement, $text) : preg_replace_callback($pattern, $replacement, $text)) ?? $text;
    }

    /**
     * @param   string  $text  Text with markers.
     *
     * @return  string  The text with the protected pieces back in place.
     *
     * @since   Kunena 8.0
     */
    private function restore(string $text): string
    {
        // A protected piece can contain markers of another piece.
        for ($i = 0; $i < 10 && str_contains($text, "\x1A"); $i++) {
            $text = self::replace('/\x1A(\d+)\x1B/', fn (array $m): string => $this->store[(int) $m[1]] ?? '', $text);
        }

        return $text;
    }

    /**
     * Check an address: only web addresses, mail addresses and paths of the site are allowed.
     *
     * @param   string  $url  The address.
     *
     * @return  string|null  The address, null when it is not allowed.
     *
     * @since   Kunena 8.0
     */
    public static function safeUrl(string $url): ?string
    {
        $url = trim(htmlspecialchars_decode($url, ENT_QUOTES));

        // Brackets behind the host (?list[]=1) would end the tag: they are written as in an encoded address. The link was lost,
        // also with an apostrophe (Guns_N'_Roses).
        if (preg_match('~^((?:https?:/)?/[^/?#]*+)(.*)$~is', $url, $m)) {
            $url = $m[1] . str_replace(['[', ']', "'"], ['%5B', '%5D', '%27'], $m[2]);
        }

        if (!preg_match('~^(?:https?://|mailto:|/(?!/))[^\s"\'<>\[\]\\\\\x00-\x1F]+$~i', $url)) {
            return null;
        }

        return $url;
    }

    /**
     * Keep a piece of text out of the conversion.
     *
     * @param   string  $value  The text.
     *
     * @return  string  A marker for the text.
     *
     * @since   Kunena 8.0
     */
    private function stash(string $value): string
    {
        $this->store[] = $value;

        return "\x1A" . (\count($this->store) - 1) . "\x1B";
    }

    /**
     * The texts of the cells of a row of a Markdown table.
     *
     * @param   string  $row  The row.
     *
     * @return  list<string>
     *
     * @since   Kunena 8.0
     */
    private static function cells(string $row): array
    {
        // One line at each side is the border: with all of them an empty first cell was lost, and the values stood one column too far to the
        // left. A line with a backslash belongs to the text of its cell.
        return preg_split('/(?<!\\\\)\|/', self::replace('/^\||(?<!\\\\)\|$/D', '', trim($row))) ?: [$row];
    }

    /**
     * @param   string  $row  A row of a Markdown table.
     * @param   string  $tag  th or td.
     *
     * @since   Kunena 8.0
     */
    private function tableCells(string $row, string $tag): string
    {
        $out = '';

        foreach (self::cells($row) as $cell) {
            $out .= '[' . $tag . ']' . $this->inline(str_replace('\\|', '|', trim($cell))) . '[/' . $tag . ']';
        }

        return $out;
    }

    /**
     * Convert a message to BBCode.
     *
     * @param   string  $text      The message.
     * @param   bool    $markdown  Understand Markdown.
     * @param   bool    $html      Understand a safe subset of HTML.
     *
     * @return  string  The message as BBCode.
     *
     * @since   Kunena 8.0
     */
    public static function toBBCode(string $text, bool $markdown, bool $html): string
    {
        if ((!$markdown && !$html) || $text === '') {
            return $text;
        }

        return (new self())->convert($text, $markdown, $html);
    }
}
