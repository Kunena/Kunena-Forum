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

// phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- The parser of NBBC calls the methods of the tags by the names in the list of the tags (DoQuote...).

use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Joomla\String\StringHelper;
use Joomla\Uri\UriHelper;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeFilesTrait;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeHiddenTrait;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeLinksTrait;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeMediaTrait;
use Kunena\Forum\Libraries\BBCode\Library\BBCodeTextTrait;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Event\KunenaBbcodeConstructEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Html\KunenaLinkPreview;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Nbbc\BBCode;
use Nbbc\BBCodeLibrary;

require_once KPATH_FRAMEWORK . '/External/Nbbc/src/BBCode.php';
require_once KPATH_FRAMEWORK . '/External/Nbbc/src/BBCodeLibrary.php';
require_once KPATH_FRAMEWORK . '/External/Nbbc/src/BBCodeException.php';
require_once KPATH_FRAMEWORK . '/External/Nbbc/src/BBCodeLexer.php';
require_once KPATH_FRAMEWORK . '/External/Nbbc/src/Debugger.php';

// The contents of [hide], [confidential], [private], [spoiler], [attachment] and [code] are left out where they must not be seen: the
// excerpts, feeds and e-mails (KunenaParser::stripBBCode()) and the quotes of a reply (KunenaMessageQuotes::block()).

/**
 * @see     \Nbbc\BBCode;
 * Class KunenaBBCode
 *
 * @since   6.0
 */
class KunenaBBCode extends BBCode
{
    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $autoLink_disable = 0;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public $parent = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $output_limit = 0;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $text_length = 0;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public $url_target = null;

    /**
     * @var     KunenaBBCodeLibrary
     * @since   Kunena 6.0
     */
    protected $defaults;

    /**
     * @var     array|array[]
     * @since   Kunena 6.0
     */
    protected $tag_rules;

    /**
     * @var     array|string[]
     * @since   Kunena 6.0
     */
    protected $smileys;

    /**
     * @var     array|string[]
     * @since   Kunena 6.0
     */
    protected $url_pattern;

    /**
     * @var     KunenaConfig
     * @since   Kunena 6.0
     */
    public $config;

    public $context;

    /**
     * The link cards of the message which is parsed now.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    protected $linkCards = 0;

    /**
     * The most articles which a message shows. Each one is read from the database and prepared by the content plugins, and a message
     * of a few thousand tags [article=full]1[/article] kept the server busy at every view of its topic.
     *
     * @since   Kunena 8.0
     */
    public const int MAX_ARTICLES = 10;

    /**
     * The articles of the message which is parsed now.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public $articles = 0;

    /**
     * The open [url] tags without a definition: their text is the address, so it is not auto-linked.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public $urlWithoutDefinition = 0;

    /**
     * Leave the codes of the emoticons of the forum out of the text: for the plain text of a post (KunenaParser::stripBBCode()).
     *
     * @var     boolean
     * @since   Kunena 8.0
     */
    public bool $withoutEmoticons = false;

    /**
     * The next text is BBCode already: its Markdown and HTML were converted before (KunenaParser::stripBBCode()).
     *
     * @var     boolean
     * @since   Kunena 8.0
     */
    public bool $converted = false;

