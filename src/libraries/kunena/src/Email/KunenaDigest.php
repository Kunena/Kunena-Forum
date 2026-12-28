<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Email
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Email;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;

/**
 * The digest of the subscriptions: a user who chose a daily or a weekly digest gets no e-mail for each new reply in the topics and
 * categories he follows; the replies are collected, and the scheduler task sends him one e-mail with all of them, grouped by topic.
 *
 * The choice of the user is the Joomla parameter kunena_digest, the time of his last digest kunena_digest_sent. Only the e-mails of
 * the subscriptions go into a digest: the moderators, the administrators and the followers of a user keep their e-mail of each post.
 *
 * @since   Kunena 8.0
 */
abstract class KunenaDigest
{
    /**
     * An e-mail for each new reply (the default).
     *
     * @since   Kunena 8.0
     */
    public const int EACH = 0;

    /**
     * One e-mail a day.
     *
     * @since   Kunena 8.0
     */
    public const int DAILY = 1;

    /**
     * One e-mail a week.
     *
     * @since   Kunena 8.0
     */
    public const int WEEKLY = 2;

    /**
     * The Joomla parameter of the user with his choice.
     *
     * @since   Kunena 8.0
     */
    public const string PARAM = 'kunena_digest';

    /**
     * The Joomla parameter of the user with the time of his last digest.
     *
     * @since   Kunena 8.0
     */
    public const string SENT_PARAM = 'kunena_digest_sent';

    /**
     * The most replies in one digest: the newest ones (the others are only counted, with a link to the forum).
     *
     * @since   Kunena 8.0
     */
    public const int MAX_MESSAGES = 50;

    /**
     * The routine of the scheduler which sends the digests (plg_task_kunena).
     *
     * @since   Kunena 8.0
     */
    public const string TASK = 'send.digests';

    /**
     * A digest may come this much earlier (seconds) than its day or its week: a task does not start at the same second each time, and
     * a digest which was not due by some seconds waited for the next run (an hour later each day, or a day with a daily task).
     *
     * @since   Kunena 8.0
     */
    public const int TOLERANCE = 1800;

    /**
     * Can the digests be sent on this site (null: not checked yet in this request)?
     *
     * @var     boolean|null
     * @since   Kunena 8.0
     */
    protected static ?bool $available = null;

    /**
     * Can the digests be sent: the plugin of the tasks of Kunena is enabled and a task of the routine is enabled? Without
     * them a digest is never sent, and a user who chose one would get no e-mail of his subscriptions at all.
     *
     * @param   bool   $pluginEnabled  Is the plugin plg_task_kunena enabled?
     * @param   int[]  $taskStates     The states of the tasks of the routine (1: enabled, 0: disabled, -2: trashed).
     *
     * @since   Kunena 8.0
     */
    public static function canSend(bool $pluginEnabled, array $taskStates): bool
    {
        return $pluginEnabled && \in_array(1, array_map(intval(...), $taskStates), true);
    }

