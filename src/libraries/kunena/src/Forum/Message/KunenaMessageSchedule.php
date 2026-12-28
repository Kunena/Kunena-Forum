<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Forum.Message
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Message;

\defined('_JEXEC') or die();

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;
use Throwable;

/**
 * A reply which is published at a date and time chosen by its author.
 *
 * The reply is saved as an unapproved message (hold 1) with its time in scheduled_time: until then only its author and the
 * moderators see it. The scheduler task publishes it when its time has come, unless it was held for review when it was posted
 * (scheduled_review 1) or its category requires review then and its author is no moderator of it: that one stays for a moderator.
 *
 * @since   Kunena 8.0
 */
abstract class KunenaMessageSchedule
{
    /**
     * The value of the field is no date and time.
     */
    public const INVALID = -1;

    /**
     * The date and time of the field is not in the future.
     */
    public const PAST = -2;

    /**
     * The time of the value of a datetime-local field (Y-m-d\TH:i, or with seconds).
     *
     * @param   string   $value     The value of the field.
     * @param   string   $timezone  The time zone in which the value is read (UTC when it is unknown).
     * @param   integer  $now       The current time.
     *
     * @return  integer  0 for an empty value (no schedule), the Unix time of a date in the future, or self::INVALID or self::PAST.
     *
     * @since   Kunena 8.0
     */
    public static function parse(string $value, string $timezone, int $now): int
    {
        $value = trim($value);

        if ($value === '') {
            return 0;
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value, $matches)) {
            return self::INVALID;
        }

        try {
            $zone = new DateTimeZone($timezone);
        } catch (Exception) {
            $zone = new DateTimeZone('UTC');
        }

        $format = isset($matches[1]) ? 'Y-m-d\TH:i:s' : 'Y-m-d\TH:i';
        $date   = DateTimeImmutable::createFromFormat('!' . $format, $value, $zone);

        // A date which does not exist (a day which February does not have, the hour 25, an hour skipped by the summer time) is moved by PHP.
        if (!$date || $date->format($format) !== $value) {
            return self::INVALID;
        }

        $time = $date->getTimestamp();

        // The column of the time is int(11): a later date (after 2038-01-19) was a raw database error ("Out of range value").
        if ($time > 2147483647) {
            return self::INVALID;
        }

