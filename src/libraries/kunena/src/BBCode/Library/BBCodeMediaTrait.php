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
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Http\Http;
use Joomla\Http\Transport\Stream;
use Joomla\Registry\Registry;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaMediaEmbed;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Folder\KunenaFolder;
use Kunena\Forum\Libraries\Html\KunenaMap;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Nbbc\BBCode;
use Nbbc\BBCodeLibrary;
use stdClass;

/**
 * The tags of the media of other sites: eBay, Instagram, maps, SoundCloud, X and videos. A part of the KunenaBBCodeLibrary.
 *
 * @psalm-require-extends BBCodeLibrary
 *
 * @since   Kunena 8.0
 */
trait BBCodeMediaTrait
{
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

        $config = KunenaFactory::getConfig();

        // The error is the output of the tag, in the post: printed with echo it went before the page (and broke the JSON, raw and
        // feed answers which have a post).
        $content = trim((string) $content);

        // Digits only: is_numeric() took 1e400, 1.5 or a number beyond an int of PHP, and renderEbayLayout() threw a TypeError (the
        // post was an error for every reader).
        if (!self::isEbayItemId($content)) {
            return '<b>' . Text::_('COM_KUNENA_LIB_BBCODE_EBAY_ERROR_WRONG_ITEM_ID') . '</b>';
        }

