<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Tools
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Tools;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserSocials;
use Throwable;

/**
 * Everything a user has in the forum, and the clean-up after a spammer in one step (tool "Clean up a user"): the messages
 * trashed or deleted, the attachments, the profile emptied, the user banned or blocked.
 *
 * The caller checks who may do it (KunenaAccountActionPolicy: never an administrator, never oneself).
 *
 * @since   Kunena 8.0
 */
class KunenaUserCleanup
{
    /**
     * The messages stay.
     *
     * @since   Kunena 8.0
     */
    public const MESSAGES_KEEP = 'keep';

    /**
     * The messages go to the trash (they can be restored).
     *
     * @since   Kunena 8.0
     */
    public const MESSAGES_TRASH = 'trash';

    /**
     * The messages are deleted for good.
     *
     * @since   Kunena 8.0
     */
    public const MESSAGES_DELETE = 'delete';

    /**
     * The account stays.
     *
     * @since   Kunena 8.0
     */
    public const ACCOUNT_KEEP = 'keep';

    /**
     * The user is banned from the forum (he can read, not write).
     *
     * @since   Kunena 8.0
     */
    public const ACCOUNT_BAN = 'ban';

    /**
     * The user is blocked from the whole site.
     *
     * @since   Kunena 8.0
     */
    public const ACCOUNT_BLOCK = 'block';

    /**
     * At most this many addresses and other users are listed.
     *
     * @since   Kunena 8.0
     */
    public const LIST_LIMIT = 20;

    /**
     * The options of apply() from a request: only known values, the defaults keep everything.
     *
     * @param   array<string, mixed>  $input  The request.
     *
     * @return  array{messages: string, attachments: bool, profile: bool, account: string}
     *
     * @since   Kunena 8.0
     */
    public static function options(array $input): array
    {
        $messages = (string) ($input['messages'] ?? '');
        $account  = (string) ($input['account'] ?? '');

        return [
            'messages'    => \in_array($messages, [self::MESSAGES_TRASH, self::MESSAGES_DELETE], true) ? $messages : self::MESSAGES_KEEP,
            'attachments' => !empty($input['attachments']),
            'profile'     => !empty($input['profile']),
            'account'     => \in_array($account, [self::ACCOUNT_BAN, self::ACCOUNT_BLOCK], true) ? $account : self::ACCOUNT_KEEP,
        ];
    }

    /**
     * Does apply() change anything with these options?
     *
     * @param   array<string, mixed>  $options  The options (options()).
     *
     * @since   Kunena 8.0
     */
    public static function hasAction(array $options): bool
    {
        return $options['messages'] !== self::MESSAGES_KEEP || $options['attachments'] || $options['profile']
            || $options['account'] !== self::ACCOUNT_KEEP;
    }

    /**
     * The users whose username, name or e-mail contains the text, or whose id it is: the exact username first, then the
     * usernames which start with the text, then the others (the order of an autocomplete).
     *
     * @param   string  $search  The text.
     * @param   int     $limit   At most this many.
     *
     * @return  array  id => [id, username, name, email].
     *
     * @since   Kunena 8.0
     */
    public static function search(string $search, int $limit = 20): array
    {
        $search = trim($search);

        if ($search === '' || $limit <= 0) {
            return [];
        }

        $db     = Factory::getContainer()->get('DatabaseDriver');
        $escape = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $like   = '%' . $escape . '%';
        $prefix = $escape . '%';
        // Each condition whole, joined with OR: a condition glued after another (":like3" . '...') is no SQL to PhpStorm.
        $match = [
            $db->quoteName('username') . ' LIKE :like1',
            $db->quoteName('name') . ' LIKE :like2',
            $db->quoteName('email') . ' LIKE :like3',
        ];

        if (ctype_digit($search)) {
            $match[] = $db->quoteName('id') . ' = ' . (int) $search;
        }

        $query  = $db->createQuery()
            ->select($db->quoteName(['id', 'username', 'name', 'email']))
            ->from($db->quoteName('#__users'))
            ->where('(' . implode(' OR ', $match) . ')')
            ->bind(':like1', $like)
            ->bind(':like2', $like)
            ->bind(':like3', $like)
            ->bind(':exact', $search)
            ->bind(':prefix', $prefix)
            ->order('CASE WHEN ' . $db->quoteName('username') . ' = :exact THEN 0 WHEN ' . $db->quoteName('username') . ' LIKE :prefix THEN 1 ELSE 2 END')
            ->order($db->quoteName('username'));

        return (array) $db->setQuery($query, 0, $limit)->loadAssocList('id');
    }

