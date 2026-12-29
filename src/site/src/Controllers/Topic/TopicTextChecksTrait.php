<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controllers\Topic;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Http\HttpFactory;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use RuntimeException;

/**
 * The checks of a new text against spam: the blacklist of StopForumSpam and the links. A part of the TopicController.
 *
 * @psalm-require-extends KunenaController
 *
 * @since   Kunena 8.0
 */
trait TopicTextChecksTrait
{
    /**
     * The minutes for which an answer of StopForumSpam is kept (the cache of Joomla counts its lifetime in minutes: 600 kept it
     * 10 hours).
     */
    private const int STOPFORUMSPAM_CACHE_TTL = 10;

    private const int STOPFORUMSPAM_TIMEOUT = 3;

    /**
     * Check if the IP or the email address of a post is blacklisted. Not the name: a common one ("test") is on the list too, and every
     * guest who has it was a spammer.
     *
     * @param   KunenaMessage  $message  message
     *
     * @return  boolean
     *
     * @since   Kunena 6
     */
    protected function checkIfBlacklisted($message)
    {
        $ip    = trim((string) $message->ip);
        $email = trim((string) $message->email);

        $url         = 'https://api.stopforumspam.org/api';
        $requestData = [
            'ip'   => $ip,
            'json' => 1,
        ];

        if (!empty($email)) {
            $requestData['email'] = $email;
        }

        // Keep a stable field order so identical lookups share the same cache key.
        ksort($requestData);

        // The service reads the fields of a form: it refused JSON with the status 503, which was "no answer", and nobody was ever listed.
        $payload = http_build_query($requestData);

        $cacheKey = 'stopforumspam.' . sha1($payload);
        $options  = [
            'defaultgroup' => 'com_kunena_stopforumspam',
            'caching'      => true,
            'lifetime'     => self::STOPFORUMSPAM_CACHE_TTL,
        ];
        $cache    = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', $options);
        $cached   = $cache->get($cacheKey);

        if ($cached === '1' || $cached === '0') {
            return $cached === '1';
        }

        // Only an answer of the service is kept: a failed lookup (a timeout, an error of the service) was kept as "not listed", and
        // the IP, the name and the e-mail posted without a check for as long as the cache kept it.
        $listed = $this->requestStopForumSpam($url, $payload);

        if ($listed === null) {
            return false;
        }

        $cache->store($listed ? '1' : '0', $cacheKey);

        return $listed;
    }

    /**
     * Ask StopForumSpam whether the IP or the e-mail of a post is listed.
     *
     * @param   string  $url      The address of the API.
     * @param   string  $payload  The fields of the request, as a form sends them.
     *
     * @return  boolean|null  Listed or not, null when the service gave no answer.
     *
     * @since   Kunena 8.0
     */
    protected function requestStopForumSpam(string $url, string $payload): ?bool
    {
        $options = new Registry();
        $options->set('userAgent', KunenaForum::version());

        $http = (new HttpFactory())->getHttp($options);

        try {
            $response = $http->post($url, $payload, [
                'Accept'       => 'application/json',
                'Content-Type' => 'application/x-www-form-urlencoded',
            ], self::STOPFORUMSPAM_TIMEOUT);
        } catch (RuntimeException) {
            return null;
        }

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $result = json_decode((string) $response->getBody(), true);

        if (!\is_array($result) || empty($result['success'])) {
            return null;
        }

        return (isset($result['ip']['appears']) && $result['ip']['appears'])
            || (isset($result['email']['appears']) && $result['email']['appears']);
    }

    /**
     * Check if title of topic or message contains URL to limit part of spam
     *
     * @param   string  $subject  subject
     *
     * @return  boolean
     *
     * @internal param string $subject
     *
     * @since    Kunena 6.0
     */
    protected function checkURLInSubject($subject)
    {
        if ($this->config->urlSubjectTopic) {
            preg_match_all('/\b(?:(?:https?|ftp):\/\/|www\.)[-a-z0-9+&@#\/%?=~_|!:,.;]*[-a-z0-9+&@#\/%=~_|]/i', $subject, $matches);

            $ignore = false;

            foreach ($matches as $match) {
                if (!empty($match)) {
                    $ignore = true;
                }
            }

            return $ignore;
        }

        return true;
    }

    /**
     * Whether a subject is another one than that of the message it comes from ("Re: " before it makes no other).
     *
     * @param   string  $subject  The subject of the post.
     * @param   string  $from     The subject of the message which is answered or edited.
     *
     * @since   Kunena 8.0
     */
    private static function isOtherSubject(string $subject, string $from): bool
    {
        $plain = static fn (string $text): string => trim((string) preg_replace('/^(\s*re:)+/i', '', $text));

        return $plain($subject) !== $plain($from);
    }

    /**
     * Remove links in message content
     *
     * @return array|string|string[]|null
     * @since Kunena 5.2.0
     */
    protected function removeLinksInMessage($text)
    {
        // Every tag of a link, an image or an e-mail address, in any case and also without a value ([img]http://93.184.216.34/a[/img],
        // [URL=...]): only [url=...] and [img=...] in lower case went, and the pattern below finds no address of an IP or of a
        // domain in other letters, so those links and images were posted. Then every address with a scheme.
        $before = (string) $text;
        $text   = self::removeLinkTags($before);
        // Up to the next tag: a closing tag right behind an address went with it, and [confidential] hid the rest of the message.
        $text   = (string) preg_replace('#(?:https?|ftp)://(?:(?!\[/?[a-z]+(?:\](?!=)|[=\s]))\S)*+#iu', '', $text);

        // Once more: what was around a tag can be a tag now.
        $text = self::removeLinkTags($text);

        // And the addresses without a scheme.
        $text = KunenaParser::removeAddresses($text);

        if ($text !== $before) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SAVED_WITHOUT_LINKS_AND_IMAGES'), 'success');
        }

