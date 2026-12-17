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
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Filesystem\Folder;
use Joomla\Http\Http;
use Joomla\Http\Transport\Stream;
use Joomla\Registry\Registry;
use Joomla\String\StringHelper;
use Joomla\Uri\UriHelper;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Event\KunenaBbcodeConstructEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Html\KunenaGuestMedia;
use Kunena\Forum\Libraries\Html\KunenaLinkPreview;
use Kunena\Forum\Libraries\Html\KunenaMap;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Nbbc\BBCode;
use Nbbc\BBCodeLibrary;
use stdClass;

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
     * The open [url] tags without a definition: their text is the address, so it is not auto-linked.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public $urlWithoutDefinition = 0;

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

        $this->smileys = $this->defaults->default_smileys;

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
            return ['', htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8')];
        }

        // After its start an address is one character or (group) and then, as often as possible, a run of characters up to a (group),
        // or else up to the last character which may end an address. So a text matches in one way only: with a repeated [^\s()<>]+ the
        // punctuation of "www.;;;;;;" was tried in every possible split, twice the work for each character, at every view of the post.
        // The name before an @ is matched whole from its first character, and from a later one only its last word: a long "a.a.a.a" was
        // read to its end again from each of its letters. (An address with a name and an @ stays text, whatever part is matched.)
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
				[^\s()<>]
				|
				\((?:[^\s()<>]++|\([^\s()<>]++\))*+\)
			)
			(?:
				[^\s()<>]*+\((?:[^\s()<>]++|\([^\s()<>]++\))*+\)
				|
				[^\s()<>]*[^\s`!()\[\]{};:\'"\.,<>?«»“”‘’™]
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
                        // Add scheme to emails and raw domain URLs.
                        $url = (strpos($token, '@') ? 'mailto:' : 'http://') . $token;
                    }

                    // Never start URL from the middle of text (except for punctuation).
                    $invalid = preg_match('#[^\s`!()\[\]{};\'"\.,<>?«»“”‘’]$#u', $search[$index - 1]);
                    $invalid |= !$this->IsValidURL($url, true);

                    // We have a full, complete, and properly-formatted URL, with protocol.
                    // Now we need to apply the $this->getURLPattern() template to turn it into HTML.
                    $params = UriHelper::parse_url($url);

                    if (!$invalid && substr($url, 0, 7) == 'mailto:') {
                        $email = StringHelper::substr($url, 7);

                        if ($this->canCloakEmail($params)) {
                            $output[$index] = HTMLHelper::_('email.cloak', $email, $this->IsValidEmail($email));
                        } else {
                            $output[$index] = $email;
                        }
                    } elseif ($invalid || empty($params['host']) || !empty($params['pass'])) {
                        $output[$index - 1] .= $token;
                        $output[$index]     = '';
                    } else {
                        $params['url']  = $url;
                        $params['link'] = $url;
                        $params['text'] = $token;
                        $output[$index] = $this->FillTemplate($this->getURLPattern(), $params);
                    }
                } else {
                    $output[$index] = $token;
                }
            }
        }

        return $output;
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
        // Every part is read once, also of a text which is no address. A host name is letters and digits with single hyphens between
        // them: with ([a-z0-9]+-?)* a wrong name took twice the work for each letter. The \S+ before an @ is the user, with or without
        // a password: with \S+(:\S*)?@ the rest was read again from each colon. (*COMMIT): what follows the slash after a host is the
        // same for every @ before it, and is not read again for each of them. (The regular expressions of PhpStorm do not know (*COMMIT).)
        // language=TEXT
        static $re = '_^(?:(?:https?|ftp)://)(?:\S+@)?(?:(?!10(?:\.\d{1,3}){3})(?!127(?:\.\d{1,3}){3})(?!169\.254(?:\.\d{1,3}){2})(?!192\.168(?:\.\d{1,3}){2})(?!172\.(?:1[6-9]|2\d|3[0-1])(?:\.\d{1,3}){2})(?:[1-9]\d?|1\d\d|2[01]\d|22[0-3])(?:\.(?:1?\d{1,2}|2[0-4]\d|25[0-5])){2}(?:\.(?:[1-9]\d?|1\d\d|2[0-4]\d|25[0-4]))|(?:[a-z\x{00a1}-\x{ffff}0-9]++(?:-[a-z\x{00a1}-\x{ffff}0-9]++)*+)(?:\.[a-z\x{00a1}-\x{ffff}0-9]++(?:-[a-z\x{00a1}-\x{ffff}0-9]++)*+)*(?:\.(?:[a-z\x{00a1}-\x{ffff}]{2,})))(?::\d{2,5})?(?:/(*COMMIT)[^\s]*+)?$_iuS';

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
            return $this->IsValidEmail(substr($string, 7));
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
        $this->urlWithoutDefinition = 0;

        $markdown = isset($this->config->enableMarkdown) && $this->config->enableMarkdown;
        $html     = isset($this->config->enableHtml) && $this->config->enableHtml;

        if ($markdown || $html) {
            $string = KunenaMarkup::toBBCode((string) $string, (bool) $markdown, (bool) $html);
        }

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

        if (empty($this->parent->forceMinimal) && isset($params['host'])) {
            // The players of Spotify and Deezer.
            $embed = ($this->config->autoEmbedSpotify ? KunenaMediaEmbed::spotify($params['host'], $params['path']) : null)
                ?? ($this->config->autoEmbedDeezer ? KunenaMediaEmbed::deezer($params['host'], $params['path']) : null);

            if ($embed !== null) {
                return $embed;
            }
        }

        if ($this->config->autoEmbedSoundcloud && empty($this->parent->forceMinimal) && isset($params['host'])) {
            parse_str($params['query'], $query);
            $path = explode('/', $params['path']);

            // A host of SoundCloud only (as the tag [soundcloud], with its subdomains: m.soundcloud.com): a link to
            // soundcloud.example.org became a player of SoundCloud which plays nothing, and the link was gone.
            $host = strtolower((string) $params['host']);

            if (($host === 'soundcloud.com' || str_ends_with($host, '.soundcloud.com')) && !empty($path[1])) {
                // The address is encoded: a quote in it would close the src attribute and add attributes (onload...) to the frame.
                return '<iframe allowtransparency="true" width="100%" height="350" src="https://w.soundcloud.com/player/?url='
                    . htmlspecialchars($params['url'], ENT_QUOTES, 'UTF-8') . '&amp;auto_play=false&amp;visual=true" style="border: 0"></iframe><br />';
            }
        }

        if ($this->config->autoEmbedInstagram && empty($this->parent->forceMinimal) && isset($params['host'])) {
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

        if ($this->config->autoEmbedYoutube && empty($this->parent->forceMinimal) && isset($params['host'])) {
            // Convert YouTube links to embedded player
            // Also a Short and a live stream (youtube.com/shorts/..., /live/...): they stayed plain links.
            $video = KunenaMediaEmbed::youtube((string) $params['host'], (string) $params['path'], (string) $params['query']);

            if ($video !== null) {
                // Always https: behind a proxy which ends the https Joomla sees http, and the browser blocks a player over HTTP in a
                // page over HTTPS. A player over HTTPS works in a page over HTTP too.
                return '<div class="embed-responsive embed-responsive-16by9"><iframe width="425" height="344" src="https://www.youtube-nocookie.com/embed/' . urlencode($video) . '" allowfullscreen style="border: 0"></iframe></div>';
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
                        return KunenaBBCodeLibrary::renderEbayLayout((int) $itemid);
                    }

                    return;
                }

                // Search and seller (myworld) links have no item number, so they cannot be shown as a widget:
                // renderEbayLayout() needs an int item id and gets an empty string here. Leave them as plain links.
            }
        }

        // A link to a Bluesky post: the post in the frame of Bluesky, which tells its height to bluesky-embed.js.
        if (!empty($this->config->autoEmbedBluesky) && empty($this->parent->forceMinimal) && isset($params['host'])) {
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

        // A pasted link (not the url tag) gets a card with the title, the description and the picture of the page.
        if (
            $this->config->autoLink && $this->config->linkPreview && empty($this->parent->forceMinimal) && $this->linkCards < (int) $this->config->linkPreviewMax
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
            'allow'    => ['_default' => '/^[a-zA-Z0-9._, -]+$/'],
            'method'   => 'doFont',
            'class'    => 'inline',
            'allow_in' => ['listitem', 'block', 'columns', 'inline', 'link'],
        ],
        // A name, a hex value, or rgb()/hsl() (the colours of CKEditor are hsl(0, 75%, 60%)): the tag of such a colour was left as
        // text. No quote and no ";" reach the style.
        'color' => [
            'mode'     => BBCode::BBCODE_MODE_ENHANCED,
            'allow'    => ['_default' => '/^(?:#?[a-zA-Z0-9._ -]+|(?:rgb|hsl)a?\(\s*[\d.]+%?(?:(?:\s*+[,\/]\s*+|[^\S ]*+ \s*+)[\d.]++%?){2,3}\s*\))$/D'],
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
        'img' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoImage',
            'allow'         => ['size' => '/^\d*x?\d*$/', 'alt' => '/^[^\[\]]*$/u', 'float' => '/\bleft\b|\bright\b/' ],
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns', 'link'],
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
            'allow_in'      => ['listitem', 'block', 'columns'],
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
            'mode'     => BBCode::BBCODE_MODE_ENHANCED,
            'template' => '<span class="bbcode_acronym" data-bs-toggle="tooltip" title="{$_default/e}">{$_content/v}</span>',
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
        'rtl' => [
            'simple_start' => '<div style="direction: rtl;">',
            'simple_end'   => '</div>',
            'class'        => 'inline',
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
            'after_tag'     => "sn",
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
        'tweet' => [
            'mode'          => BBCode::BBCODE_MODE_LIBRARY,
            'method'        => 'DoTweet',
            'class'         => 'block',
            'allow_in'      => ['listitem', 'block', 'columns'],
            'content'       => BBCode::BBCODE_REQUIRED,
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
        'instagram' => [
            'mode'     => BBCode::BBCODE_MODE_LIBRARY,
            'method'   => 'DoInstagram',
            'allow_in' => ['listitem', 'block', 'columns'],
            'class'    => 'block',
            'allow'    => ['colortext' => '/^[\w\d.-_]*$/'],
            'content'  => BBCode::BBCODE_PROHIBIT,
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
        // shows it: "Thanks [mention]John[/mention] for" was "Thanks  for".
        'mention' => [
            'mode'        => BBCode::BBCODE_MODE_LIBRARY,
            'method'      => 'DoMention',
            'class'       => 'block',
            'allow_in'    => ['listitem', 'block', 'columns'],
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
            }
        }

        // Translate plain text "Quote:"
        $this->default_tag_rules['quote']['plain_start'] = Text::_('COM_KUNENA_LIB_BBCODE_QUOTE_TITLE');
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
    public function DoArticle($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // Nothing in the e-mails nor in the activity streams, as the other tags of restricted content: the access to the article was
        // checked for who renders the post (the moderator who approves it, the queue of the mails), so an article of a restricted
        // level went into the mail of every subscriber.
        if (!empty($bbcode->context) || !empty($bbcode->parent->forceSecure)) {
            return '';
        }

        $lang = Factory::getApplication()->getLanguage();
        $lang->load('com_content');

        $articleid = \intval($content);

        $user   = Factory::getApplication()->getIdentity();
        $site   = Factory::getApplication();

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('a.*, u.name AS author, cc.title AS category,
			0 AS sec_pub, 0 AS sectionid, cc.published AS cat_pub, cc.access AS cat_access')
            ->from($db->quoteName('#__content', 'a'))
            ->leftJoin($db->quoteName('#__categories', 'cc') . ' ON cc.id = a.catid')
            ->leftJoin($db->quoteName('#__users', 'u') . ' ON u.id = a.created_by')
            ->where('a.id = ' . $db->quote($articleid));
        $db->setQuery($query);
        $article = $db->loadObject();

        // The article as Joomla shows it: published (or archived) between its dates, in a published category of an access level
        // of the reader (else nothing of it is shown, the setting show_noauth is for the level of the article only).
        if ($article) {
            $now        = Factory::getDate()->toSql();
            $viewlevels = $user->getAuthorisedViewLevels();

            if (
                !\in_array((int) $article->state, [1, 2], true)
                || (!empty($article->publish_up) && $article->publish_up > $now)
                || (!empty($article->publish_down) && $article->publish_down < $now)
                || ($article->catid && ((int) $article->cat_pub < 1 || !\in_array((int) $article->cat_access, $viewlevels)))
            ) {
                return Text::_('COM_KUNENA_LIB_BBCODE_ARTICLE_ERROR_UNPUBLISHED');
            }
        }

        if ($article) {
            // Get credentials to check if the user has right to see the article
            // The parameters of the menu item come only with the site; elsewhere (a mail, the command line) those of the component.
            $params   = $site instanceof SiteApplication ? $site->getParams('com_content') : ComponentHelper::getParams('com_content');
            $registry = new Registry();
            $registry->loadString($article->attribs);
            $article->params = clone $params;
            $article->params->merge($registry);
            $params = $article->params;

            $viewlevels = $user->getAuthorisedViewLevels();

            if (!\in_array($article->access, $viewlevels)) {
                $denied = true;
            }
        }

        $html = $link = '';

        if (!$article || (!$article->cat_pub && $article->catid) || (!$article->sec_pub && $article->sectionid)) {
            $html = Text::_('COM_KUNENA_LIB_BBCODE_ARTICLE_ERROR_UNPUBLISHED');
        } elseif (!empty($denied) && !$params->get('show_noauth')) {
            $html = Text::_('COM_KUNENA_LIB_BBCODE_ARTICLE_ERROR_NO_PERMISSIONS');
        } else {
            $article->slug    = !empty($article->alias) ? ($article->id . ':' . $article->alias) : $article->id;
            $article->catslug = !empty($article->category_alias) ? ($article->catid . ':' . $article->category_alias) : $article->catid;
            $url              = Route::_(RouteHelper::getArticleRoute($article->slug, $article->catslug));

            if (!$default) {
                $default = $this->config->articleDisplay;
            }

            // Do not display full text if there's no permissions to display the full article.
            if (!empty($denied) && $default == 'full') {
                $default = 'intro';
            }

            switch ($default) {
                case 'full':
                    if (!empty($article->fulltext) && !empty($article->introtext)) {
                        $article->text = $article->introtext . '<br />' . $article->fulltext;
                        break;
                    } elseif (empty($article->fulltext) && !empty($article->introtext)) {
                        $article->text = $article->introtext;
                        break;
                    }
                    break;

                    // Continue to intro if fulltext is empty
                case 'intro':
                    if (!empty($article->introtext)) {
                        $article->text = $article->introtext;

                        if (!empty($article->fulltext)) {
                            $link = '<a href="' . $url . '" class="readon">' . Text::_('COM_KUNENA_LIB_BBCODE_ARTICLE_MORE') . '</a>';
                        }
                    }
                    break;

                    // Continue to link if introtext is empty
                case 'link':
                default:
                    $link = '<a href="' . $url . '" class="readon">' . $article->title . '</a>';
                    break;
            }

            if (!empty($article->text)) {
                // Identify the source of the event to be Kunena itself
                // this is important to avoid recursive event behaviour with our own plugins
                $params->set('ksource', 'kunena');
                $dispatcher = Factory::getApplication()->getDispatcher();
                PluginHelper::importPlugin('content', null, true, $dispatcher);

                $dispatcher->dispatch(
                    'onContentPrepare',
                    new ContentPrepareEvent(
                        'onContentPrepare',
                        ['context' => 'com_kunena.bbcode', 'subject' => &$article, 'params' => &$params, 'page' => 0]
                    )
                );
                $article->text       = HTMLHelper::_('string.truncate', $article->text, $bbcode->output_limit - $bbcode->text_length);
                $bbcode->text_length += \strlen($article->text);
                $html                = $article->text;
            }

            if (!empty($denied)) {
                $link = '<span class="readon">' . Text::_('COM_CONTENT_REGISTER_TO_READ_MORE') . '</span>';
            }
        }

        return ($html ? '<div class="kmsgtext-article">' . $html . '</div>' : '') . $link;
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
    public function DoAttachment($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        $attachments = null;

        if ($bbcode->parent instanceof KunenaMessage) {
            $attachments = $bbcode->parent->getAttachments();
        } elseif (\is_object($bbcode->parent) && isset($bbcode->parent->attachments)) {
            $attachments = &$bbcode->parent->attachments;
        }

        $attachment = null;

        // A guest does not get the name of an image or a file which is hidden from him: the list of the attachments leaves it out, so
        // the tag showed its text, the name of the file, which makes its address. Also the tag in a quote of another message.
        $isGuest = !Factory::getApplication()->getIdentity()?->id;

        if (!empty($default)) {
            $attachment = KunenaAttachmentHelper::get($default);

            if ($isGuest && KunenaGuestMedia::hides($attachment, $bbcode->UnHTMLEncode(strip_tags($content)))) {
                return $this->hiddenAttachment(KunenaGuestMedia::isImage($attachment, $bbcode->UnHTMLEncode(strip_tags($content))));
            }

            // Only an attachment of this message (or one which the user has just uploaded for it) is shown: a number in the text
            // must not show the file of another message, which the reader may not see.
            $mine = !$attachment->mesid && $attachment->userid && (int) $attachment->userid === (int) KunenaUserHelper::getMyself()->userid;

            if (!$attachment->exists() || (!isset($attachments[$attachment->id]) && !$mine)) {
                return $bbcode->HTMLEncode($content);
            }

            unset($attachments[$attachment->id]);
        } elseif (empty($content) && !empty($attachments)) {
            $attachment = array_shift($attachments);
        } elseif (!empty($attachments)) {
            foreach ($attachments as $att) {
                if ($att->getFilename() == $content) {
                    $attachment = $att;
                    unset($attachments[$att->id]);
                    break;
                }
            }
        } else {
            return '';
        }

        // Display tag in activity streams etc..
        if (!isset($attachments) || !empty($bbcode->parent->forceMinimal)) {
            if ($attachment->isImage()) {
                $hide = $this->config->showImgForGuest == 0 && Factory::getApplication()->getIdentity()->id == 0;

                if (!$hide) {
                    return "<div class=\"kmsgimage\">{$attachment->getImageLink()}</div>";
                }
            } elseif ($attachment->isVideo()) {
                $hide = $this->config->showFileForGuest == 0 && Factory::getApplication()->getIdentity()->id == 0;

                if (!$hide) {
                    return "<div class=\"kmsgvideo\">{$attachment->getUrl()}</div>";
                }
            } else {
                $hide = $this->config->showFileForGuest == 0 && Factory::getApplication()->getIdentity()->id == 0;

                if (!$hide) {
                    return "<div class=\"kmsgattach\"><h4>" . Text::_('COM_KUNENA_FILEATTACH') . "</h4>" . Text::_('COM_KUNENA_FILENAME') . " <a href=\"" . $attachment->getUrl() . "\" target=\"_blank\" rel=\"nofollow noopener noreferrer\">" . $attachment->getFilename() . "</a><br />" . Text::_('COM_KUNENA_FILESIZE') . ' ' . number_format(\intval($attachment->size) / 1024, 0, '', ',') . ' KB' . "</div>";
                }
            }
        }

        if (!$attachment && !empty($bbcode->parent->inline_attachments)) {
            foreach ($bbcode->parent->inline_attachments as $att) {
                if ($att->getFilename() == trim(strip_tags($content))) {
                    $attachment = $att;
                    break;
                }
            }
        }

        if (!$attachment) {
            if ($isGuest && KunenaGuestMedia::hides(null, $bbcode->UnHTMLEncode(strip_tags($content)))) {
                return $this->hiddenAttachment(KunenaGuestMedia::isImage(null, $bbcode->UnHTMLEncode(strip_tags($content))));
            }

            return $bbcode->HTMLEncode($content);
        }

        return $this->renderAttachment($attachment, $bbcode);
    }

    /**
     * The note in the place of an attachment which is hidden from the guests.
     *
     * @param   bool  $image  The attachment is an image.
     *
     * @return  string  HTML.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function hiddenAttachment(bool $image): string
    {
        return (string) KunenaLayout::factory($image ? 'BBCode/Image' : 'BBCode/File')
            ->set('title', Text::_($image ? 'COM_KUNENA_SHOWIMGFORGUEST_HIDEIMG' : 'COM_KUNENA_SHOWIMGFORGUEST_HIDEFILE'))
            ->setLayout('unauthorised');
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
     * @throws  Exception
     */
    public function DoConfidential($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // No shortcut for a lost tag here ("[name]" and the content as text): after an earlier block of the same tag which was left
        // open, every block of it gave its hidden text so, to every reader, in the e-mails and in the activity stream.

        // Display nothing in activity streams etc..
        if (!empty($bbcode->parent->forceSecure)) {
            return '';
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        $me        = KunenaUserHelper::getMyself();

        if (($bbcode->parent->message ?? null) instanceof KunenaMessage) {
            $message_userid     = $bbcode->parent->message->userid;
            $KunenaForumMessage = $bbcode->parent->message;
        } elseif ($bbcode->parent instanceof KunenaMessage) {
            $message_userid     = $bbcode->parent->userid;
            $KunenaForumMessage = $bbcode->parent;
        } else {
            $message_userid = 0;
            // Just create here empty KunenaForumMessage object just in case to avoid issue when calling it just after
            $KunenaForumMessage = KunenaMessageHelper::get();
        }

        $moderator = $me->userid && $me->isModerator($KunenaForumMessage->getCategory());

        if (($me->userid && $message_userid == $me->userid) || $moderator) {
            $layout = KunenaLayout::factory('BBCode/Confidential');

            if ($layout->getPath()) {
                return (string) $layout
                    ->set('me', $this->me)
                    ->set('content', $content)
                    ->set('params', $params);
            }
        } else {
            return '<div class="kmsgtext-confidentialguests">' . Text::_('COM_KUNENA_BBCODE_CONFIDENTIAL_TEXT_GUESTS') . '</div>';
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
    public function DoEbay($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        if (KunenaFactory::getTemplate()->isHmvc() && !$this->templateParams->get('Ebay')) {
            return false;
        }

        $config = KunenaFactory::getConfig();

        // The error is the output of the tag, in the post: printed with echo it went before the page (and broke the JSON, raw and
        // feed answers which have a post).
        $content = trim((string) $content);

        // Digits only: is_numeric() took 1e400, 1.5 or a number beyond an int of PHP, and renderEbayLayout() threw a TypeError (the
        // post was an error for every reader).
        if (!self::isEbayItemId($content)) {
            return '<b>' . Text::_('COM_KUNENA_LIB_BBCODE_EBAY_ERROR_WRONG_ITEM_ID') . '</b>';
        }

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            if (!is_numeric($config->ebayAffiliateId)) {
                return false;
            }

            return '<a target="_blank" rel="noopener noreferrer" href="https://www.ebay.com/itm/' . $content . '?lang=' . $this->config->ebayLanguage . '&campid=' . $this->config->ebayAffiliateId . '">www.ebay.com/itm/' . $content . '</a>';
        }

        return self::renderEbayLayout((int) $content);
    }

    /**
     * Whether the text is the number of an item of eBay: digits only, an int of PHP.
     *
     * @param   string  $id  The text.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isEbayItemId(string $id): bool
    {
        return preg_match('/^\d{1,15}$/D', $id) === 1;
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|mixed|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoEmail($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        $email     = \is_string($default) ? $default : $bbcode->UnHTMLEncode($content);
        $result    = filter_var($email, FILTER_VALIDATE_EMAIL);

        // Not an address: the tag stays as text with its text, as [img] and [url] do (the tag and all its text were gone, while the
        // plain text of the excerpts kept them).
        if (!$result) {
            return htmlspecialchars($params['_tag'], ENT_COMPAT, 'UTF-8') . $content . htmlspecialchars($params['_endtag'], ENT_COMPAT, 'UTF-8');
        }

        $text      = \is_string($default) ? $bbcode->UnHTMLEncode($content) : $default;
        $text      = trim($text && $email != $text ? $text : '');
        $mailto    = $bbcode->IsValidEmail($email);
        $result    = filter_var($email, FILTER_VALIDATE_EMAIL);

        if (\is_string($result)) {
            $isLink = true;
        } else {
            $isLink = false;
            $mailto = $result;
        }

        $layout = KunenaLayout::factory('BBCode/Email');

        if ($layout->getPath()) {
            return (string) $layout
                ->set('email', $email)
                ->set('isLink', $isLink)
                ->set('mailto', $mailto)
                ->set('text', $text);
        }

        if ($bbcode->canCloakEmail($params)) {
            return HTMLHelper::_('email.cloak', htmlspecialchars($email), $bbcode->IsValidEmail($email), htmlspecialchars($text), $bbcode->IsValidEmail($text));
        }

        return '<a href="mailto:' . htmlspecialchars($email) . '">' . htmlspecialchars($text) . '</a>';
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
    public function DoFile($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            // The name parameter is the text of the member as it was written (the content is encoded by the parser already).
            $minimalName = !empty($params["name"])
                ? htmlspecialchars(basename((string) $params["name"]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                : basename(trim(strip_tags($content)));

            return '[ ' . $minimalName . ' ]';
        }

        // Make sure that filename does not contain path or URL.
        $filename = basename(!empty($params['name']) ? $params['name'] : $bbcode->UnHTMLEncode(trim(strip_tags($content))));
        $path     = "attachments/legacy/files/{$filename}";
        $filepath = KPATH_MEDIA . '/' . $path;
        $fileurl  = KURL_MEDIA . '/' . $path;

        // Legacy attachments support.
        if (isset($bbcode->parent->attachments)) {
            $attachments = &$bbcode->parent->attachments;

            foreach ($attachments as $id => $attachment) {
                if ($attachment->getFilename() == $filename && $attachment->folder == 'media/kunena/attachments/legacy/files') {
                    unset($attachments[$id]);

                    return $this->renderAttachment($attachment, $bbcode, false);
                }
            }
        }

        $layout = KunenaLayout::factory('BBCode/File')
            ->set('url', null)
            ->set('filename', null)
            ->set('size', 0)
            ->set('canLink', $bbcode->autoLink_disable == 0);

        if (Factory::getApplication()->getIdentity()->id == 0 && $this->config->showFileForGuest == 0) {
            // Hide between content from non-registered users
            return (string) $layout
                ->set('title', Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEFILE'))
                ->setLayout('unauthorised');
        }

        $layout->set('filename', $filename);
        $layout->set('size', isset($params['size']) ? $params['size'] : 0);

        if (!is_file($filepath)) {
            // File does not exist (or URL was pointing somewhere else).
            $layout
                ->set('title', Text::sprintf('COM_KUNENA_ATTACHMENT_DELETED', $bbcode->HTMLEncode($filename)))
                ->setLayout('deleted');
        } else {
            $layout
                ->set('title', Text::_('COM_KUNENA_FILEATTACH'))
                ->set('url', $fileurl)
                ->set('size', fileSize($filepath));
        }

        return (string) $layout;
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
    public function DoHide($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // No shortcut for a lost tag here ("[name]" and the content as text): after an earlier block of the same tag which was left
        // open, every block of it gave its hidden text so, to every reader, in the e-mails and in the activity stream.

        // Display nothing in activity streams etc..
        if (!empty($bbcode->parent->forceSecure)) {
            return '';
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        if (!Factory::getApplication()->getIdentity()->guest) {
            $layout = KunenaLayout::factory('BBCode/Hide');

            if ($layout->getPath()) {
                return (string) $layout
                    ->set('me', $this->me)
                    ->set('content', $content)
                    ->set('params', $params);
            }
        } else {
            return '<br />' . Text::_('COM_KUNENA_BBCODE_HIDDENTEXT') . '<br />';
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
    public function DoImage($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        $fileurl = $bbcode->UnHTMLEncode(trim(strip_tags($content)));

        if (!$bbcode->IsValidURL($fileurl, false, true)) {
            return htmlspecialchars($params['_tag'], ENT_COMPAT, 'UTF-8') . $content . htmlspecialchars($params['_endtag'], ENT_COMPAT, 'UTF-8');
        }

        // Emoticons inserted by the editor are stored as an image path in the message: rebuild it with the address of the
        // current site, so they keep working after the site moved to another (sub)folder or domain.
        $emoticonUrl = KunenaBBCode::emoticonUrl($fileurl, $bbcode->getSmileyURL(), $bbcode->getSmileyDir());

        if ($emoticonUrl !== null) {
            $fileurl = $emoticonUrl;
        }

        $filename = basename($fileurl);

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            return "<a href=\"" . $bbcode->HTMLEncode($fileurl) . "\" rel=\"nofollow noopener noreferrer\" target=\"_blank\">" . $bbcode->HTMLEncode($filename) . '</a>';
        }

        // Legacy attachments support.
        if (isset($bbcode->parent->attachments) && strpos($fileurl, '/media/kunena/attachments/legacy/images/') !== false) {
            // Remove attachment from the attachments list and show it if it exists.
            $attachments = &$bbcode->parent->attachments;

            foreach ($attachments as $id => $attachment) {
                if ($attachment->getFilename() == $filename && $attachment->folder == 'media/kunena/attachments/legacy/images') {
                    unset($attachments[$id]);

                    return $this->renderAttachment($attachment, $bbcode);
                }
            }
        }

        // The words of alt=..., also several words without quotes (alt=my words, issue #6751).
        $altText = KunenaBBCode::imageAlt((string) $params['_tag']);

        $layout = KunenaLayout::factory('BBCode/Image')
            ->set('title', Text::_('COM_KUNENA_FILEATTACH'))
            ->set('url', null)
            ->set('filename', null)
            ->set('size', isset($params['size']) ? $params['size'] : 0)
            ->set('float', isset($params['float']) ? $params['float'] : 0)
            ->set('alt', $altText ?? 0)
            ->set('canLink', $bbcode->autoLink_disable == 0);

        // When image is set to don't show to guest, it should display the smilies: an emoticon of the site (emoticonUrl() above,
        // which finds its file), not any address with "media/kunena/emoticons" in it, which showed any picture to the guests.
        if (Factory::getApplication()->getIdentity()->id == 0 && $this->config->showImgForGuest == 0 && $emoticonUrl === null) {
            // Hide between content from non-registered users.
            return (string) $layout->set('title', Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEIMG'))->setLayout('unauthorised');
        }

        // Obey image security settings.
        if ($this->config->bbcodeImgSecure != 'image') {
            if ($bbcode->autoLink_disable == 0 && !preg_match("/\\.(?:gif|jpeg|jpg|jpe|png)$/ui", $fileurl)) {
                // If the image has not legal extension, return it as link or text.
                if ($this->config->bbcodeImgSecure == 'link') {
                    if (!preg_match('`^(/|https?://)`', $fileurl)) {
                        $fileurl = 'http://' . $fileurl;
                    }

                    // The link of the template (BBCode/URL), as the other links of the message: a link of the site or of an own
                    // domain gets no rel="nofollow", a template can change how it looks.
                    $link = KunenaLayout::factory('BBCode/URL');

                    if ($link->getPath()) {
                        $internal = KunenaRoute::isInternal($fileurl);

                        return (string) $link
                            ->set('content', $bbcode->HTMLEncode($fileurl))
                            ->set('url', $fileurl)
                            ->set('target', '_blank')
                            ->set('internal', $internal)
                            ->set('ownDomain', !$internal && KunenaBBCode::isOwnDomain($fileurl, (string) $this->config->ownDomains));
                    }

                    return "<a href=\"" . $bbcode->HTMLEncode($fileurl) . "\" rel=\"nofollow noopener noreferrer\" target=\"_blank\">" . $bbcode->HTMLEncode($fileurl) . '</a>';
                }

                return $bbcode->HTMLEncode($fileurl);
            }
        }

        return (string) $layout->set('url', $fileurl);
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
    public static function DoInstagram($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        if (!empty($content)) {
            return self::renderInstagram($bbcode, $content);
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
            } elseif (isset($list_styles[$default])) {
                return true;
            } elseif (isset($ci_list_styles[strtolower($default)])) {
                return true;
            }

            return false;
        }

        // Choose a list element (<ul> or <ol>) and a style.
        $type = '';
        $elem = 'ul';

        if (!\is_string($default) || \strlen($default) === 0) {
            $elem = 'ul';
        } elseif ($default == '1') {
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
     * @return  bool|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoMap($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        $content = trim($content);

        // The error is the output of the tag, in the post (printed with echo it went before the page).
        if (empty($content)) {
            return '<div class="alert alert-error">' . Text::_('COM_KUNENA_LIB_BBCODE_MAP_ERROR_CITY_MISSING') . '</div>';
        }

        $document = Factory::getApplication()->getDocument();

        // Display only link in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal) || !($document instanceof HtmlDocument) || (KunenaFactory::getTemplate()->isHmvc() && !$this->templateParams->get('Map'))) {
            $url = KunenaMap::linkUrl($bbcode->UnHTMLEncode($content));

            return '<a href="' . $url . '" rel="nofollow noopener noreferrer" target="_blank">' . $content . '</a>';
        }

        $this->mapid++;

        $layout = KunenaLayout::factory('BBCode/Map');

        if ($layout->getPath()) {
            return (string) $layout
                ->set('content', $content)
                ->set('mapid', $this->mapid)
                ->set('params', KunenaBBCode::mapParams((array) $params))
                ->set('config', $this->config);
        }

        return false;
    }

    /**
     * Handle mention bbcode tag in the message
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
     * @since   Kunena 6.3
     * @throws  Exception
     */
    public function DoMention($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // A mention which has no user (no id, or an id which is not a user) is the text of the mention.
        $userid = (int) ($params['userid'] ?? 0);
        $user   = $userid > 0 ? KunenaUserHelper::get($userid) : null;

        if (!$user || !$user->exists()) {
            return '@' . $content;
        }

        return self::renderMention($user->getURL(), (string) $content);
    }

    /**
     * The html of a mention. The content of the tag is html of the parser already: a tag inside it ([url] for example) is real
     * markup with quotes, which closed the title attribute and made the rest attributes of the link (onmouseover...). Only the
     * text of the content is used, encoded once, for the title and for the link.
     *
     * @param   mixed   $url      The address of the profile (xhtml), or false when there is none to show.
     * @param   string  $content  The parsed content of the tag.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function renderMention($url, string $content): string
    {
        $name = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $name = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if (!\is_string($url) || $url === '') {
            return '@' . $name;
        }

        // The address comes from the router with &amp; already: it is not encoded twice.
        $url = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

        return '<a href="' . $url . '" data-bs-toggle="tooltip" title="' . $name . '">@' . $name . '</a>';
    }

    /**
     * Handle private bbcode tag in the message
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
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoPrivate($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // No shortcut for a lost tag here ("[name]" and the content as text): after an earlier block of the same tag which was left
        // open, every block of it gave its hidden text so, to every reader, in the e-mails and in the activity stream.

        // Display nothing in activity streams etc..
        if (!empty($bbcode->parent->forceSecure)) {
            return '';
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        return '<div class="kmsgtext-confidentialguests">' . Text::_('COM_KUNENA_BBCODE_SECURE_TEXT_GUESTS') . '</div>';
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
            $username = KunenaUserHelper::get($userid)->getName();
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
                $msglink = Uri::getInstance()->toString(['scheme', 'host', 'port']) . $message->getUrl(null, false);

                // The name is the one of the linked message, not the user of the tag: a quote typed by hand put the name of any member
                // on any text (with the link to a real message), and the quotes of a post made anonymous since still named its author.
                $username = (int) $message->userid > 0
                    ? KunenaUserHelper::get((int) $message->userid)->getName()
                    : htmlspecialchars((string) $message->name, ENT_COMPAT, 'UTF-8');
            } elseif ($username !== '') {
                $username .= ' ' . Text::_('COM_KUNENA_POST_WROTE') . ': ';
            }
        }

        // Support bbcode quote tag done in K5.1 and first versions of K5.2
        if ($userid == 0 && $postid == 0) {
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
     */
    public function DoSoundcloud($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        if (!empty($content)) {
            // Display tag in activity streams etc..
            if (!empty($bbcode->parent->forceMinimal)) {
                return self::minimalLink($content);
            }

            $content = strip_tags($content);

            $url = trim($content);

            if (!preg_match('#^(/|https?:|ftp:)#ui', $url)) {
                // Add scheme to raw domain URLs.
                $url = "https://{$content}";
            }

            $url_parsed = parse_url($url);

            if (\is_array($url_parsed) && \in_array(strtolower($url_parsed['host'] ?? ''), ['soundcloud.com', 'www.soundcloud.com'], true)) {
                return '<iframe allowtransparency="true" width="100%" height="350" style="border: 0" src="https://w.soundcloud.com/player/?url=' . rawurlencode(html_entity_decode($url, ENT_QUOTES, 'UTF-8')) . '&amp;auto_play=false&amp;visual=true"></iframe><br />';
            }

            // Another address (a short link, another host): as a link. The post lost it.
            return self::minimalLink($content);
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

        // Display only spoiler text in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            // The title is the text of the member as it was written: it is encoded here.
            return '[' . ($default ? htmlspecialchars((string) $default, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : Text::_('COM_KUNENA_BBCODE_SPOILER')) . ']';
        }

        $document = Factory::getApplication()->getDocument();
        $title    = $default ? $default : Text::_('COM_KUNENA_BBCODE_SPOILER');
        $hidden   = ($document instanceof HtmlDocument);

        $layout = KunenaLayout::factory('BBCode/Spoiler');

        if ($layout->getPath()) {
            $content = preg_replace('#<script(.*?)>(.*?)</script(.*?)>#is', '', $content);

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
            $bbcode->autoLink_disable++;

            return true;
        }

        $bbcode->autoLink_disable--;

        if (!$content) {
            return '';
        }

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            return '[tableau]';
        }

        // The width is always 100%. A height can be given in the tag, 0 means automatic.
        $maxwidth  = 0;
        $maxheight = (isset($params["height"]) && is_numeric($params["height"])) ? (int) $params["height"] : 0;

        $names = self::tableauNames((string) $content);

        if ($names !== null) {
            list($vizualization, $vizualizationTab) = $names;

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

        return '';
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
    public function DoTweet($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        if (KunenaFactory::getTemplate()->isHmvc() && !$this->templateParams->get('X_Social')) {
            return false;
        }

        $tweetid = trim($content);

        // A tweet id only contains digits; is_numeric() would also accept "1e5", "1.5" or " 12". The ids of X have 19 digits since
        // 2022 (a limit of 18 refused every new tweet): any id which is an integer of PHP, as the cache and the task take it.
        if (!ctype_digit($tweetid) || (string) (int) $tweetid !== $tweetid) {
            return false;
        }

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            return "<a href=\"https://x.com/kunena/status/" . $tweetid . "\" rel=\"nofollow noopener noreferrer\" target=\"_blank\">" . Text::_('COM_KUNENA_LIB_BBCODE_TWEET_STATUS_LINK') . "</a>";
        }

        // A tweet which was read before is shown at once. Another one is read from X after the page (two requests to X, of up to
        // ten seconds each, held up the page): the page has a link to it, which tweet-load.js replaces with the tweet.
        if ($this->isTweetCached((int) $tweetid)) {
            return $this->renderTweet((int) $tweetid);
        }

        return $this->tweetPlaceholder($tweetid);
    }

    /**
     * Is the tweet in the cache of the tweets (read from X before)?
     *
     * @param   int  $tweetid  The id of the tweet.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public function isTweetCached(int $tweetid): bool
    {
        return is_file(JPATH_CACHE . '/kunena_tweet/kunenatweetdisplay-' . $tweetid . '.json');
    }

    /**
     * The key of a tweet in the address which loads it (the task tweet of the view misc): only a tweet which a page of the forum shows is read from
     * X, an address with another id gets nothing (else anybody could make the forum ask X for any tweet).
     *
     * @param   string  $tweetid  The id of the tweet.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function tweetKey(string $tweetid): string
    {
        return hash_hmac('sha256', 'kunena-tweet:' . $tweetid, (string) Factory::getApplication()->get('secret'));
    }

    /**
     * The link to a tweet in the page, which tweet-load.js replaces with the tweet.
     *
     * @param   string  $tweetid  The id of the tweet (digits only).
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function tweetPlaceholder(string $tweetid): string
    {
        $url = Uri::root() . 'index.php?option=com_kunena&view=misc&task=tweet&format=raw&id=' . $tweetid . '&key=' . self::tweetKey($tweetid);

        $document = Factory::getApplication()->getDocument();

        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->registerAndUseScript(
                'kunena.tweet-load',
                Uri::root() . 'media/kunena/core/js/tweet-load.js',
                [],
                ['defer' => true]
            );
        }

        return '<div class="kunena-tweet-load" data-tweet-url="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
            . '<a href="https://x.com/i/status/' . $tweetid . '" rel="nofollow noopener noreferrer" target="_blank">'
            . Text::_('COM_KUNENA_LIB_BBCODE_TWEET_STATUS_LINK') . '</a></div>';
    }

    // Format a [size] tag by producing a <span> with a style with a different font-size.

    /**
     * Format a [url] tag by producing an <a>...</a> element.
     * The URL only allows http, https, mailto, and ftp protocols for safety.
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
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoURL($bbcode, $action, $name, $default, $params, $content)
    {
        // We can't check this with BBCODE_CHECK because we may have no URL before the content
        // Has been processed.
        if ($action == BBCode::BBCODE_CHECK) {
            $bbcode->autoLink_disable++;

            if (!$default) {
                $bbcode->urlWithoutDefinition++;
            }

            return true;
        }

        $bbcode->autoLink_disable--;

        if (!$default) {
            $bbcode->urlWithoutDefinition--;
        }

        $url      = $default ? $default : trim(strip_tags($bbcode->UnHTMLEncode($content)));
        $url      = preg_replace('# #u', '%20', $url);
        $internal = false;

        // Only a non-SEF address of the site goes through the router: a SEF address got the alias of the menu added at its end.
        $link = KunenaBBCode::siteLink($url, Uri::base(true));
        $url  = $link['url'];

        if ($link['route']) {
            $url = Route::_($url, false);
        }

        if (!preg_match('#^(/|https?:|ftp:)#uim', $url)) {
            $url = "http://{$url}";
        }

        if (!$bbcode->IsValidURL($url, false, true)) {
            if (KunenaFactory::getConfig()->autoEmbedYoutube) {
                return $content;
            }

            return htmlspecialchars($params['_tag'], ENT_COMPAT, 'UTF-8') . $content . htmlspecialchars($params['_endtag'], ENT_COMPAT, 'UTF-8');
        }

        // A member may choose where the link opens, not how it looks: the class parameter of the tag is ignored. It was printed
        // into the class attribute as it was written (a quote left the attribute: stored XSS), and a class name alone is a way to
        // restyle the link with the classes of the site (a full-page link, for example) and to reach the scripts which look for a
        // class.
        $target = isset($params['target']) ? $bbcode->url_target : '';

        $uri  = Uri::getInstance($url);
        $host = $uri->getHost();

        // The cms will catch most of these well. A backslash is no link of the site (as in isOwnDomain()): the browsers read
        // [url=/\evil.example] as //evil.example, another site, which has no host for the URI and got the link of the site (no
        // rel="nofollow noopener noreferrer", no target).
        if (!str_contains($url, '\\') && (empty($host) || KunenaRoute::isInternal($url))) {
            $internal = true;
        }

        // The links to the own domains of the site (configuration) get no rel="nofollow noopener noreferrer".
        $own = !$internal && KunenaBBCode::isOwnDomain($url, (string) $this->config->ownDomains);

        $smart = $this->config->smartLinking;

        if ($smart) {
            $title = $bbcode->get_title($url);

            // Keep the given text when the page title can not be read.
            if ($title !== '') {
                $content = $title;
            }
        }

        $layout = KunenaLayout::factory('BBCode/URL');

        if ($layout->getPath()) {
            return (string) $layout
                ->set('content', $content)
                ->set('url', $url)
                ->set('target', $target)
                ->set('internal', $internal)
                ->set('ownDomain', $own);
        }

        return false;
    }

    /**
     * The providers of [video] which are embedded: the frame of their player. A provider which had a Flash player only (a
     * plugin which no browser plays any more) is not one: its address is a link.
     *
     * @return  array  The type => [width, height, address of the player (%vcode% is the code of the video), pattern which reads
     *                 the code from an address of the provider].
     *
     * @since   Kunena 8.0
     */
    public static function videoProviders(): array
    {
        return [
            'dailymotion' => [464, 380, 'https://www.dailymotion.com/embed/video/%vcode%', '\/video\/([a-z0-9]+)'],
            'myspace'     => [430, 346, 'https://media.myspace.com/play/video/%vcode%', ''],
            'vimeo'       => [400, 321, 'https://player.vimeo.com/video/%vcode%?color=ff0179', '\.com\/(\d*)'],
            'youtube'     => [425, 355, 'https://www.youtube-nocookie.com/embed/%vcode%', '\/watch\?v=([\w\-]*)'],
        ];
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string|void
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoVideo($bbcode, $action, $name, $default, $params, $content)
    {
        // The tag has an "allow" list: the parser checks it with that list and never calls this method to check it. The counter of the
        // links (autoLink_disable) is not touched: lowered here, it went below 0, and every [img] after a [video] skipped the security
        // check of the images (bbcodeImgSecure) and lost its link to the full picture. The content is verbatim: never linked.
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        if (!$content || (KunenaFactory::getTemplate()->isHmvc() && !$this->templateParams->get('Video'))) {
            return '';
        }

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            return '[video]';
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        $vid_minwidth  = 200;
        $vid_minheight = 44; // Min. display size
        $vid_sizemax   = 100; // max. display zoom in percent

        $vid["type"]  = (isset($params["type"])) ? StringHelper::strtolower($params["type"]) : '';

        if (!$vid["type"]) {
            $vid_players = ['divx' => 'divx', 'flash' => 'swf', 'mediaplayer' => 'avi,mp3,wma,wmv', 'quicktime' => 'mov,qt,qti,qtif,qtvr', 'realplayer', 'rm'];

            foreach ($vid_players as $vid_player => $vid_exts) {
                foreach (explode(',', $vid_exts) as $vid_ext) {
                    if (preg_match('/^(.*\.' . $vid_ext . ')$/i', $content) > 0) {
                        $vid["type"] = $vid_player;
                        break 2;
                    }
                }
            }

            unset($vid_players);
        }

        if (!$vid["type"]) {
            $vid_auto = preg_match('#^https?://.*?([^.]*)\.[^.]*(/|$)#u', $content, $vid_regs);

            if ($vid_auto) {
                $vid["type"] = StringHelper::strtolower($vid_regs[1]);

                switch ($vid["type"]) {
                    case 'wideo':
                        $vid["type"] = 'wideo.fr';
                        break;
                    case 'youtu':
                    case 'youtube':
                    case 'youtube-nocookie':
                        // Any address of a video of YouTube: a short link (youtu.be), a Short, a live stream and the address
                        // of the player showed nothing, only the page of a video (watch?v=) was read.
                        $vid_parts = parse_url($content) ?: [];
                        $vid_code  = KunenaMediaEmbed::youtube((string) ($vid_parts['host'] ?? ''), (string) ($vid_parts['path'] ?? ''), (string) ($vid_parts['query'] ?? ''));

                        if ($vid_code !== null) {
                            $vid["type"] = 'youtube';
                            $content     = $vid_code;
                            $vid_auto    = 0;
                        }
                        break;
                }
            }
        }

        $vid_providers = self::videoProviders();

        if (!isset($vid_providers[$vid["type"]])) {
            // A provider which is not embedded (DivX, QuickTime... which the dialog of the editor still offers, a file .avi or .mov,
            // a provider which had a Flash player only): the address as a link, or the text. The post lost it.
            return self::minimalLink($content);
        }

        [$vid_width, $vid_height, $vid_source, $vid_match] = $vid_providers[$vid["type"]];

        unset($vid_providers);

        if (!empty($vid_auto)) {
            if ($vid_match && (preg_match("/$vid_match/i", $content, $vid_regs) > 0)) {
                $content = $vid_regs[1];
            } else {
                // An address of the provider without the code of a video: the address as a link.
                return self::minimalLink($content);
            }
        }

        $vid_source = str_replace('%vcode%', htmlspecialchars($content, ENT_QUOTES, 'UTF-8'), $vid_source);

        $vid_size = isset($params["size"]) ? \intval($params["size"]) : 0;

        if (($vid_size > 0) && ($vid_size < $vid_sizemax)) {
            $vid_width  = (int) ($vid_width * $vid_size / 100);
            $vid_height = (int) ($vid_height * $vid_size / 100);
        }

        if (!isset($params["size"])) {
            if (isset($params["width"])) {
                if ($params['width'] == '1') {
                    $params['width'] = $vid_minwidth;
                }
            }

            if (isset($params["width"])) {
                $vid_width = \intval($params["width"]);
            }

            if (isset($params["height"])) {
                if ($params['height'] == '1') {
                    $params['height'] = $vid_minheight;
                }
            }

            if (isset($params["height"])) {
                $vid_height = \intval($params["height"]);
            }
        }

        return '<div class="embed-responsive embed-responsive-16by9"><iframe src="' . $vid_source . '" width="' . $vid_width . '" height="' . $vid_height . '" allowfullscreen style="border: 0"></iframe></div>';
    }

    /**
     * Query from eBay API the JSON stream of item id given to render
     *
     * @param   int          $ItemID  The eBay ID of object to query
     * @param   KunenaConfig $config  Kunena configuration object
     *
     * @return  string
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function getEbayItem(int $ItemID, KunenaConfig $config): stdClass
    {
        $options = new Registry();

        $transport = new Stream($options);

        // Create a 'stream' transport.
        $http = new Http($options, $transport);

        $data = ['grant_type' => 'client_credentials', 'scope' => 'https://api.ebay.com/oauth/api_scope'];

        $headersOauth = [
            'Content-Type'  => 'application/x-www-form-urlencoded',
            'Authorization' => 'Basic ' . base64_encode($config->ebayApiKey . ':' . $config->ebayCertId),
        ];

        $responseOauth = $http->post('https://api.ebay.com/identity/v1/oauth2/token', $data, $headersOauth);

        if ($responseOauth->getStatusCode() == '200') {
            $resp  = json_decode((string) $responseOauth->getBody());
            $token = $resp->access_token;

            $headers = ['X-EBAY-API-IAF-TOKEN' => $token, 'X-EBAY-API-CALL-NAME' => 'GetSingleItem', 'X-EBAY-API-VERSION' => 1157];

            $response = $http->get('https://open.api.ebay.com/shopping?callname=GetSingleItem&siteid=0&responseencoding=JSON&ItemID='
                . $ItemID . '&trackingid=' . $config->ebayAffiliateId . '&trackingpartnercode=9', $headers, '10');

            if ($response->getStatusCode() == '200') {
                $responseItem = json_decode((string) $response->getBody());

                if ($responseItem->Ack == 'Success') {
                    return $responseItem->Item;
                }
                $errors = $responseItem->Errors;

                throw new Exception('Render ebay item ' . $errors[0]->LongMessage);
            }

            throw new Exception('Render ebay item: the eBay API answered with HTTP status ' . $response->getStatusCode());
        } else {
            $respOauthError = json_decode((string) $responseOauth->getBody());

            throw new Exception($respOauthError->error_description);
        }
    }

    /**
     * An item of eBay from the cache, for the cache time of the forum (also when the cache of the site is off): each time a post with
     * the item was rendered, the page waited for two requests to eBay. An item which eBay does not give is kept too, as no item.
     *
     * @param   int           $ItemID  The eBay ID of object to query.
     * @param   KunenaConfig  $config  Kunena configuration object
     *
     * @return  stdClass
     *
     * @since   Kunena 6.0
     * @throws Exception  eBay does not give the item.
     */
    public static function getEbayItemFromCache(int $ItemID, KunenaConfig $config): stdClass
    {
        // The setting is in seconds, the cache of Joomla counts in minutes (at least one).
        $minutes = (int) ceil(max(60, (int) $config->cacheTime) / 60);
        $cache   = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
            ->createCacheController('output', ['defaultgroup' => 'Kunena_ebay_request', 'caching' => true, 'lifetime' => $minutes]);

        // With the keys of the forum: corrected keys ask eBay again at once.
        $key  = 'item.' . md5(json_encode([$ItemID, $config->ebayApiKey, $config->ebayCertId, $config->ebayAffiliateId]));
        $item = $cache->get($key);

        if ($item instanceof stdClass) {
            return $item;
        }

        if ($item === '') {
            throw new Exception('Render ebay item: eBay did not give the item a moment ago');
        }

        try {
            $item = static::getEbayItem($ItemID, $config);
        } catch (Exception $e) {
            $cache->store('', $key);

            throw $e;
        }

        $cache->store($item, $key);

        return $item;
    }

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

    /**
     * The address of a link of a tweet, for the href of a link: http or https only (an address without one gets https://, as the
     * links of X are), escaped for the attribute. A check of "http" at the start let any other text of the answer of X through.
     *
     * @param   string  $url  The address of the answer of X.
     *
     * @return  string
     *
     * @noinspection PhpUndefinedClassInspection The taint kinds of Psalm 7 (url_*), which PhpStorm reads as classes.
     * @psalm-taint-escape url_scheme
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     *
     * @since   Kunena 8.0
     */
    protected static function tweetLink(string $url): string
    {
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Get JSON tweet data by using OAuth 2.0 authentication
     *
     * @param   int  $tweetid  The tweet ID to query against twitter API
     *
     * @return  object
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    protected function getTweet(int $tweetid)
    {
        // Read when the page is shown for a tweet in the cache, else by the task misc.tweet after the page (tweet-load.js).
        $consumer_key    = trim($this->config->XConsumerKey);
        $consumer_secret = trim($this->config->XConsumerSecret);

        if (is_file(JPATH_CACHE . '/kunena_tweet/kunenatweetdisplay-' . $tweetid . '.json')) {
            $tweet_data = file_get_contents(JPATH_CACHE . '/kunena_tweet/kunenatweetdisplay-' . $tweetid . '.json');

            if ($tweet_data !== false) {
                return json_decode($tweet_data);
            }
        }

        if (!empty($consumer_key) && !empty($consumer_secret) && empty($this->token)) {
            $bearer_token_credentials     = $consumer_key . ":" . $consumer_secret;
            $b64_bearer_token_credentials = base64_encode($bearer_token_credentials);

            $url = 'https://api.twitter.com/oauth2/token';

            $options = new Registry();

            $transport = new Stream($options);

            // Create a 'stream' transport.
            $http = new Http($options, $transport);

            $headers = [
                'Authorization' => "Basic " . $b64_bearer_token_credentials,
            ];

            $data     = "grant_type=client_credentials";
            $response = $http->post($url, $data, $headers, '10');

            if ($response->getStatusCode() == 200) {
                $this->token = (string) (json_decode((string) $response->getBody())->access_token ?? '');
            } else {
                $tweet        = new stdClass();
                $tweet->error = Text::_('COM_KUNENA_LIB_BBCODE_X_SOCIAL_COULD_NOT_GET_TOKEN');

                return $tweet;
            }
        } elseif (empty($consumer_key) || empty($consumer_secret)) {
            $tweet        = new stdClass();
            $tweet->error = Text::_('COM_KUNENA_LIB_BBCODE_X_SOCIAL_CONSUMMER_KEY_SECRET_INVALID');

            return $tweet;
        }

        if (!empty($this->token)) {
            $url = 'https://api.twitter.com/1.1/statuses/show.json?id=' . $tweetid;

            $options = new Registry();

            $transport = new Stream($options);

            // Create a 'stream' transport.
            $http = new Http($options, $transport);

            $headers = [
                'Authorization' => "Bearer " . $this->token,
            ];

            $response = $http->get($url, $headers, '10');

            if ($response->getStatusCode() == 200) {
                $tweet_data = json_decode((string) $response->getBody());

                // The images are always loaded over https: the HTML is cached by the id of the tweet alone (the scheme of the first
                // request chose it for every visitor), and behind a proxy which ends the https Joomla sees http.
                $tweet_data->user->profile_image_url = $tweet_data->user->profile_image_url_https ?? $tweet_data->user->profile_image_url;

                $tweet_data->user->profile_image_url_big = str_replace('normal', 'bigger', $tweet_data->user->profile_image_url);

                if (!empty($tweet_data->entities->urls)) {
                    foreach ($tweet_data->entities->urls as $url) {
                        if (isset($url->display_url)) {
                            $d_url = $url->display_url;
                        } else {
                            $d_url = $url->url;
                        }

                        $link = self::tweetLink((string) $url->url);

                        $tweet_data->text = str_replace($url->url, '<a href="' . $link . '" target="_blank" rel="nofollow noopener noreferrer">' . $d_url . '</a>', $tweet_data->text);
                    }
                }

                if (!empty($tweet_data->entities->user_mentions)) {
                    foreach ($tweet_data->entities->user_mentions as $mention) {
                        $tweet_data->text = str_replace('@' . $mention->screen_name, '<a href="https://x.com/' . $mention->screen_name . '" target="_blank" rel="nofollow noopener noreferrer">@' . $mention->screen_name . '</a>', $tweet_data->text);
                    }
                }

                if (!empty($tweet_data->entities->hashtags)) {
                    foreach ($tweet_data->entities->hashtags as $hashtag) {
                        $tweet_data->text = str_replace('#' . $hashtag->text, '<a href="https://x.com/hashtag/' . $hashtag->text . '?src=hash" target="_blank" rel="nofollow noopener noreferrer">#' . $hashtag->text . '</a>', $tweet_data->text);
                    }
                }

                if (!empty($tweet_data->extended_entities->media)) {
                    foreach ($tweet_data->extended_entities->media as $media) {
                        $tweet_data->text = str_replace($media->url, '', $tweet_data->text);

                        if ($media->type == 'photo') {
                            $tweet_data->text .= '<img loading=lazy src="' . $media->media_url_https . '" alt="tweet" />';
                        } elseif ($media->type == 'video' || $media->type == 'animated_gif') {
                            $tweet_data->text .= '<a href="' . self::tweetLink((string) $media->url) . '"><img loading=lazy src="' . $media->media_url_https . '" alt="tweet" /></a>';
                        }
                    }
                }

                if (!is_dir(JPATH_CACHE . '/kunena_tweet')) {
                    Folder::create(JPATH_CACHE . '/kunena_tweet');
                }

                $tweet_data->error = false;

                file_put_contents(JPATH_CACHE . '/kunena_tweet/kunenatweetdisplay-' . $tweetid . '.json', json_encode($tweet_data));

                return $tweet_data;
            }
            $tweet        = new stdClass();
            $tweet->error = Text::_('COM_KUNENA_LIB_BBCODE_X_SOCIAL_INVALID_TWEET_ID');

            return $tweet;
        }

        // No token (X answered without one): the same answer as a refused token, renderTweet() reads its error.
        $tweet        = new stdClass();
        $tweet->error = Text::_('COM_KUNENA_LIB_BBCODE_X_SOCIAL_COULD_NOT_GET_TOKEN');

        return $tweet;
    }

    /**
     * @param   KunenaAttachment  $attachment    attachment
     * @param   object            $bbcode        bbcode
     * @param   bool              $displayImage  display image
     *
     * @return  string|void
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    protected function renderAttachment(KunenaAttachment $attachment, object $bbcode, $displayImage = true)
    {
        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        $layout = KunenaLayout::factory('BBCode/Attachment')
            ->set('attachment', $attachment)
            ->set('canLink', $bbcode->autoLink_disable == 0);
        $bbcode->parent->inline_attachments[$attachment->id] = $attachment;

        if (!$attachment->exists() || !$attachment->getPath()) {
            return (string) $layout->setLayout('deleted');
        }

        if (!$attachment->isAuthorised() && !$this->config->showImgForGuest && $attachment->id != '0') {
            return (string) $layout->setLayout('unauthorised');
        }

        if (!$attachment->isAuthorised()) {
            return (string) $layout->setLayout('unauthorised');
        }

        if ($displayImage && $attachment->isImage()) {
            $layout->setLayout('image');
        }

        return (string) $layout;
    }

    /**
     * Render eBay layout from template
     *
     * @param   int  $ItemID  id
     *
     * @return  false|string
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function renderEbayLayout(int $ItemID)
    {
        // Because the method renderEbayLayout is called in static way need to keep the call of config class here
        $config = KunenaFactory::getConfig();

        // Without a widget (no keys of the eBay API, which is the default, an item which eBay does not give, a failed request) the item
        // is a link. The error for the administrator was printed into the post for every reader, the link of the member disappeared,
        // and a failed request ended the page (or the post) with an exception.
        $link = '<a href="https://www.ebay.com/itm/' . $ItemID . '" target="_blank" rel="nofollow noopener noreferrer">www.ebay.com/itm/' . $ItemID . '</a>';

        if (empty($config->ebayApiKey) || empty($config->ebayCertId)) {
            return $link;
        }

        $layout = KunenaLayout::factory('BBCode/eBay');

        if ($layout->getPath()) {
            try {
                $ebay = self::getEbayItemFromCache($ItemID, $config);
            } catch (Exception) {
                return $link;
            }

            return (string) $layout
                ->set('content', $ItemID)
                // ->set('params', $params)
                ->set('naturalurl', $ebay->ViewItemURLForNaturalSearch)
                ->set('pictureurl', $ebay->PictureURL[0])
                ->set('status', $ebay->ListingStatus)
                ->set('title', $ebay->Title)
                ->setLayout('default');
        }

        return $link;
    }

    /**
     * The link of an embed in an activity stream (forceMinimal): a link only for an address of the web (http or https), else the text.
     * The address was put into the link as it was typed: [soundcloud]javascript:alert(1)[/soundcloud] ran its script for every reader
     * of the stream (and [instagram] too, with an address which parse_url() does not read).
     *
     * @param   string  $content  The content of the tag.
     *
     * @return  string  HTML.
     *
     * @since   Kunena 8.0
     */
    public static function minimalLink(string $content): string
    {
        $url  = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = htmlspecialchars($url, ENT_COMPAT, 'UTF-8');

        if (!preg_match('#^https?://#i', $url)) {
            return $text;
        }

        return '<a href="' . $text . '" rel="nofollow noopener noreferrer" target="_blank">' . $text . '</a>';
    }

    /**
     * Method to render the instagram content
     *
     * @param   object  $bbcode   The bbcode tag being rendered
     * @param   string  $content
     *
     * @return string
     * @since Kunena 5.2
     */
    public static function renderInstagram($bbcode, $content)
    {
        $before  = $content;
        $content = strip_tags($content);

        $content = trim($content);

        $url_parsed = parse_url($content);

        if (isset($url_parsed['scheme'])) {
            if ($url_parsed['scheme'] == 'https' || $url_parsed['scheme'] == 'http') {
                $content = $url_parsed['host'] . $url_parsed['path'];
            } else {
                $content = $url_parsed['path'];
            }
        }

        // The address must start with an Instagram host: a text that only contains "instagram.com/..." somewhere
        // (for example evil.example/instagram.com/x) must not become the source of the frame.
        if (preg_match('#^(?:www\.)?(?:instagram\.com|instagr\.am)/[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)*/?$#i', $content)) {
            $url = 'https://' . rtrim($content, '/');

            return '<div class="embed-container"><iframe src="' . htmlspecialchars($url, ENT_COMPAT, 'UTF-8') . '/embed/" style="border: 0"></iframe></div>';
        }

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            return self::minimalLink($before);
        }

        // A bare post code
        if ($content !== '' && preg_match('#^[A-Za-z0-9_\-]+$#', $content)) {
            return '<div class="embed-container"><iframe src="https://www.instagram.com/p/' . $content . '/embed/" style="border: 0"></iframe></div>';
        }

        return $before;
    }

    /**
     * Render the tweet by loading the right layout
     *
     * @param   int  $tweetid  The tweet id to render in layout
     *
     * @return string
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function renderTweet(int $tweetid): string
    {
        $tweet = $this->getTweet($tweetid);

        $layout = KunenaLayout::factory('BBCode/x');

        if ($tweet->error === false) {
            if ($layout->getPath()) {
                return (string) $layout
                    ->set('tweetid', $tweet->id_str)
                    ->set('user_profile_url_normal', $tweet->user->profile_image_url)
                    ->set('user_profile_url_big', $tweet->user->profile_image_url_big)
                    ->set('user_name', htmlspecialchars((string) $tweet->user->name, ENT_QUOTES, 'UTF-8'))
                    ->set('user_screen_name', htmlspecialchars((string) $tweet->user->screen_name, ENT_QUOTES, 'UTF-8'))
                    ->set('tweet_created_at', $tweet->created_at)
                    ->set('tweet_text', $tweet->text)
                    ->set('retweet_count', $tweet->retweet_count)
                    ->set('favorite_count', $tweet->favorite_count)
                    ->set('verified', $tweet->user->verified)
                    ->setLayout('default');
            }
        } else {
            return '<b>' . $tweet->error . '</b>';
        }

        return '';
    }
}