    /**
     * What the user has in the forum.
     *
     * @param   int  $userid  The user.
     *
     * @return  array|null  Null when the user does not exist.
     *
     * @since   Kunena 8.0
     */
    public static function summary(int $userid): ?array
    {
        if ($userid <= 0) {
            return null;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'name', 'username', 'email', 'block', 'registerDate', 'lastvisitDate']))
            ->from($db->quoteName('#__users'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $userid, ParameterType::INTEGER);
        $account = $db->setQuery($query)->loadAssoc();

        if (!$account) {
            return null;
        }

        $user = KunenaUserHelper::get($userid);

        $query = $db->createQuery()
            ->select([$db->quoteName('hold'), 'COUNT(*) AS ' . $db->quoteName('total')])
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('userid') . ' = :id')
            ->bind(':id', $userid, ParameterType::INTEGER)
            ->group($db->quoteName('hold'));
        $byHold = array_map(intval(...), (array) $db->setQuery($query)->loadAssocList('hold', 'total'));

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('first_post_userid') . ' = :id')
            // The shadow of a moved topic is no topic of its own: the topic was counted twice.
            ->where($db->quoteName('moved_id') . ' = 0')
            ->bind(':id', $userid, ParameterType::INTEGER);
        $topics = (int) $db->setQuery($query)->loadResult();

        $query = $db->createQuery()
            ->select(['COUNT(*) AS ' . $db->quoteName('total'), 'SUM(' . $db->quoteName('size') . ') AS ' . $db->quoteName('bytes')])
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('userid') . ' = :id')
            ->bind(':id', $userid, ParameterType::INTEGER);
        $attachments = (array) $db->setQuery($query)->loadAssoc();

        $query = $db->createQuery()
            ->select([$db->quoteName('ip'), 'COUNT(*) AS ' . $db->quoteName('total')])
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('userid') . ' = :id')
            ->where($db->quoteName('ip') . ' <> ' . $db->quote(''))
            ->where($db->quoteName('ip') . ' IS NOT NULL')
            ->bind(':id', $userid, ParameterType::INTEGER)
            ->group($db->quoteName('ip'))
            ->order('COUNT(*) DESC');
        $ips = array_map(intval(...), (array) $db->setQuery($query, 0, self::LIST_LIMIT)->loadAssocList('ip', 'total'));

        $others = [];

        if ($ips !== []) {
            // GROUP BY instead of SELECT DISTINCT (the same rows): the query of Joomla has no distinct(), and "DISTINCT x" in select() is no column.
            $query = $db->createQuery()
                ->select($db->quoteName(['u.id', 'u.username']))
                ->from($db->quoteName('#__kunena_messages', 'm'))
                ->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('m.userid'))
                ->whereIn($db->quoteName('m.ip'), array_map(strval(...), array_keys($ips)), ParameterType::STRING)
                ->where($db->quoteName('m.userid') . ' <> :id')
                ->bind(':id', $userid, ParameterType::INTEGER)
                ->group($db->quoteName(['u.id', 'u.username']))
                ->order($db->quoteName('u.username'));
            $others = (array) $db->setQuery($query, 0, self::LIST_LIMIT)->loadAssocList('id', 'username');
        }

        $ban = KunenaBan::getInstanceByUserid($userid);

        return [
            'id'         => $userid,
            'username'   => (string) $account['username'],
            'name'       => (string) $account['name'],
            'email'      => (string) $account['email'],
            'blocked'    => (bool) $account['block'],
            'registered' => (string) $account['registerDate'],
            'lastVisit'  => (string) ($account['lastvisitDate'] ?? ''),
            'avatar'     => (string) $user->avatar,
            'signature'  => (string) $user->signature,
            'messages'   => [
                'published'  => $byHold[KunenaForum::PUBLISHED] ?? 0,
                'unapproved' => $byHold[KunenaForum::UNAPPROVED] ?? 0,
                'deleted'    => ($byHold[KunenaForum::DELETED] ?? 0) + ($byHold[KunenaForum::TOPIC_DELETED] ?? 0),
                'total'      => array_sum($byHold),
            ],
            'topics'      => $topics,
            'attachments' => ['total' => (int) ($attachments['total'] ?? 0), 'bytes' => (int) ($attachments['bytes'] ?? 0)],
            'ips'         => $ips,
            'others'      => $others,
            'banned'      => $ban instanceof KunenaBan && $ban->id && $ban->isEnabled(),
            'banBlocks'   => $ban instanceof KunenaBan && $ban->id && $ban->isEnabled() && $ban->blocked,
        ];
    }

    /**
     * Cleans up the user.
     *
     * @param   int                   $userid   The user.
     * @param   array<string, mixed>  $options  The options (options()).
     *
     * @return  array{messages: int, attachments: int, profile: bool, account: string}  What was done.
     *
     * @since   Kunena 8.0
     */
    public static function apply(int $userid, array $options): array
    {
        $done = ['messages' => 0, 'attachments' => 0, 'profile' => false, 'account' => self::ACCOUNT_KEEP];

        if ($userid <= 0) {
            return $done;
        }

        if ($options['messages'] !== self::MESSAGES_KEEP) {
            foreach (self::messages($userid) as $message) {
                // The trash leaves the messages which are deleted already: they were counted as trashed again, and one deleted with
                // its topic (3) became deleted on its own (2), so the restore of the topic left it deleted.
                if ($options['messages'] !== self::MESSAGES_DELETE && (int) $message->hold >= KunenaForum::DELETED) {
                    continue;
                }

                try {
                    $ok = $options['messages'] === self::MESSAGES_DELETE ? $message->delete() : $message->publish(KunenaForum::DELETED);
                } catch (Throwable) {
                    $ok = false;
                }

                $done['messages'] += $ok ? 1 : 0;
            }
        }

        if ($options['attachments']) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__kunena_attachments'))
                ->where($db->quoteName('userid') . ' = :id')
                ->bind(':id', $userid, ParameterType::INTEGER);

            foreach ((array) $db->setQuery($query)->loadColumn() as $id) {
                try {
                    $done['attachments'] += KunenaAttachmentHelper::deleteWithTag(KunenaAttachmentHelper::get((int) $id)) ? 1 : 0;
                } catch (Throwable) {
                    // The others are still deleted.
                }
            }
        }

        if ($options['profile']) {
            $done['profile'] = self::clearProfile($userid);
        }

        if ($options['account'] !== self::ACCOUNT_KEEP) {
            // Who never opened the forum has no profile, and a user without one cannot be banned.
            $user = KunenaUserHelper::get($userid);

            if (!$user->exists()) {
                $user->save();
            }

            $ban = KunenaBan::getInstanceByUserid($userid, true);

            if (!$ban->id || !$ban->isEnabled()) {
                $ban->ban($userid, null, $options['account'] === self::ACCOUNT_BLOCK ? 1 : 0);
            } elseif ($options['account'] === self::ACCOUNT_BLOCK) {
                // For good, as for a user without a ban: a ban of some days (the one of the warnings) ended, and the account of the spammer
                // was open again.
                $ban->blocked = 1;
                $ban->setExpiration(null);
            }

            // The ban tells by an exception that it is refused (Joomla does not save the account). That was an error page, after the posts
            // were deleted, and nothing told how many.
            try {
                $saved = $ban->save();
            } catch (Throwable) {
                $saved = false;
            }

            if ($saved) {
                $done['account'] = $options['account'];
                KunenaUserHelper::recountBanned();

                if ($options['account'] === self::ACCOUNT_BLOCK) {
                    Factory::getApplication()->logout($userid, ['clientid' => 0]);
                }
            }
        }

        return $done;
    }

    /**
     * All the messages of the user, the unapproved and the trashed ones too (or the ones of the given modes).
     *
     * @param   int       $userid  The user.
     * @param   string[]  $modes   The modes of KunenaMessageHelper::getLatestMessages(): recent (the published ones), unapproved,
     *                             deleted.
     *
     * @since   Kunena 8.0
     */
    public static function messages(int $userid, array $modes = ['recent', 'unapproved', 'deleted']): array
    {
        $messages = [];

        // No user: getLatestMessages() leaves out its filter for the user 0, and gave the messages of everybody.
        if ($userid <= 0) {
            return $messages;
        }

        // By their author, not with getLatestMessages(): that looks in the channels of the categories, and left out the messages of a
        // category which shows only the topics of others.
        $db = Factory::getContainer()->get('DatabaseDriver');

        foreach ($modes as $mode) {
            [$hold, $right] = match ($mode) {
                'unapproved' => [' = 1', 'approve'],
                'deleted'    => [' >= 2', 'undelete'],
                default      => [' = 0', 'read'],
            };
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__kunena_messages'))
                ->where($db->quoteName('userid') . ' = ' . $userid)
                ->where($db->quoteName('hold') . $hold)
                ->order($db->quoteName('time') . ' DESC, ' . $db->quoteName('id') . ' DESC');

            $messages += array_filter(
                KunenaMessageHelper::getMessages($db->setQuery($query)->loadColumn(), 'none'),
                static fn (KunenaMessage $message): bool => !self::refusalAnywhere($message, $right),
            );
        }

        return $messages;
    }

    /**
     * Why the user who is logged in has no right to a message, on whatever page he is: a category of another language, or of another forum of the site, is not
     * there for the visitor of a page, so the posts of a spammer in it stayed, and the ban said that all of them were deleted.
     *
     * @param   KunenaMessage  $message  The message.
     * @param   string         $right    The right.
     *
     * @return  Throwable|null  Null when he has the right.
     *
     * @since   Kunena 8.0
     */
    public static function refusalAnywhere(KunenaMessage $message, string $right): ?Throwable
    {
        $user = KunenaUserHelper::getMyself();

        // The backend has no language or forum of a page.
        if (!Factory::getApplication()->isClient('site')) {
            return $message->tryAuthorise($right, $user, false) ?: null;
        }

        // The language and the forum of the page count for the current user only (KunenaCategory::authoriseRead()).
        KunenaUserHelper::setMyself(KunenaUserHelper::get(0));

        try {
            return $message->tryAuthorise($right, $user, false) ?: null;
        } finally {
            KunenaUserHelper::setMyself($user);
        }
    }

    /**
     * Empties the profile: the avatar (and its upload), the signature, the personal text, the website, the place, the socials.
     *
     * @param   int  $userid  The user.
     *
     * @since   Kunena 8.0
     */
    private static function clearProfile(int $userid): bool
    {
        $user = KunenaUserHelper::get($userid);

        KunenaAvatarFiles::deleteUpload($user->avatar, $userid);

        $user->avatar       = '';
        $user->signature    = '';
        $user->personalText = '';
        $user->websitename  = '';
        $user->websiteurl   = '';
        $user->location     = '';

        try {
            $socials = KunenaUserSocials::getInstance($userid);
            $socials->clearValues();
            $socials->save();
        } catch (Throwable) {
            // The rest of the profile is still emptied.
        }

        return $user->save();
    }
}