        return $time > $now ? $time : self::PAST;
    }

    /**
     * Publish the scheduled replies whose time has come, the oldest first.
     *
     * A reply held for review, or which may not be published any more (its topic is deleted, unapproved or locked, its author is
     * removed, banned or blocked, or may not reply to the topic, or its category now requires review and its author is not a moderator
     * of it), is not published: its schedule is cleared, it stays an unapproved message for the moderators.
     *
     * @param   integer  $now    The current time.
     * @param   integer  $limit  The most replies in one run.
     *
     * @return  array  ['published' => number, 'skipped' => number]
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function publishDue(int $now, int $limit = 50): array
    {
        // Not in read-only mode (a maintenance): nobody may reply then, so each due reply was taken for the run and its schedule
        // cleared, and it stayed unapproved for good. The replies wait for the end of the read-only mode. Nor while the forum is offline: the
        // inbox is off then, so nobody got a notification of the reply, also not later, and the e-mails led to a closed forum.
        if (KunenaConfig::getInstance()->readOnly || KunenaConfig::getInstance()->boardOffline) {
            return ['published' => 0, 'skipped' => 0];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('hold') . ' = 1')
            ->where($db->quoteName('scheduled_time') . ' > 0')
            ->where($db->quoteName('scheduled_time') . ' <= :now')
            ->bind(':now', $now, ParameterType::INTEGER)
            ->order([$db->quoteName('scheduled_time') . ' ASC', $db->quoteName('id') . ' ASC'])
            ->setLimit($limit);
        $db->setQuery($query);

        $result = ['published' => 0, 'skipped' => 0];

        foreach ($db->loadColumn() as $id) {
            $message   = KunenaMessageHelper::get((int) $id, true);
            $scheduled = (int) $message->scheduled_time;

            try {
                $published = self::publishOne($message, $now);
            } catch (Throwable $e) {
                self::again((int) $id, $scheduled, $now);
                Log::add('Kunena: the scheduled reply ' . (int) $id . ' could not be published: ' . $e->getMessage(), Log::ERROR, 'kunena');
                $published = false;
            }

            $result[$published ? 'published' : 'skipped']++;
        }

        return $result;
    }

    /**
     * Publish one scheduled reply, or clear its schedule when it may not be published.
     *
     * @param   KunenaMessage  $message  The reply.
     * @param   integer        $now      The current time.
     *
     * @return  boolean  The reply was published.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected static function publishOne(KunenaMessage $message, int $now): bool
    {
        // The reply is taken for this run, at once and in the database: only while it still waits (held, with a schedule). The list
        // of the run was read before: a reply which its author deleted in the meantime was published again, one which a moderator
        // approved (or another run published, the tool of the backend runs beside the task) sent its e-mails a second time, and two
        // runs at once both counted the post.
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_messages'))
            ->set($db->quoteName('scheduled_time') . ' = 0')
            ->where($db->quoteName('id') . ' = ' . (int) $message->id)
            ->where($db->quoteName('hold') . ' = 1')
            ->where($db->quoteName('scheduled_time') . ' > 0');
        $db->setQuery($query)->execute();

        if ($db->getAffectedRows() < 1) {
            return false;
        }

        $topic  = $message->getTopic();
        $author = KunenaUserHelper::get((int) $message->userid);

        // A locked topic refuses the reply through the right to reply (isAuthorised()), which lets the moderators of the category
        // reply there, as the form did: the lock was checked on its own too, so the scheduled reply of a moderator in a locked topic
        // was never published.
        if (
            $message->scheduled_review
            || !$topic->exists() || $topic->hold != 0
            || !$author->exists() || $author->isBanned() || $author->isBlocked()
            || !$topic->isAuthorised('reply', $author)
            || ($topic->getCategory()->review && !$topic->getCategory()->isAuthorised('moderate', $author))
        ) {
            self::clear((int) $message->id);

            return false;
        }

        // The time at which it appears, not the one it was planned for: a run is always a little later (hours, when the task did not run),
        // and who read the topic in between never saw the reply as new.
        $message->time = max($now, (int) $topic->last_post_time + 1);

        // The reply is published as if its author posted it now: the user who runs the task (a visitor, an administrator or
        // nobody on the command line) still gets the e-mail of a subscriber, and the topic is not marked read for him.
        $me = KunenaUserHelper::setMyself($author);

        // But he is not there: in the request of a member who is logged in, the topic was marked read for him, with replies which he never saw.
        $message->publishWithoutAuthor();
        $lastPostTime = (int) $topic->last_post_time;

        try {
            if (!$message->publish(KunenaForum::PUBLISHED)) {
                throw new RuntimeException('The reply was not saved.');
            }

            // He had read all the posts before it: his own reply does not make the topic new for him.
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__kunena_user_read'))
                    ->set($db->quoteName('time') . ' = ' . (int) $message->time)
                    ->set($db->quoteName('message_id') . ' = ' . (int) $message->id)
                    ->where($db->quoteName('user_id') . ' = ' . (int) $message->userid)
                    ->where($db->quoteName('topic_id') . ' = ' . (int) $topic->id)
                    ->where($db->quoteName('time') . ' >= ' . $lastPostTime)
                    ->where($db->quoteName('time') . ' < ' . (int) $message->time)
            )->execute();

            // The reply is published: an e-mail which cannot be queued does not make it unpublished.
            try {
                // Outside of the site (the administrator, the command line) the link of the e-mail is made for the site.
                $url = Factory::getApplication()->isClient('site') ? null : Uri::root() . $message->getPermaUri()->toString();

                $message->processNotification($url);
                // The mention e-mail gets the same link: its own address of the request was that of the command line.
                $message->sendMentionNotifications('', true, (string) $url);
            } catch (Throwable $e) {
                Log::add('Kunena: the notifications of the scheduled reply ' . (int) $message->id . ' failed: ' . $e->getMessage(), Log::ERROR, 'kunena');
            }
        } finally {
            KunenaUserHelper::setMyself($me);
        }

        return true;
    }

    /**
     * A reply which could not be saved (a lock of the database, a full disk) is tried again by the next runs, for a day: its schedule was
     * taken for the run, so one failure left it unapproved for good, and its author was not told. After that day it waits for a moderator,
     * so a reply which can never be saved does not keep the others back.
     *
     * @param   integer  $id         The id of the reply.
     * @param   integer  $scheduled  The time for which it was scheduled.
     * @param   integer  $now        The current time.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected static function again(int $id, int $scheduled, int $now): void
    {
        if ($scheduled < $now - 86400) {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_messages'))
            ->set($db->quoteName('scheduled_time') . ' = ' . $scheduled)
            ->where($db->quoteName('id') . ' = ' . $id)
            ->where($db->quoteName('hold') . ' = 1')
            ->where($db->quoteName('scheduled_time') . ' = 0');

        try {
            $db->setQuery($query)->execute();
        } catch (Throwable $e) {
            Log::add('Kunena: the scheduled reply ' . $id . ' is not tried again: ' . $e->getMessage(), Log::ERROR, 'kunena');
        }
    }

    /**
     * Clear the schedule of a reply: it stays an unapproved message, which the task does not try again.
     *
     * @param   integer  $id  The id of the reply.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected static function clear(int $id): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_messages'))
            ->set($db->quoteName('scheduled_time') . ' = 0')
            ->set($db->quoteName('scheduled_review') . ' = 0')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();

        $message                   = KunenaMessageHelper::get($id);
        $message->scheduled_time   = 0;
        $message->scheduled_review = 0;
    }
}