        // The option takes the button from the editor: the items which are in posts already were gone too. Not embedded, a link to it.
        if (KunenaFactory::getTemplate()->isHmvc() && !$this->templateParams->get('Ebay')) {
            return self::minimalLink('https://www.ebay.com/itm/' . $content, true);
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

        // Display only link in activity streams, e-mails etc..
        if (!empty($bbcode->parent->forceMinimal) || !empty($bbcode->context) || !($document instanceof HtmlDocument) || (KunenaFactory::getTemplate()->isHmvc() && !$this->templateParams->get('Map'))) {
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
            // The address in activity streams and in the e-mails, whose programs remove a frame.
            if (!empty($bbcode->parent->forceMinimal) || !empty($bbcode->context)) {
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
    public function DoTweet($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        $tweetid = trim(strip_tags((string) $content));

        // The address of the tweet, as it is copied from the browser: the tag took the number only and showed nothing.
        if (preg_match('#^https?://(?:www\.|mobile\.)?(?:x|twitter)\.com/(?:\w+|i/web)/status/(\d+)(?:[/?\#]|$)#iD', $tweetid, $match)) {
            $tweetid = $match[1];
        }

        // A tweet id only contains digits; is_numeric() would also accept "1e5", "1.5" or " 12". The ids of X have 19 digits since
        // 2022 (a limit of 18 refused every new tweet): any id which is an integer of PHP, as the cache and the task take it.
        if (!ctype_digit($tweetid) || (string) (int) $tweetid !== $tweetid) {
            // Another text: as a link or as it is, the post lost it.
            return self::minimalLink((string) $content);
        }

        // Display tag in activity streams etc.. And with the button of the editor turned off: the tweets which are in posts already were gone too.
        if (!empty($bbcode->parent->forceMinimal) || (KunenaFactory::getTemplate()->isHmvc() && !$this->templateParams->get('X_Social'))) {
            return "<a data-kunena-media href=\"https://x.com/kunena/status/" . $tweetid . "\" rel=\"nofollow noopener noreferrer\" target=\"_blank\">" . Text::_('COM_KUNENA_LIB_BBCODE_TWEET_STATUS_LINK') . "</a>";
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
        // Vimeo: the first number is the video (a key of digits only can be behind it), but not the number of a showcase, a group...
        return [
            'dailymotion' => [464, 380, 'https://www.dailymotion.com/embed/video/%vcode%', '\/video\/([a-z0-9]+)'],
            'myspace'     => [430, 346, 'https://media.myspace.com/play/video/%vcode%', ''],
            'vimeo'       => [400, 321, 'https://player.vimeo.com/video/%vcode%?color=ff0179', '\.com\/(?:(?:channels|groups|showcase|album)\/[\w-]+\/|\d*[a-z_-][\w-]*\/)*(\d+)(?:[\/?#]|$)'],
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

        if (!$content) {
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

        $address       = (string) $content;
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
                    case 'dai':
                        // The short address of the share button of Dailymotion, which the editor shows as a video: the post had a link.
                        if (preg_match('#^https?://dai\.ly/([a-z0-9]+)#i', $content, $vid_regs)) {
                            $vid["type"] = 'dailymotion';
                            $content     = $vid_regs[1];
                            $vid_auto    = 0;
                        }
                        break;
                    case 'youtu':
                    case 'youtube':
                    case 'youtube-nocookie':
                        // Any address of a video of YouTube: a short link (youtu.be), a Short, a live stream and the address
                        // of the player showed nothing, only the page of a video (watch?v=) was read.
                        // The content is HTML (&amp;): a video whose number is not the first value of the address (?app=desktop&v=...) was not
                        // found.
                        $vid_parts = parse_url(html_entity_decode($content, ENT_QUOTES, 'UTF-8')) ?: [];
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

        $vid_address = $content;

        if (!empty($vid_auto)) {
            if ($vid_match && (preg_match("/$vid_match/i", $content, $vid_regs) > 0)) {
                $content = $vid_regs[1];
            } else {
                // An address of the provider without the code of a video: the address as a link.
                return self::minimalLink($content);
            }
        } elseif (!preg_match('/^[\w-]{1,64}$/D', $content)) {
            // The id of the video, given with its provider ([video type=vimeo]...): another text went into the address of the
            // player as it was, a path (../) or a query took the frame of the post to another page of the provider's site.
            return self::minimalLink($content);
        }

        $vid_source = str_replace('%vcode%', htmlspecialchars($content, ENT_QUOTES, 'UTF-8'), $vid_source);

        // A link to a moment of a video of YouTube starts there.
        if ($vid["type"] === 'youtube' && ($vid_start = KunenaMediaEmbed::youtubeStart((string) ($vid_parts['query'] ?? '')))) {
            $vid_source .= '?start=' . $vid_start;
        }

        // An unlisted video of Vimeo plays with its key only, which is behind the number (vimeo.com/123/abc) or in the address of the player.
        if ($vid["type"] === 'vimeo' && preg_match('#/\d+(?:/|\?(?:[^\#]*[&;])?h=)([0-9a-f]{6,64})(?:[/?&\#]|$)#', $vid_address, $vid_regs)) {
            $vid_source .= '&amp;h=' . $vid_regs[1];
        }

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

        // The option takes the button from the editor: the videos which are in posts already were gone too. Not embedded, the address as
        // a link. Only here, where it is a video: its link is not counted for "Max Links", any other address is (youtube.xyz too).
        if (KunenaFactory::getTemplate()->isHmvc() && !$this->templateParams->get('Video')) {
            return self::minimalLink($address, (bool) preg_match('#^https?://(?:[\w-]+\.)*(?:(?:youtube|youtube-nocookie|vimeo|dailymotion|myspace)\.com|youtu\.be|dai\.ly)/#i', $address));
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

                KunenaFolder::create(JPATH_CACHE . '/kunena_tweet');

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
     * Render eBay layout from template
     *
     * @param   int  $ItemID  id
     *
     * @param   string  $url     The address of the item in the post, for the link without a widget.
     *
     * @return  false|string
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function renderEbayLayout(int $ItemID, string $url = '')
    {
        // Because the method renderEbayLayout is called in static way need to keep the call of config class here
        $config = KunenaFactory::getConfig();

        // Without a widget (no keys of the eBay API, which is the default, an item which eBay does not give, a failed request) the item
        // is a link. The error for the administrator was printed into the post for every reader, the link of the member disappeared,
        // and a failed request ended the page (or the post) with an exception.
        // The address of the member stays: an item of ebay.de or ebay.co.uk became one of ebay.com.
        $url  = $url !== '' ? $url : 'https://www.ebay.com/itm/' . $ItemID;
        $link = '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="nofollow noopener noreferrer">'
            . htmlspecialchars((string) (parse_url($url, PHP_URL_HOST) ?: 'www.ebay.com'), ENT_QUOTES, 'UTF-8') . '/itm/' . $ItemID . '</a>';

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

        // The address in activity streams and in the e-mails, whose programs remove a frame.
        if (!empty($bbcode->parent->forceMinimal) || !empty($bbcode->context)) {
            return self::minimalLink($before);
        }

        $content = strip_tags($content);

        $content = trim($content);

        $url_parsed = parse_url($content);

        if (isset($url_parsed['scheme'])) {
            if ($url_parsed['scheme'] == 'https' || $url_parsed['scheme'] == 'http') {
                $content = ($url_parsed['host'] ?? '') . ($url_parsed['path'] ?? '');
            } else {
                $content = $url_parsed['path'] ?? '';
            }
        }

        // The address must start with an Instagram host: a text that only contains "instagram.com/..." somewhere
        // (for example evil.example/instagram.com/x) must not become the source of the frame.
        // Only what Instagram shows in a frame, a post (also with the name of its author before it) and a profile: a story, a tag and a link of
        // the button "Share" were an empty frame.
        if (preg_match('#^((?:www\.)?(?:instagram\.com|instagr\.am))/(?:(?:(?!share/)[\w.\-]+/)?(p|reel|reels|tv)/([\w\-]+)|(?!(?:p|reels?|tv|explore|stories|share|accounts|direct|about|legal)/?$)([\w\-]+))/?$#iD', $content, $parts)) {
            $url = 'https://' . $parts[1] . '/' . ($parts[3] !== '' ? str_replace('reels', 'reel', strtolower($parts[2])) . '/' . $parts[3] : $parts[4]);

            return '<div class="embed-container"><iframe src="' . htmlspecialchars($url, ENT_COMPAT, 'UTF-8') . '/embed/" style="border: 0"></iframe></div>';
        }

        // A bare post code
        if ($content !== '' && preg_match('#^[A-Za-z0-9_\-]+$#', $content)) {
            return '<div class="embed-container"><iframe src="https://www.instagram.com/p/' . $content . '/embed/" style="border: 0"></iframe></div>';
        }

        // Another address stays a link.
        return self::minimalLink($before);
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
        }

        // A tweet which cannot be read (no keys of X in the configuration, a refusal of X): nothing, and the page keeps the link to it. Every
        // reader got the text of the error in the place of the link.
        return '';
    }
}