    /**
     * Use KunenaBbcode::getInstance() instead.
     *
     * @internal
     *
     * @param   bool  $relative  relative
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function __construct($relative = true)
    {
        parent::__construct();
        $this->defaults  = new KunenaBBCodeLibrary();
        $this->tag_rules = $this->defaults->default_tag_rules;

        // Only the emoticons of the forum: the pictures of the built-in codes of the parser are not there, so ":/" and ":-D" were broken images, also with the
        // emoticons turned off.
        $this->smileys = array_intersect_key($this->defaults->default_smileys, $this->defaults->emoticons);

        if (empty($this->smileys)) {
            $this->SetEnableSmileys(false);
        }

        $this->config = KunenaFactory::getConfig();

        if (JDEBUG && $this->config->debug && KunenaForum::isDev()) {
            /*
             * Uncomment the two lines only when need to have the log of debug else it's way too slow
             *
             * $this->setDebug(true);
             * $this->setLogFile(Factory::getApplication()->get('log_path'). '/kunena.NBBC_BBCODE.php');
             */
        }

        $this->SetSmileyDir(JPATH_ROOT);
        $this->SetSmileyURL($relative ? Uri::root(true) : rtrim(Uri::root(), '/'));
        $this->SetDetectURLs(true);
        // The following call works with a hack in Nbbc\BBCode class in the method fillTemplate
        $this->SetURLPattern([$this, 'parseUrl']);
        $this->SetURLTarget('_blank');

        $dispatcher = Factory::getApplication()->getDispatcher();
        PluginHelper::importPlugin('kunena');
        $dispatcher->dispatch('onKunenaBbcodeConstruct', new KunenaBbcodeConstructEvent('onKunenaBbcodeConstruct', [
            'this' => $this,
        ]));

        // Load Kunena Library Language file as this method can also be used outside Kunena (e.g. EasySocial)
        KunenaFactory::loadLanguage('com_kunena.libraries', 'admin');
    }

    /**
     * @param   string  $string  string
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    protected function autoDetectURLs($string): array
    {
        // The text of [url]address[/url] is the address as written: one address chunk, encoded, without links or smileys. So is the
        // text of every other link ([url=...] counts in autoLink_disable): an address in it was made a link inside the link
        // ([url=https://a.example]https://a.example[/url] gave <a><a>...</a></a>, or a frame of an embed in a link).
        if ($this->urlWithoutDefinition > 0 || $this->autoLink_disable > 0) {
            $text = $this->withoutEmoticons ? $this->removeEmoticons((string) $string) : (string) $string;

            return ['', htmlspecialchars($text, ENT_QUOTES, 'UTF-8')];
        }

        return $this->splitAddresses($string);
    }

    /**
     * Take the codes of the emoticons of the forum out of a text, where the page shows an emoticon for them: not in an address, and
     * not in the text of a link.
     *
     * @param   string  $text  The text, not encoded.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private function removeEmoticons(string $text): string
    {
        // The open tags tell whether the text is in a link: autoLink_disable is never lowered in the plain mode.
        if (!$this->enable_smileys || !$this->defaults->emoticons || !empty($this->start_tags['url'])) {
            return $text;
        }

        if ($this->smiley_regex === false) {
            $this->rebuildSmileys();
        }

        $chunks = $this->splitAddresses($text, false);

        // The text could not be split.
        if (!$chunks) {
            return $text;
        }

        foreach ($chunks as $index => $chunk) {
            // Text, address, text, address. The parser also knows codes which are not of the forum (D: and :/): those are text.
            if (!($index & 1)) {
                $chunks[$index] = preg_replace_callback(
                    $this->smiley_regex,
                    fn ($match) => isset($this->defaults->emoticons[$match[0]]) ? '' : $match[0],
                    $chunk
                );
            }
        }

        return implode('', $chunks);
    }

    /**
     * Split a text in its addresses and the text between them: text, address, text, address...
     *
     * @param   string  $string  The text.
     * @param   bool    $links   Make the links (or the embeds, the cards) of the addresses. False: the addresses as written.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    private function splitAddresses($string, bool $links = true): array
    {
        // After its start an address is one character or (group) and then, as often as possible, a run of characters up to a (group),
        // or else up to the last character which may end an address. So a text matches in one way only: with a repeated [^\s()<>]+ the
        // punctuation of "www.;;;;;;" was tried in every possible split, twice the work for each character, at every view of the post.
        // The name before an @ is matched whole from its first character, and from a later one only its last word: a long "a.a.a.a" was
        // read to its end again from each of its letters. (An address with a name and an @ stays text, whatever part is matched.)
        // The signs of Chinese and Japanese end an address: no space comes behind it, and the rest of the sentence was in the link.
        $signs  = '。，、；：！？（）「」『』【】《》';
        $search = preg_split('/(?xi)
		\b
		(
			(?:
				(?:https?|ftp):\/\/
				|
				www\d{0,3}\.
				|
				mailto:
				|
				(?<![a-zA-Z0-9._-])[a-zA-Z0-9._-]{2,}+@
				|
				(?:[a-zA-Z0-9_]{2,}+[.-]?|[.-]{2,}+[a-zA-Z0-9_]?|[a-zA-Z0-9._-]{2})@
			)
			(?:
				[^\s()<>' . $signs . ']
				|
				\((?:[^\s()<>' . $signs . ']++|\([^\s()<>' . $signs . ']++\))*+\)
			)
			(?:
				[^\s()<>' . $signs . ']*+\((?:[^\s()<>' . $signs . ']++|\([^\s()<>' . $signs . ']++\))*+\)
				|
				[^\s()<>' . $signs . ']*[^\s`!()\[\]{};:\'"\.,<>?«»“”‘’™…؟' . $signs . ']
			)++
		)/u', $string, -1, PREG_SPLIT_DELIM_CAPTURE);

        $output = [];

        if ($search !== false) {
            foreach ($search as $index => $token) {
                // The tokens alternate: text, address, text, address. Text is escaped later, so it must stay a text token.
                if ($index & 1) {
                    if (preg_match("/^(https?|ftp|mailto):/ui", $token)) {
                        // Protocol has been provided, so just use it as-is.
                        $url = $token;
                    } else {
                        // Add scheme to emails and raw domain URLs. An "@" in the path (www.youtube.com/@name) makes no e-mail address.
                        $url = (preg_match('~^[^/@]+@~', $token) ? 'mailto:' : 'http://') . $token;
                    }

                    // Never start URL from the middle of text (except for punctuation and symbols: "Site:https://...", a pointing hand).
                    $invalid = preg_match('#[^\s`!()\[\]{}:;\'"\.,<>?«»“”‘’„‚–—•…。，、；：！？（）「」『』【】《》\p{So}\x{FE0F}]$#u', $search[$index - 1]);
                    $invalid |= !$this->IsValidURL($url, true);

                    // We have a full, complete, and properly-formatted URL, with protocol.
                    // Now we need to apply the $this->getURLPattern() template to turn it into HTML.
                    $params = UriHelper::parse_url($url);

                    $isMail = str_starts_with($url, 'mailto:');

                    if ($invalid || (!$isMail && (empty($params['host']) || !empty($params['pass'])))) {
                        $output[$index - 1] .= $token;
                        $output[$index]     = '';
                    } elseif (!$links) {
                        $output[$index] = $token;
                    } elseif ($isMail) {
                        $email = StringHelper::substr($url, 7);

                        // Not in [email]: the script which hides the address is no address for the tag, and the page showed the tags.
                        if (empty($this->start_tags['email']) && $this->canCloakEmail($params)) {
                            $output[$index] = HTMLHelper::_('email.cloak', $email, $this->IsValidEmail($email));
                        } else {
                            $output[$index] = $email;
                        }
                    } else {
                        $params['url']  = $url;
                        $params['link'] = $url;
                        $params['text'] = $token;
                        // Only an address on a line of its own can be a card: a card cuts a sentence in two.
                        $params['alone'] = trim((string) $string) === $token && $this->isAloneOnLine();
                        $output[$index]  = $this->FillTemplate($this->getURLPattern(), $params);
                    }
                } else {
                    $output[$index] = $token;
                }
            }
        }

        return $output;
    }

    /**
     * Does the text which is parsed now stand on a line of its own: only blanks and tags in the line ([b], [size]...) between it
     * and the end of the line, the end of the message or a tag which makes a block ([quote], [*]...), on both sides?
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function isAloneOnLine(): bool
    {
        // The tokens of the message: text, and the tags, blanks and new lines between it. The lexer points after the text.
        $tokens  = $this->lexer->input ?? [];
        $current = ($this->lexer->ptr ?? 0) - 1;

        foreach ([-1, 1] as $step) {
            for ($index = $current + $step; isset($tokens[$index]); $index += $step) {
                $token = (string) $tokens[$index];

                if (strpbrk($token, "\r\n") !== false || str_starts_with($token, '-----')) {
                    break;
                }

                if (trim($token) === '') {
                    continue;
                }

                $name = preg_match('#^\[\s*/?\s*([^\s=\]]+)#', $token, $match) ? strtolower($match[1]) : '';

                // Text, also in square brackets which are no tag.
                if (!isset($this->tag_rules[$name])) {
                    return false;
                }

                // A tag without a class ([quote], [center]...) is a block, as for the parser.
                if ($name === 'br' || !\in_array($this->tag_rules[$name]['class'] ?? $this->root_class, ['inline', 'link'], true)) {
                    break;
                }
            }
        }

        return true;
    }

    /**
     * @param   mixed  $params  params
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function canCloakEmail(&$params): bool
    {
        // Not in an e-mail: the address is hidden from the reader too, whose mail program runs no script.
        if (!empty($this->context)) {
            return false;
        }

        if (PluginHelper::isEnabled('content', 'emailcloak')) {
            $plugin = PluginHelper::getPlugin('content', 'emailcloak');
            $params = new Registry($plugin->params);

            if ($params->get('mode', 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Used for Smart Auto Linking, it loads the content of the url given to search the title from it
     *
     * @param   string  $url  url
     *
     * @return string
     *
     * @since   Kunena 6.0
     */
    public function get_title(string $url): string
    {
        // The title comes from the cache of the link cards: the other site is asked once for a week, not at every view of the topic
        // (and at most a few times for a page). It is plain text, so it is only encoded for our HTML.
        $card = KunenaLinkPreview::get($url);

        return $card ? htmlspecialchars((string) $card['title'], ENT_QUOTES, 'UTF-8') : '';
    }

    /**
     * Is the host of the link one of the domains of the list (or a subdomain of one): the own domains of the site, whose links
     * get no rel="nofollow noopener noreferrer".
     *
     * @param   string  $url   The address of the link.
     * @param   string  $list  The domains, one on each line (blanks, commas and semicolons also separate them).
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isOwnDomain(string $url, string $list): bool
    {
        // PHP and the browsers read a backslash or a user before the host differently (http://evil.org\@example.com/ opens
        // evil.org): such a link is never an own domain.
        if (str_contains($url, '\\') || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '') {
            return false;
        }

        foreach (preg_split('/[\s,;]+/', strtolower($list), -1, PREG_SPLIT_NO_EMPTY) as $domain) {
            // An entry may be written as an address: only its host counts.
            $domain = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $domain);
            $domain = ltrim(preg_split('#[/?\#:]#', $domain, 2)[0], '.');

            if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*$/', $domain)) {
                continue;
            }

            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The address of an emoticon of Kunena, rebuilt with the address of the current site: the editor stores emoticons as an image
     * path in the message, which breaks when the site moves to or from a (sub)folder or to another domain.
     *
     * @param   string  $url        The address of the image tag.
     * @param   string  $smileyUrl  The address of the site the emoticons are served from (without a trailing slash).
     * @param   string  $smileyDir  The folder of the site the emoticons are in.
     *
     * @return  string|null  The rebuilt address, or null when the address is not an existing emoticon of Kunena.
     *
     * @since   Kunena 8.0
     */
    public static function emoticonUrl(string $url, string $smileyUrl, string $smileyDir): ?string
    {
        if (!preg_match('#^(?:https?://[^/]+)?(?:/[^?\#]*)?/media/kunena/emoticons/([^/?\#]+)$#i', $url, $matches)) {
            return null;
        }

        $file = $matches[1];

        // On Windows is_file() follows ..\ out of the folder of the emoticons.
        if (str_contains($file, '\\') || $file === '.' || $file === '..') {
            return null;
        }

        if (!is_file($smileyDir . '/media/kunena/emoticons/' . $file)) {
            return null;
        }

        return $smileyUrl . '/media/kunena/emoticons/' . $file;
    }

    /**
     * Which address of the site a link of the URL tag points to: only a non-SEF address (index.php?...) goes through the router;
     * a SEF address (/index.php/forum/...) is kept as written, and index.php/... is resolved against the base path of the site.
     *
     * @param   string  $url   The address of the link.
     * @param   string  $base  The base path of the site, without a trailing slash ('' at the root of the domain).
     *
     * @return  array  ['url' => string, 'route' => bool]
     *
     * @since   Kunena 8.0
     */
    public static function siteLink(string $url, string $base): array
    {
        if (preg_match('#^/?index\.php\?#i', $url)) {
            return ['url' => $url[0] === '/' ? substr($url, 1) : $url, 'route' => true];
        }

        if (preg_match('#^index\.php(?=[/\#]|\z)#i', $url)) {
            return ['url' => $base . '/' . $url, 'route' => false];
        }

        return ['url' => $url, 'route' => false];
    }

    /**
     * The parameters of a map tag as the layouts read them: the zoom which the map dialog of CKEditor wrote as mode=, and the
     * type satellite which both map dialogs wrote as satelite. A map tag of a message which was posted with them shows as chosen.
     *
     * @param   array  $params  The parameters of the tag.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public static function mapParams(array $params): array
    {
        // The map dialog of CKEditor wrote the zoom as mode=, which nothing read.
        if (!isset($params['zoom']) && isset($params['mode'])) {
            $params['zoom'] = $params['mode'];
        }

        // Both map dialogs offered SATELITE, which Google Maps does not know (it showed the road map).
        if (isset($params['type']) && strtolower((string) $params['type']) === 'satelite') {
            $params['type'] = 'satellite';
        }

        return $params;
    }

    /**
     * The words of the alt of an image tag, from the tag as it was written: also several words without quotes (alt=my words, issue
     * #6751); a value in quotes without them. Null when the tag has no alt.
     *
     * @param   string  $tag  The opening tag, for example [img alt="my words" size=200].
     *
     * @return  string|null
     *
     * @since   Kunena 8.0
     */
    public static function imageAlt(string $tag): ?string
    {
        if (!preg_match('/\balt=([^\]=]*?)(?=\s+\w+=|\s*\]|$)/u', $tag, $matches)) {
            return null;
        }

        $alt = trim($matches[1]);

        // A value in quotes: the words between them, not the quotes.
        if (preg_match('/^(["\'])(.*)\1$/su', $alt, $quoted)) {
            $alt = trim($quoted[2]);
        }

        return $alt;
    }

    /**
     * Whether an address is an absolute address of the site itself: it starts with the root of the site (Uri::root(), the scheme,
     * the host, the port and the folder), followed by a slash. The images and the links of the site work on a host without a domain
     * too (localhost, a name of an intranet), which the pattern of IsValidURL() refuses.
     *
     * @param   string  $url   The address.
     * @param   string  $root  The root of the site, with or without a trailing slash.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isSiteUrl(string $url, string $root): bool
    {
        if (!preg_match('#^https?://[^/\s]+#i', $root) || preg_match('/\s/u', $url)) {
            return false;
        }

        return stripos($url, rtrim($root, '/') . '/') === 0;
    }

    /**
     * Get global instance from BBCode parser.
     *
     * @param   bool  $relative  relative
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function getInstance($relative = true): KunenaBBCode
    {
        static $instance = false;

        if (!isset($instance[\intval($relative)])) {
            $instance                     = [];
            $instance[\intval($relative)] = new KunenaBBCode($relative);
        }

        $instance[\intval($relative)]->autoLink_disable = 0;
        $instance[\intval($relative)]->withoutEmoticons = false;

        // "&" is escaped again, as the parser does by default. The plain text of a post (KunenaParser::stripBBCode(), for a
        // tooltip or the description of the page) switches that off on this shared parser and left it off: every post shown
        // later in the request kept its "&" and its single quotes as they were typed.
        $instance[\intval($relative)]->SetAllowAmpersand(false);

        return $instance[\intval($relative)];
    }

    /**
     * Whether the text is an e-mail address: the address of a mailto: link, and whether a cloaked address gets its link. It replaces
     * BBCode::isValidEmail() (a name of a method does not tell the case apart), so it must check it too: empty, it refused every
     * address.
     *
     * @param   string  $email  email
     *
     * @return  boolean
     * @since   Kunena 6.0
     */
    public function IsValidEmail($email): bool
    {
        return filter_var((string) $email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * @see     BBCode::IsValidURL()
     * Regular expression taken from https://gist.github.com/729294
     *
     * @param   string  $string     string
     *
     * @param   bool    $email_too  email
     *
     * @param   bool    $local_too  local
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function IsValidURL($string, $email_too = true, $local_too = false)
    {
        // The path, the query (example.com?ref=1) or the place of the page (example.com#top) may follow the host, and a host may have several
        // hyphens in a row (xn--mller-kva.de, a name with other letters) and an underscore: these addresses were refused, and [url=...] lost them.
        // Every part is read once, also of a text which is no address. A host name is letters and digits with hyphens between
        // them: with ([a-z0-9]+-?)* a wrong name took twice the work for each letter. The \S+ before an @ is the user, with or without
        // a password: with \S+(:\S*)?@ the rest was read again from each colon. (*COMMIT): what follows the slash after a host is the
        // same for every @ before it, and is not read again for each of them. (The regular expressions of PhpStorm do not know (*COMMIT).)
        // language=TEXT
        static $re = '_^(?:(?:https?|ftp)://)(?:\S+@)?(?:(?!10(?:\.\d{1,3}){3})(?!127(?:\.\d{1,3}){3})(?!169\.254(?:\.\d{1,3}){2})(?!192\.168(?:\.\d{1,3}){2})(?!172\.(?:1[6-9]|2\d|3[0-1])(?:\.\d{1,3}){2})(?:[1-9]\d?|1\d\d|2[01]\d|22[0-3])(?:\.(?:1?\d{1,2}|2[0-4]\d|25[0-5])){2}(?:\.(?:[1-9]\d?|1\d\d|2[0-4]\d|25[0-4]))|(?:[a-z\x{00a1}-\x{ffff}0-9\_]++(?:-++[a-z\x{00a1}-\x{ffff}0-9\_]++)*+)(?:\.[a-z\x{00a1}-\x{ffff}0-9\_]++(?:-++[a-z\x{00a1}-\x{ffff}0-9\_]++)*+)*(?:\.(?:[a-z\x{00a1}-\x{ffff}]{2,}|xn--[a-z0-9-]+)))(?::\d{2,5})?(?:[/?\#](*COMMIT)[^\s]*+)?$_iuS';

        if (empty($string)) {
            return false;
        }

        if ($local_too && $string[0] == '/') {
            $string = 'http://www.domain.com' . $string;
        }

        // An address of the site itself: the pattern needs a domain, which a site on localhost or a name of an intranet has not.
        if ($local_too && self::isSiteUrl($string, Uri::root())) {
            return true;
        }

        if ($email_too && substr($string, 0, 7) == "mailto:") {
            // With a subject or a text behind it (mailto:joe@example.com?subject=Hello).
            return $this->IsValidEmail(explode('?', substr($string, 7))[0]);
        }

        if (preg_match($re, $string)) {
            return true;
        }

        return false;
    }

    /**
     * Parse a message. When Markdown or HTML is enabled in the configuration, the message is converted to BBCode first.
     *
     * @param   string  $string  The message.
     *
     * @return  string  The message as HTML.
     *
     * @since   Kunena 8.0
     */
    public function parse($string)
    {
        $this->linkCards            = 0;
        $this->articles             = 0;
        $this->urlWithoutDefinition = 0;

        $markdown = isset($this->config->enableMarkdown) && $this->config->enableMarkdown;
        $html     = isset($this->config->enableHtml) && $this->config->enableHtml;

        if (($markdown || $html) && !$this->converted) {
            $string = KunenaMarkup::toBBCode((string) $string, (bool) $markdown, (bool) $html);
        }

        $this->converted = false;

        return parent::parse($string);
    }

    /**
     * @param   mixed  $params  params
     *
     * @return  string|void
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function parseUrl($params)
    {
        $url  = $params['url'];
        $text = $params['text'];

        if ($this->config->autoLink) {
            if (preg_match('#^mailto:#ui', $url)) {
                // Cloak email addresses
                $email = $text;

                $layout = KunenaLayout::factory('BBCode/Email');

                if ($layout->getPath()) {
                    return (string) $layout
                        ->set('email', $email)
                        ->set('mailto', $this->IsValidEmail($email));
                }

                if ($this->canCloakEmail($params)) {
                    return HTMLHelper::_('email.cloak', $email, $this->IsValidEmail($email));
                }

                return '<a href="mailto:' . $email . '">' . $email . '</a>';
            }

            // Remove http(s):// from the text
            $text = preg_replace('#^http(s?)://#ui', '', $text);

            if ($this->config->trimLongUrls) {
                // Shorten URL text if they are too long
                $text = preg_replace('#^(.{' . $this->config->trimLongUrlsFront . '})(.{4,})(.{' . $this->config->trimLongUrlsBack . '})$#u', '\1...\3', $text);
            }
        }

        if (!isset($params['query'])) {
            $params['query'] = '';
        }

        if (!isset($params['path'])) {
            $params['path'] = '';
        }

        // No players in the activity streams nor in the e-mails (the context): the mail programs remove a frame, and the link was gone.
        $players = empty($this->parent->forceMinimal) && empty($this->context) && isset($params['host']);

        if ($players) {
            // The players of Spotify and Deezer.
            $embed = ($this->config->autoEmbedSpotify ? KunenaMediaEmbed::spotify($params['host'], $params['path']) : null)
                ?? ($this->config->autoEmbedDeezer ? KunenaMediaEmbed::deezer($params['host'], $params['path']) : null);

            if ($embed !== null) {
                return $embed;
            }
        }

        if ($this->config->autoEmbedSoundcloud && $players) {
            parse_str($params['query'], $query);
            $path = explode('/', $params['path']);

            // The site of SoundCloud only (as the tag [soundcloud]; m. is the one for phones): a link to soundcloud.example.org, a short
            // link (on.soundcloud.com) and a page of help.soundcloud.com became a player which plays nothing, and the link was gone.
            $host = strtolower((string) $params['host']);

            if (\in_array($host, ['soundcloud.com', 'www.soundcloud.com', 'm.soundcloud.com'], true) && !empty($path[1])) {
                // The address is encoded: a quote in it would close the src attribute and add attributes (onload...) to the frame.
                return '<iframe allowtransparency="true" width="100%" height="350" src="https://w.soundcloud.com/player/?url='
                    . htmlspecialchars($params['url'], ENT_QUOTES, 'UTF-8') . '&amp;auto_play=false&amp;visual=true" style="border: 0"></iframe><br />';
            }
        }

        if ($this->config->autoEmbedInstagram && $players) {
            parse_str($params['query'], $query);
            $path = explode('/', $params['path']);

            // Only a post of Instagram becomes the frame: another address of a host with "instagram." (help.instagram.com, a
            // profile with a dot) came back as plain text, without its link.
            if (strstr($params['host'], 'instagram.') && !empty($path[1])) {
                $embed = KunenaBBCodeLibrary::DoInstagram('', '', '', '', '', rtrim($params['url']));

                if (\is_string($embed) && str_contains($embed, '<iframe')) {
                    return $embed;
                }
            }
        }

        if ($this->config->autoEmbedYoutube && $players) {
            // Convert YouTube links to embedded player
            // Also a Short and a live stream (youtube.com/shorts/..., /live/...): they stayed plain links.
            $video = KunenaMediaEmbed::youtube((string) $params['host'], (string) $params['path'], (string) $params['query']);

            if ($video !== null) {
                $start = KunenaMediaEmbed::youtubeStart((string) $params['query']);

                // Always https: behind a proxy which ends the https Joomla sees http, and the browser blocks a player over HTTP in a
                // page over HTTPS. A player over HTTPS works in a page over HTTP too.
                return '<div class="embed-responsive embed-responsive-16by9"><iframe width="425" height="344" src="https://www.youtube-nocookie.com/embed/' . urlencode($video) . ($start ? '?start=' . $start : '') . '" allowfullscreen style="border: 0"></iframe></div>';
            }
        }

        if ($this->config->autoEmbedEbay && empty($this->parent->forceMinimal) && isset($params['host']) && strstr($params['host'], '.ebay.')) {
            parse_str($params['query'], $query);
            $path   = explode('/', $params['path']);
            $itemid = '';

            if (!empty($path[1])) {
                if ($path[1] == 'itm') {
                    // An item number is digits (is_numeric() took 1e400 or a number beyond an int of PHP: renderEbayLayout() threw
                    // a TypeError and the post was an error for every reader).
                    if (isset($path[3]) && KunenaBBCodeLibrary::isEbayItemId($path[3])) {
                        $itemid = $path[3];
                    } elseif (isset($path[2]) && KunenaBBCodeLibrary::isEbayItemId($path[2])) {
                        $itemid = $path[2];
                    }

                    // $itemid starts as an empty string, so isset() was always true: test for an item number.
                    if ($itemid !== '') {
                        // Convert ebay item to embedded widget
                        return KunenaBBCodeLibrary::renderEbayLayout((int) $itemid, (string) $params['url']);
                    }
                    // Without the number of an item the address stays a link: it disappeared from the post.
                }

                // Search and seller (myworld) links have no item number, so they cannot be shown as a widget:
                // renderEbayLayout() needs an int item id and gets an empty string here. Leave them as plain links.
            }
        }

        // A link to a Bluesky post: the post in the frame of Bluesky, which tells its height to bluesky-embed.js.
        if (!empty($this->config->autoEmbedBluesky) && $players) {
            $embed = KunenaMediaEmbed::bluesky($params['host'], $params['path']);

            if ($embed !== null) {
                $document = Factory::getApplication()->getDocument();

                if ($document instanceof HtmlDocument) {
                    $document->getWebAssetManager()->registerAndUseScript(
                        'kunena.bluesky-embed',
                        Uri::root() . 'media/kunena/core/js/bluesky-embed.js',
                        [],
                        ['defer' => true]
                    );
                }

                return $embed;
            }
        }

        // A pasted link (not the url tag) on a line of its own gets a card with the title, the description and the picture of the page.
        if (
            !empty($params['alone']) && $this->config->autoLink && $this->config->linkPreview && empty($this->parent->forceMinimal) && $this->linkCards < (int) $this->config->linkPreviewMax
            && preg_match('#^https?://#i', $url) && !preg_match('#^mailto:#i', $url)
        ) {
            $card   = KunenaLinkPreview::get($url);
            $layout = KunenaLayout::factory('BBCode/LinkCard');

            if ($card && $layout->getPath()) {
                $this->linkCards++;

                return (string) $layout
                    ->set('url', $url)
                    ->set('title', $card['title'])
                    ->set('description', $card['description'])
                    ->set('image', $card['image'])
                    ->set('site', $card['site'])
                    ->set('ownDomain', KunenaBBCode::isOwnDomain($url, (string) $this->config->ownDomains));
            }
        }

        if ($this->config->autoLink) {
            $internal = false;
            $layout   = KunenaLayout::factory('BBCode/URL');

            // The text of a link: "?a=1&section=2" was shown as "?a=1§ion=2" by the browser.
            $text = htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false);

            if ($this->config->smartLinking) {
                $title = $this->get_title($url);

                // Keep the link text when the page title can not be read.
                if ($title !== '') {
                    $text = $title;
                }
            }

            $uri  = Uri::getInstance($url);
            $host = $uri->getHost();

            // The cms will catch most of these well
            if (empty($host) || KunenaRoute::isInternal($url)) {
                $internal = true;
            }

            // The links to the own domains of the site (configuration) get no rel="nofollow noopener noreferrer".
            $own = !$internal && KunenaBBCode::isOwnDomain($url, (string) $this->config->ownDomains);

            if ($layout->getPath()) {
                return (string) $layout
                    ->set('content', $text)
                    ->set('url', $url)
                    ->set('target', $this->url_target)
                    ->set('internal', $internal)
                    ->set('ownDomain', $own);
            }

            $url = htmlspecialchars($url, ENT_COMPAT, 'UTF-8');

            if (strpos($url, '/index.php') !== 0) {
                $rel = $own ? '' : ' rel="nofollow noopener noreferrer"';

                return "<a class=\"bbcode_url\" href=\"{$url}\" target=\"_blank\"{$rel}>{$text}</a>";
            }

            return "<a class=\"bbcode_url\" href=\"{$url}\" target=\"_blank\">{$text}</a>";
        }

        // Auto-linking has been disabled. The address is text of the message, not HTML (it may hold a quote): where the parser
        // put it in an attribute after a cut of the text, it closed the attribute.
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false);
    }
}

/**
 * Class KunenaBbcodeLibrary
 *
 * @since   Kunena 6.0
 */
class KunenaBBCodeLibrary extends BBCodeLibrary // phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses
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
    public $token = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $mapid = 0;

    /**
     * The codes of the emoticons of the forum (code => true), without the built-in ones of the parser. Empty when the template has
     * the emoticons turned off.
     *
     * @var     array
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