    /**
     * Can the digests be sent on this site (canSend())? Checked once in a request.
     *
     * @since   Kunena 8.0
     */
    public static function isAvailable(): bool
    {
        if (self::$available === null) {
            try {
                $db    = self::getDatabase();
                $query = $db->createQuery()
                    ->select($db->quoteName('state'))
                    ->from($db->quoteName('#__scheduler_tasks'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote(self::TASK));
                $states = (array) $db->setQuery($query)->loadColumn();

                self::$available = self::canSend(PluginHelper::isEnabled('task', 'kunena'), $states);
            } catch (Exception) {
                // Without the scheduler, no digest: each post is sent at once.
                self::$available = false;
            }
        }

        return self::$available;
    }

    /**
     * The seconds between two digests of a choice (0: each reply, no wait).
     *
     * @param   int  $frequency  The choice (EACH, DAILY or WEEKLY).
     *
     * @since   Kunena 8.0
     */
    public static function interval(int $frequency): int
    {
        return match ($frequency) {
            self::DAILY  => 86400,
            self::WEEKLY => 604800,
            default      => 0,
        };
    }

    /**
     * The choice which a request sends, or the default.
     *
     * @param   mixed  $value  The value.
     *
     * @since   Kunena 8.0
     */
    public static function clean(mixed $value): int
    {
        $value = is_numeric($value) ? (int) $value : self::EACH;

        return \in_array($value, [self::EACH, self::DAILY, self::WEEKLY], true) ? $value : self::EACH;
    }

    /**
     * The recipients of the e-mail of a new post: the ones who get it now, and the ones whose post goes into their digest (a plain
     * subscriber who chose a digest; not a moderator, an administrator or a follower of the author, nor somebody without an id).
     *
     * @param   object[]  $recipients   The recipients (id, subscription, moderator, admin, follower).
     * @param   int[]     $frequencies  The choices of the users: [user id => choice].
     *
     * @return  array{0: object[], 1: int[]}  The recipients of the e-mail now, and the ids of the users of a digest.
     *
     * @since   Kunena 8.0
     */
    public static function split(array $recipients, array $frequencies): array
    {
        $now    = [];
        $digest = [];

        foreach ($recipients as $recipient) {
            $id = (int) ($recipient->id ?? 0);

            $plainSubscriber = !empty($recipient->subscription) && empty($recipient->moderator) && empty($recipient->admin)
                && empty($recipient->follower);

            if ($id > 0 && $plainSubscriber && ($frequencies[$id] ?? self::EACH) !== self::EACH) {
                $digest[$id] = $id;

                continue;
            }

            $now[] = $recipient;
        }

        return [$now, array_values($digest)];
    }

    /**
     * Whether the digest of a user is due: his choice is over since his last digest (or since his oldest collected reply when he got
     * none yet). A user who went back to an e-mail for each reply gets what was collected at once.
     *
     * @param   int  $frequency     His choice.
     * @param   int  $lastSent      The time of his last digest (0: none).
     * @param   int  $firstPending  The time of his oldest collected reply.
     * @param   int  $now           Now.
     *
     * @since   Kunena 8.0
     */
    public static function isDue(int $frequency, int $lastSent, int $firstPending, int $now): bool
    {
        $interval = self::interval($frequency);

        if ($interval === 0) {
            return true;
        }

        return $now - ($lastSent > 0 ? $lastSent : $firstPending) >= $interval - self::TOLERANCE;
    }

    /**
     * The choices of users, read with one query (their Joomla parameters, kept for the other reads of the request).
     *
     * @param   int[]  $ids  The ids of the users.
     *
     * @return  int[]  [user id => choice]
     *
     * @since   Kunena 8.0
     */
    public static function frequencies(array $ids): array
    {
        return array_map(static fn (array $params): int => self::clean($params[self::PARAM] ?? self::EACH), self::userParams($ids));
    }

    /**
     * The Joomla parameters of users, read with one query.
     *
     * @param   int[]  $ids  The ids of the users.
     *
     * @return  array  [user id => parameters (an empty array when they are not valid)]
     *
     * @since   Kunena 8.0
     */
    protected static function userParams(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map(intval(...), $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $db    = self::getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'params']))
            ->from($db->quoteName('#__users'))
            ->whereIn($db->quoteName('id'), $ids);