        return $text;
    }

    /**
     * Take the tags [url], [img] and [email] out of a text, from the opening tag to the first closing tag of its name. The text is read
     * once: an expression read the rest of it again for each tag which is never closed, and a post of such tags kept the server busy.
     *
     * @param   string  $text  The text.
     *
     * @return  string  Empty when the text is not UTF-8.
     *
     * @since   Kunena 8.0
     */
    private static function removeLinkTags(string $text): string
    {
        if (preg_match_all('/\[(url|img|email)\b|\[\/(url|img|email)\s*+\]/iu', $text, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === false) {
            return '';
        }

        // The closing tags of each name (place, end), the last one first: the ones which are behind are taken off the end.
        $closing = ['url' => [], 'img' => [], 'email' => []];

        foreach (array_reverse($tags) as $tag) {
            if (isset($tag[2])) {
                $closing[strtolower($tag[2][0])][] = [$tag[0][1], $tag[0][1] + \strlen($tag[0][0])];
            }
        }

        $kept    = '';
        $from    = 0;
        $bracket = -1;

        foreach ($tags as $tag) {
            $start = $tag[0][1];

            if (isset($tag[2]) || $start < $from) {
                continue;
            }

            // The end of the opening tag.
            if ($bracket < $start) {
                $bracket = strpos($text, ']', $start);

                if ($bracket === false) {
                    break;
                }
            }

            $name = strtolower($tag[1][0]);

            while ($closing[$name] && end($closing[$name])[0] <= $bracket) {
                array_pop($closing[$name]);
            }

            if ($closing[$name]) {
                $kept .= substr($text, $from, $start - $from);
                $from  = end($closing[$name])[1];
            }
        }

        return $kept . substr($text, $from);
    }

    /**
     * Check in the text the max links
     *
     * @param   string  $text   text
     * @param   object  $topic  topic
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function checkMaxLinks($text, $topic)
    {
        $category = $topic->getCategory();

        if ($this->me->isAdmin() || $this->me->isModerator($category)) {
            return true;
        }

        // The links of the eBay and X widgets are not counted: the widgets are left out of the text. One widget skipped the whole
        // count, so a post with a widget could have any number of links. The links in the place of a video, a tweet or an item whose
        // button is turned off are not counted either: a member could not edit his old post with some videos any more.
        $text = (string) preg_replace(
            ['/<div class=\"kunena_ebay_widget\"(.*?)>(.*?)<\/div>/s', '/<div id=\"kunena_x_widget\"(.*?)>(.*?)<\/div>/s', '/<a data-kunena-media [^>]*>[^<]*<\/a>/'],
            '',
            (string) $text
        );
        $read = preg_last_error() === PREG_NO_ERROR;

        // The text is the HTML of the message, or its plain text (without images) where a link is "text (url)". The links of the
        // HTML are counted when it has some: a "(domain.tld)" in the text of a post with an image counted that one instead of
        // all its links.
        if (preg_match('/<a\s[^>]*href=/i', $text)) {
            $found = preg_match_all("/<a\s[^>]*href=\"([^\"]*)\"[^>]*>(.*)<\/a>/siU", $text, $matches);
        } else {
            // No part can match in two ways: a text as (1.11//////// was tried in so many ways that a small post kept the server busy.
            // The address goes to the bracket which ends it, or to one in it without its partner.
            $found = preg_match_all(
                '@\(((?:https?://)?[-\w]++(?:\.++[-\w]++)++(?::\d++)?(?:[/?\#][^\s()]*+(?:\([^\s()]*+\)[^\s()]*+)*+(?:(?=[()])|(?<=\)))|(?=\))))@',
                $text,
                $matches
            );
        }

        // The links of a text which the expressions can not read are not counted: such a post is refused, not posted with any number.
        if (!$read || $found === false) {
            return (bool) $topic->isAuthorised('approve');
        }

        $countlink = \count($matches[0]);

        // Ignore internal links
        foreach ($matches[1] as $link) {
            $uri  = Uri::getInstance($link);
            $host = $uri->getHost();

            // The cms will catch most of these well
            if (empty($host) || KunenaRoute::isInternal($link)) {
                $countlink--;
            }
        }

        if (!$topic->isAuthorised('approve') && $countlink >= (int) $this->config->maxLinks + 1) {
            return false;
        }

        return true;
    }

    /**
     * Does a message show something: a text, an image or an object. Joomla's OutputFilter::cleanText() also takes out {...}, "&" and
     * quotes, so a post with only {"id": 5} was refused as empty, and an edit to such a text deleted the post.
     *
     * @param   string  $html  The message as HTML.
     *
     * @since   Kunena 8.0
     */
    protected static function isVisible(string $html): bool
    {
        if (preg_match('!(<img |<object |<iframe )!', $html)) {
            return true;
        }

        $text = strip_tags((string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html));

        // With the no-break spaces and the characters without a width: they show nothing.
        return preg_replace('/[\s\x{A0}\x{200B}-\x{200D}\x{FEFF}]+/u', '', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '';
    }
}
