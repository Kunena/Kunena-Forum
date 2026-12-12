<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Seo
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Seo;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\User\KunenaUser;

/**
 * The structured data (schema.org, JSON-LD) of the pages of the forum, as Google reads it: a topic is a DiscussionForumPosting
 * with its replies as comments, a profile is a ProfilePage of a Person.
 *
 * The data is for the search engines, which read the forum as a guest: the controllers give it only for what a guest may read,
 * and the values are plain text (encode() keeps them from closing the script element).
 *
 * @see     https://developers.google.com/search/docs/appearance/structured-data/discussion-forum
 * @see     https://developers.google.com/search/docs/appearance/structured-data/profile-page
 *
 * @since   Kunena 8.0
 */
abstract class KunenaStructuredData
{
    /**
     * The structured data of a topic: its first message as the posting, the replies of the page as its comments.
     *
     * On every page of the topic the posting is the first message with the address of the topic (the first page), as Google
     * asks for a discussion of several pages; the comments are only the replies of the page, in the order of the page.
     *
     * @param   KunenaTopic     $topic     The topic.
     * @param   KunenaMessage   $first     The first message of the topic.
     * @param   iterable        $messages  The messages of the page (KunenaMessage), the first message among them or not.
     * @param   array           $options   image: the address of an image of the first message ('' for none: no avatar nor
     *                                     default image, Google wants an image of the post), hideReplies: the replies are
     *                                     hidden for a guest (no comment at all), likes: count the thank yous of the
     *                                     replies, firstLikes: the number of thank yous of the first message (null when
     *                                     they are not known: they are loaded with the messages of the page). A number
     *                                     of thank yous of 0 is left out.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function discussionForumPosting(KunenaTopic $topic, KunenaMessage $first, iterable $messages, array $options = []): array
    {
        $options += ['image' => '', 'hideReplies' => false, 'likes' => false, 'firstLikes' => null];

        $url      = self::absoluteUrl((string) $topic->getPermaUrl(null, false));
        $category = $topic->getCategory();

        $data = [
            '@context'      => 'https://schema.org',
            '@type'         => 'DiscussionForumPosting',
            'url'           => $url,
            'discussionUrl' => $url,
            'headline'      => (string) $topic->subject,
        ];

        $text = self::plainText((string) $first->message);

        if ($text !== '') {
            $data['text'] = $text;
        }

        $data['datePublished'] = $topic->getFirstPostTime()->toISO8601();

        $modified = self::modified($first);

        if ($modified !== null) {
            $data['dateModified'] = $modified;
        }

        $data['author'] = self::person($topic->getFirstPostAuthor());

        $replies    = (int) $topic->getReplies();
        $statistics = [self::counter('CommentAction', $replies)];

        if ((int) $topic->hits > 0) {
            $statistics[] = self::counter('ViewAction', (int) $topic->hits);
        }

        if ((int) $options['firstLikes'] > 0) {
            $statistics[] = self::counter('LikeAction', (int) $options['firstLikes']);
        }

        $data['interactionStatistic'] = \count($statistics) === 1 ? $statistics[0] : $statistics;
        $data['commentCount']         = $replies;

        $data['isPartOf'] = [
            '@type' => 'CollectionPage',
            'name'  => (string) $category->name,
            'url'   => self::absoluteUrl((string) $category->getUrl(null, false)),
        ];

        $data['publisher'] = [
            '@type' => 'Organization',
            'name'  => (string) KunenaConfig::getInstance()->boardTitle,
            'url'   => Uri::root(),
        ];

        $data['mainEntityOfPage'] = ['@type' => 'WebPage', '@id' => $url];

        if ($options['image'] !== '') {
            $data['image'] = $options['image'];
        }

        // A guest reads no reply where the replies are hidden for guests (the teaser): the page shows a note in their place.
        $comments = [];

        foreach ($options['hideReplies'] ? [] : $messages as $message) {
            $comment = self::comment($message, (int) $topic->first_post_id, (bool) $options['likes']);

            if ($comment) {
                $comments[] = $comment;
            }
        }

        if ($comments) {
            $data['comment'] = $comments;
        }

        return $data;
    }

    /**
     * A reply as a Comment, or null: the first message (it is the posting), a message which a guest does not see (unapproved,
     * deleted) and a message without text (Google wants a text, an image or a video) are no comment.
     *
     * @param   KunenaMessage  $message  The message.
     * @param   int            $firstId  The id of the first message of the topic.
     * @param   bool           $likes    Count the thank yous (loaded with the messages of the page).
     *
     * @return  array|null
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function comment(KunenaMessage $message, int $firstId, bool $likes = false): ?array
    {
        if ((int) $message->id === $firstId || (int) $message->hold !== 0) {
            return null;
        }

        $text = self::plainText((string) $message->message);

        if ($text === '') {
            return null;
        }

        $comment = [
            '@type'         => 'Comment',
            'url'           => self::absoluteUrl((string) $message->getPermaUrl(null, false)),
            'datePublished' => $message->getTime()->toISO8601(),
            'author'        => self::person($message->getAuthor()),
            'text'          => $text,
        ];

        $modified = self::modified($message);

        if ($modified !== null) {
            $comment['dateModified'] = $modified;
        }

        $count = $likes ? \count((array) $message->thankyou) : 0;

        if ($count > 0) {
            $comment['interactionStatistic'] = self::counter('LikeAction', $count);
        }

        return $comment;
    }

    /**
     * The structured data of a profile: a ProfilePage of a Person.
     *
     * @param   KunenaUser  $user     The user of the profile.
     * @param   array       $options  url: the address of the profile, image: the address of the avatar which the user gave ('' for
     *                                none: no default image), joinDate: the forum shows the date of the registration, posts: the
     *                                forum shows the number of posts.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function profilePage(KunenaUser $user, array $options = []): array
    {
        $options += ['url' => '', 'image' => '', 'joinDate' => false, 'posts' => true];

        $config = KunenaConfig::getInstance();
        $name   = $user->getName('', false);
        $person = [
            '@type'      => 'Person',
            'name'       => $name,
            'identifier' => (string) (int) $user->userid,
        ];

        // No alternateName: the other name of the user (the username with which the user logs in, or the real name) is the name
        // which the forum does not show for the user (the choice of the configuration or of the user), so it stays out.

        if ($options['url'] !== '') {
            $person['url'] = self::absoluteUrl($options['url']);
        }

        if ($options['image'] !== '') {
            $person['image'] = $options['image'];
        }

        // The personal text (the byline of the profile), else the signature, as the profile shows them.
        $description = $config->personal ? self::plainText((string) $user->personalText) : '';

        if ($description === '' && $config->signature) {
            $description = self::plainText((string) $user->signature);
        }

        if ($description !== '') {
            $person['description'] = $description;
        }

        if ($options['posts']) {
            $person['agentInteractionStatistic'] = self::counter('WriteAction', (int) $user->posts);
        }

        $data = [
            '@context'   => 'https://schema.org',
            '@type'      => 'ProfilePage',
            'mainEntity' => $person,
        ];

        if ($options['joinDate'] && !empty($user->registerDate) && strtotime((string) $user->registerDate) > 0) {
            $data['dateCreated'] = $user->getRegisterDate()->toISO8601();
        }

        return $data;
    }

    /**
     * The author of a message: the name which the forum shows (the username is the name with which the user logs in, and the
     * forum may keep it for itself) and the address of the profile, which a guest author has not, nor a profile which a guest
     * may not see.
     *
     * @param   KunenaUser  $author  The author.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function person(KunenaUser $author): array
    {
        $person  = ['@type' => 'Person', 'name' => $author->getName('', false)];
        $profile = KunenaConfig::getInstance()->pubProfile ? $author->getURL(false) : false;

        if ($profile) {
            $person['url'] = self::absoluteUrl((string) $profile);
        }

        return $person;
    }

    /**
     * The data as the content of a script element: the user text cannot close it (JSON_HEX_TAG, JSON_HEX_AMP).
     *
     * @param   array  $data  The data.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function encode(array $data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * An address with the scheme and the host of the site: the routes of Joomla are relative.
     *
     * @param   string  $url  An address, relative or absolute.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function absoluteUrl(string $url): string
    {
        if ($url === '' || preg_match('#^https?://#i', $url)) {
            return $url;
        }

        return Uri::getInstance()->toString(['scheme', 'host', 'port']) . '/' . ltrim($url, '/');
    }

    /**
     * The text of a message as plain text on one line. The text of [hide], [confidential] and [private] is taken out for every
     * viewer, as the quotes, the code and the media (KunenaParser::stripBBCode()).
     *
     * @param   string  $bbcode  The text with its BBCode.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function plainText(string $bbcode): string
    {
        if (trim($bbcode) === '') {
            return '';
        }

        return trim((string) preg_replace('/\s+/u', ' ', (string) KunenaParser::stripBBCode($bbcode, 0, false)));
    }

    /**
     * The date of the last change of a message, or null when it was never changed.
     *
     * @param   KunenaMessage  $message  The message.
     *
     * @return  string|null
     *
     * @since   Kunena 8.0
     */
    protected static function modified(KunenaMessage $message): ?string
    {
        return empty($message->modified_time) ? null : (new KunenaDate($message->modified_time))->toISO8601();
    }

    /**
     * An InteractionCounter.
     *
     * @param   string  $action  The type of the action of schema.org (CommentAction, ViewAction, LikeAction, WriteAction).
     * @param   int     $count   The number.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    protected static function counter(string $action, int $count): array
    {
        return [
            '@type'                => 'InteractionCounter',
            'interactionType'      => 'https://schema.org/' . $action,
            'userInteractionCount' => max(0, $count),
        ];
    }
}