        $users = [];

        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $params                 = json_decode((string) $row->params, true);
            $users[(int) $row->id]  = \is_array($params) ? $params : [];
        }

        return $users;
    }

    /**
     * Collect a new post for the digests of users (a post which is collected twice stays once).
     *
     * @param   int    $messageId  The id of the message.
     * @param   int[]  $userIds    The users.
     * @param   int    $time       The time of the post (0: now).
     *
     * @since   Kunena 8.0
     */
    public static function collect(int $messageId, array $userIds, int $time = 0): void
    {
        $userIds = array_values(array_unique(array_filter(array_map(intval(...), $userIds), static fn (int $id): bool => $id > 0)));

        if ($messageId <= 0 || !$userIds) {
            return;
        }

        $db   = self::getDatabase();
        $time = $time > 0 ? $time : time();
        $rows = array_map(static fn (int $userid): string => $userid . ', ' . $messageId . ', ' . $time, $userIds);

        $db->setQuery(
            'INSERT IGNORE INTO ' . $db->quoteName('#__kunena_digest')
            . ' (' . implode(', ', $db->quoteName(['user_id', 'message_id', 'created_time'])) . ') VALUES (' . implode('), (', $rows) . ')'
        )->execute();
    }

    /**
     * The collected posts, by user: [user id => ['first' => time of the oldest, 'ids' => message ids, the newest first]].
     *
     * @since   Kunena 8.0
     */
    public static function pending(): array
    {
        $db    = self::getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['user_id', 'message_id', 'created_time']))
            ->from($db->quoteName('#__kunena_digest'))
            ->order($db->quoteName('user_id') . ', ' . $db->quoteName('created_time') . ' DESC, ' . $db->quoteName('message_id') . ' DESC');

        $pending = [];

        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $userid = (int) $row->user_id;
            $time   = (int) $row->created_time;

            $pending[$userid]['ids'][] = (int) $row->message_id;
            $pending[$userid]['first'] = min($pending[$userid]['first'] ?? $time, $time);
        }

        return $pending;
    }

    /**
     * Can the forum send e-mails now?
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private static function mailIsOn(): bool
    {
        $config = KunenaFactory::getConfig();

        return Factory::getApplication()->get('mailonline', 1) && $config->sendEmails && MailHelper::isEmailAddress((string) $config->email);
    }

    /**
     * Send the digests which are due (the scheduler task): each user gets one e-mail with his collected posts which still exist and
     * which he may still read; his collected posts are removed, and the time of his digest is kept.
     *
     * @param   int  $now  Now.
     *
     * @return  array{users: int, sent: int}  The users whose digest was due, and the e-mails which were sent.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function sendDue(int $now): array
    {
        $result  = ['users' => 0, 'sent' => 0];
        $pending = self::pending();

        // Without e-mails (the mail of the site or of the forum is off, the forum has no valid address) the posts wait: every e-mail
        // failed, and the collected posts were deleted all the same.
        if (!$pending || !self::mailIsOn()) {
            return $result;
        }

        KunenaFactory::loadLanguage('com_kunena', 'site');

        // The format of the dates (COM_KUNENA_LIB_DATETIME_FMT): the task does not run the pages of the forum, which load this file,
        // so the name of the key was the format and the dates of the e-mail were a jumble of date parts.
        KunenaFactory::loadLanguage('com_kunena.libraries', 'admin');
        $users = self::userParams(array_keys($pending));

        foreach ($pending as $userid => $collected) {
            $frequency = self::clean($users[$userid][self::PARAM] ?? self::EACH);
            $lastSent  = (int) ($users[$userid][self::SENT_PARAM] ?? 0);

            if (!self::isDue($frequency, $lastSent, (int) $collected['first'], $now)) {
                continue;
            }

            $result['users']++;

            if (self::send(KunenaUserHelper::get($userid), $collected['ids'])) {
                $result['sent']++;
            }

            // The collected posts go, sent or not readable any more: a failed e-mail is not sent again and again. A post which waits for approval again
            // stays for the next digest: the approval does not tell about a post which was told before, so nobody ever read of it.
            $db    = self::getDatabase();
            $query = $db->createQuery()
                ->delete($db->quoteName('#__kunena_digest'))
                ->where($db->quoteName('user_id') . ' = :userid')
                ->whereIn($db->quoteName('message_id'), $collected['ids'])
                ->where($db->quoteName('message_id') . ' NOT IN (SELECT m.id FROM ' . $db->quoteName('#__kunena_messages', 'm')
                    . ' INNER JOIN ' . $db->quoteName('#__kunena_topics', 't') . ' ON t.id = m.thread WHERE GREATEST(m.hold, t.hold) = 1)')
                ->bind(':userid', $userid, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            KunenaUserHelper::setJoomlaParam($userid, self::SENT_PARAM, $now);
        }

        return $result;
    }

    /**
     * The topics and the categories of the list which the user subscribes to now (none with the subscriptions off).
     *
     * @param   int    $userid       The user.
     * @param   int[]  $topicIds     The topics.
     * @param   int[]  $categoryIds  The categories.
     *
     * @return  array{topics: array<int, true>, categories: array<int, true>}
     *
     * @since   Kunena 8.0
     */
    public static function subscriptions(int $userid, array $topicIds, array $categoryIds): array
    {
        $result = ['topics' => [], 'categories' => []];
        $config = KunenaFactory::getConfig();

        if ($userid <= 0 || !$config->allowSubscriptions) {
            return $result;
        }

        $db    = self::getDatabase();
        $lists = [
            'topics'     => ['#__kunena_user_topics', 'topic_id', $topicIds, $config->topicSubscriptions !== 'disabled'],
            'categories' => ['#__kunena_user_categories', 'category_id', $categoryIds, $config->categorySubscriptions !== 'disabled'],
        ];

        foreach ($lists as $key => [$table, $column, $list, $on]) {
            $list = array_values(array_unique(array_filter(array_map(intval(...), $list))));

            if (!$list || !$on) {
                continue;
            }

            $query = $db->createQuery()
                ->select($db->quoteName($column))
                ->from($db->quoteName($table))
                ->where($db->quoteName('user_id') . ' = ' . $userid)
                ->where($db->quoteName('subscribed') . ' > 0')
                ->whereIn($db->quoteName($column), $list);

            foreach ((array) $db->setQuery($query)->loadColumn() as $id) {
                $result[$key][(int) $id] = true;
            }
        }

        return $result;
    }

    /**
     * Send the digest of a user: his posts which still exist and which he may read, grouped by topic.
     *
     * @param   KunenaUser  $user  The user.
     * @param   int[]       $ids   The ids of the messages, the newest first.
     *
     * @return  boolean  Whether an e-mail was sent (false also when nothing is left to send).
     *
     * @since   Kunena 8.0
     */
    public static function send(KunenaUser $user, array $ids): bool
    {
        if (!$user->exists() || $user->isBlocked() || !MailHelper::isEmailAddress((string) $user->email)) {
            return false;
        }

        $more       = \count($ids);
        $topics     = [];
        $messages   = [];
        $subscribed = [];
        $accepted   = 0;

        // The newest posts which he may get, however many of the newer ones he may not: only the newest 50 were looked at, so when these were
        // of a topic which he left, no e-mail was sent and the older posts were gone.
        foreach (array_values($ids) as $index => $id) {
            if ($accepted === self::MAX_MESSAGES) {
                break;
            }

            if ($index % self::MAX_MESSAGES === 0) {
                $messages   = KunenaMessageHelper::getMessages(\array_slice($ids, $index, self::MAX_MESSAGES), 'none');
                $subscribed = self::subscriptions(
                    (int) $user->userid,
                    array_map(static fn (KunenaMessage $message): int => (int) $message->thread, $messages),
                    array_map(static fn (KunenaMessage $message): int => (int) $message->catid, $messages)
                );
            }

            $more--;
            $message = $messages[$id] ?? null;

            // The rule of the e-mails of the mail queue, also for a category whose rights nobody knows on the console: its posts were
            // left out, and removed from the collected posts all the same.
            if (!$message instanceof KunenaMessage || !$message->exists() || (int) $message->hold !== 0 || !$message->mayGetNotification($user, false)) {
                continue;
            }

            // A post of a topic or a category which the user does not subscribe to any more (he unsubscribed after it was collected,
            // also with the link of an e-mail, or the subscriptions are off): it was in the digest all the same.
            if (!isset($subscribed['topics'][(int) $message->thread]) && !isset($subscribed['categories'][(int) $message->catid])) {
                continue;
            }

            // A post of a user whom he ignores now (he may have started after the post was collected): the e-mails of the
            // subscriptions leave those out, the digest still had them.
            if (KunenaUserIgnore::isIgnoring((int) $user->userid, (int) $message->userid)) {
                continue;
            }

            $topics[(int) $message->thread][] = $message;
            $accepted++;
        }

        if ($topics === []) {
            return false;
        }

        // The e-mail is in the language and the time zone of the user who gets it (as the e-mails of the subscriptions), not in
        // those of whoever runs the task (the visitor whose page ran the scheduler, an administrator, the command line).
        $language        = Factory::getApplication()->getLanguage();
        $currentLanguage = $language->getTag();
        $mailLanguage    = KunenaUserHelper::getMailLanguage($user);
        $switch          = $mailLanguage !== '' && $mailLanguage !== $currentLanguage;
        $timezone        = (string) KunenaUserHelper::getJoomlaParam((int) $user->userid, 'timezone', '') ?: (string) Factory::getApplication()->get('offset', 'UTC');

        if ($switch) {
            KunenaFactory::loadLanguageMail('com_kunena', 'site', $mailLanguage);
            KunenaFactory::loadLanguageMail('com_kunena.libraries', 'admin', $mailLanguage);
            // The names of the months in the dates are texts of Joomla.
            $language->load('joomla', JPATH_SITE, $mailLanguage, true, false);
        }

        try {
            $config = KunenaFactory::getConfig();
            $base   = rtrim(KunenaRoute::siteHost(), '/');
            $count  = array_sum(array_map(count(...), $topics));
            $texts  = KunenaMailTemplate::language($mailLanguage ?: $currentLanguage);
            $intro  = KunenaMailTemplate::plural($texts, 'COM_KUNENA_DIGEST_INTRO', $count, (string) $config->boardTitle);
            // The posts as HTML, and the same as plain text.
            $posts = ['html' => '', 'text' => ''];

            foreach ($topics as $list) {
                $items = [];

                foreach ($list as $message) {
                    // The text of the post only with "Include post contents" (mailFull), as the e-mails of the subscriptions: the
                    // digest had a part of it with the option off. It is plain text: strip_tags() cut it at a "<" of the member.
                    $excerpt = $config->mailFull ? (string) mb_substr(trim(preg_replace('/\s+/', ' ', (string) KunenaParser::stripBBCode((string) $message->message, 0, false))), 0, 200, 'UTF-8') : '';

                    $items[] = self::postItem(
                        (string) $message->getAuthor()->getName('', false),
                        (string) $message->getTime()->toKunena('datetime', $timezone),
                        KunenaEmail::utm($base . $message->getPermaUrl(null, false)),
                        $excerpt,
                        Text::_('COM_KUNENA_DIGEST_READ')
                    );
                }

                $part = self::topicList(
                    (string) $list[0]->getTopic()->subject,
                    KunenaEmail::utm($base . $list[0]->getPermaUrl(null, false)),
                    $items
                );
                $posts['html'] .= $part['html'];
                $posts['text'] .= $part['text'];
            }

            $moreText   = $more ? KunenaMailTemplate::plural($texts, 'COM_KUNENA_DIGEST_MORE', $more) : '';
            $moreHtml   = $more ? '<p>' . $moreText . '</p>' : '';
            $settings   = $base . KunenaRoute::_('index.php?option=com_kunena&view=user&layout=edit', false);
            $footerHtml = Text::sprintf(
                'COM_KUNENA_DIGEST_FOOTER',
                '<a href="' . self::escape($settings) . '">' . Text::_('COM_KUNENA_DIGEST_SETTINGS') . '</a>'
            );
            $footerText = Text::sprintf('COM_KUNENA_DIGEST_FOOTER', Text::_('COM_KUNENA_DIGEST_SETTINGS')) . "\n" . $settings;
            $subject    = MailHelper::cleanSubject(KunenaMailTemplate::plural($texts, 'COM_KUNENA_DIGEST_SUBJECT', $count, (string) $config->boardTitle));

            try {
                $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                $mail->setSubject($subject);
                // The name of the sender of the e-mails of the forum (emailSenderName), as the e-mails of the subscriptions.
                $mail->setSender([$config->email, !empty($config->emailSenderName) ? MailHelper::cleanAddress((string) $config->emailSenderName) : (string) $config->boardTitle]);

                if (KunenaMailTemplate::isUsed('com_kunena.digest')) {
                    // The mail template of Joomla (System, Mail Templates).
                    $values = [
                        'sitename'   => (string) Factory::getApplication()->get('sitename'),
                        'boardtitle' => (string) $config->boardTitle,
                        'count'      => (string) $count,
                        'subject'    => $subject,
                        'intro'      => $intro,
                        'posts'      => $posts['text'],
                        'more'       => $moreText,
                        'footer'     => $footerText,
                        'url'        => $base . KunenaRoute::_('index.php?option=com_kunena&view=home', false),
                    ];
                    $html = ['posts' => $posts['html'], 'more' => $moreHtml, 'footer' => $footerHtml] + $values;

                    return KunenaMailTemplate::send('com_kunena.digest', $mailLanguage, $mail, $html, $values, ['sitename', 'boardtitle', 'count', 'subject', 'intro', 'url'], (string) $user->email);
                }

                $body = '<p>' . self::escape($intro) . '</p>' . $posts['html'] . $moreHtml . '<p style="font-size:.9em;color:#666">' . $footerHtml . '</p>';
                $text = $intro . "\n" . $posts['text'] . ($more ? "\n" . $moreText . "\n" : '') . "\n" . $footerText;

                KunenaEmail::setBody($mail, $body, $text);

                return (bool) KunenaEmail::send($mail, [$user->email]);
            } catch (Exception) {
                return false;
            }
        } finally {
            if ($switch) {
                KunenaFactory::loadLanguageMail('com_kunena', 'site', $currentLanguage);
                KunenaFactory::loadLanguageMail('com_kunena.libraries', 'admin', $currentLanguage);
                $language->load('joomla', JPATH_BASE, $currentLanguage, true, false);
            }
        }
    }

    /**
     * A post in the digest, as HTML and as plain text.
     *
     * @param   string  $author   The name of the author.
     * @param   string  $time     The time of the post.
     * @param   string  $url      The address of the post.
     * @param   string  $excerpt  The start of its text (empty when the e-mails have no text of the posts).
     * @param   string  $read     The text of the link to the post.
     *
     * @return  array{html: string, text: string}
     *
     * @psalm-taint-specialize
     *
     * @since   Kunena 8.0
     */
    public static function postItem(string $author, string $time, string $url, string $excerpt, string $read): array
    {
        return [
            'html' => '<li><strong>' . self::escape($author) . '</strong> &middot; ' . self::escape($time) . '<br>' . self::escape($excerpt)
                . ' <a href="' . self::escape($url) . '">' . $read . '</a></li>',
            'text' => '- ' . $author . ', ' . $time . "\n" . ($excerpt !== '' ? '  ' . $excerpt . "\n" : '') . '  ' . $url . "\n",
        ];
    }

    /**
     * The posts of a topic in the digest, as HTML and as plain text.
     *
     * @param   string  $subject  The subject of the topic.
     * @param   string  $url      The address of the topic.
     * @param   array   $items    The posts (postItem()).
     *
     * @return  array{html: string, text: string}
     *
     * @psalm-taint-specialize
     *
     * @since   Kunena 8.0
     */
    public static function topicList(string $subject, string $url, array $items): array
    {
        return [
            'html' => '<h2 style="font-size:1.1em;margin:1.2em 0 .4em"><a href="' . self::escape($url) . '">' . self::escape($subject) . '</a></h2><ul>'
                . implode('', array_column($items, 'html')) . '</ul>',
            'text' => "\n" . $subject . "\n" . implode('', array_column($items, 'text')),
        ];
    }

    /**
     * A text for the HTML of the e-mail, the quotes too (in an attribute).
     *
     * Each call keeps the taints of its own text (the subject of a topic does not reach the addresses of the links).
     *
     * @param   string  $text  The text.
     *
     * @psalm-taint-specialize
     *
     * @since   Kunena 8.0
     */
    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /**
     * The database.
     *
     * @since   Kunena 8.0
     */
    protected static function getDatabase(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
