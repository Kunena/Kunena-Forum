<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Libraries
 * @subpackage    Log
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Log;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\User\KunenaUser;
use Throwable;

/**
 * implements \Kunena Log.
 *
 * @since 5.0
 */
class KunenaLog
{
    /**
     * @since   Kunena 5.0
     */
    public const int TYPE_ADMINISTRATION = 0;

    /**
     * @since   Kunena 5.0
     */
    public const int TYPE_MODERATION = 1;

    /**
     * @since   Kunena 5.0
     */
    public const int TYPE_ACTION = 2;

    /**
     * @since   Kunena 5.0
     */
    public const int TYPE_ERROR = 3;

    /**
     * @since   Kunena 5.0
     */
    public const int TYPE_REPORT = 4;

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ANNOUNCEMENT_CREATE = 'LOG_ANNOUNCEMENT_CREATE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ANNOUNCEMENT_EDIT = 'LOG_ANNOUNCEMENT_EDIT';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ANNOUNCEMENT_DELETE = 'LOG_ANNOUNCEMENT_DELETE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ANNOUNCEMENT_PUBLISH = 'LOG_ANNOUNCEMENT_PUBLISH';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ANNOUNCEMENT_UNPUBLISH = 'LOG_ANNOUNCEMENT_UNPUBLISH';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ATTACHMENT_CREATE = 'LOG_ATTACHMENT_CREATE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ATTACHMENT_DELETE = 'LOG_ATTACHMENT_DELETE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_CREATE = 'LOG_POST_CREATE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_EDIT = 'LOG_POST_EDIT';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_DELETE = 'LOG_POST_DELETE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_UNDELETE = 'LOG_POST_UNDELETE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_DESTROY = 'LOG_POST_DESTROY';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_MODERATE = 'LOG_POST_MODERATE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_APPROVE = 'LOG_POST_APPROVE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_REPORT = 'LOG_POST_REPORT';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_THANKYOU = 'LOG_POST_THANKYOU';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POST_UNTHANKYOU = 'LOG_POST_UNTHANKYOU';

    /**
     * A reply accepted as the answer of its topic.
     *
     * @since   Kunena 8.0
     */
    public const string LOG_POST_ANSWER = 'LOG_POST_ANSWER';

    /**
     * The accepted answer of a topic removed.
     *
     * @since   Kunena 8.0
     */
    public const string LOG_POST_UNANSWER = 'LOG_POST_UNANSWER';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_POLL_MODERATE = 'LOG_POLL_MODERATE';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public const string LOG_USER_REPORT_STOPFORUMSPAM = 'LOG_USER_REPORT_STOPFORUMSPAM';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public const string LOG_PRIVATE_POST_CREATE = 'LOG_PRIVATE_POST_CREATE';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public const string LOG_PRIVATE_POST_EDIT = 'LOG_PRIVATE_POST_EDIT';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public const string LOG_PRIVATE_POST_DELETE = 'LOG_PRIVATE_POST_DELETE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_ICON = 'LOG_TOPIC_ICON';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_CREATE = 'LOG_TOPIC_CREATE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_EDIT = 'LOG_TOPIC_EDIT';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_FAVORITE = 'LOG_TOPIC_FAVORITE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_LOCK = 'LOG_TOPIC_LOCK';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_UNLOCK = 'LOG_TOPIC_UNLOCK';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_STICKY = 'LOG_TOPIC_STICKY';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_UNFAVORITE = 'LOG_TOPIC_UNFAVORITE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_UNSTICKY = 'LOG_TOPIC_UNSTICKY';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_MODERATE = 'LOG_TOPIC_MODERATE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_DELETE = 'LOG_TOPIC_DELETE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_UNDELETE = 'LOG_TOPIC_UNDELETE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_DESTROY = 'LOG_TOPIC_DESTROY';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_APPROVE = 'LOG_TOPIC_APPROVE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_TOPIC_REPORT = 'LOG_TOPIC_REPORT';

    /**
     * @since   Kunena 5.1.16
     */
    //const LOG_TOPIC_NOTIFY = 'LOG_TOPIC_NOTIFY';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    // Const LOG_SHADOW_TOPIC_CREATE = 'LOG_SHADOW_TOPIC_CREATE';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    // Const LOG_SHADOW_TOPIC_DELETE = 'LOG_SHADOW_TOPIC_DELETE';

    /**
     * A save of the configuration: the settings it changed (tool "Settings history").
     *
     * @since   Kunena 8.0
     */
    public const string LOG_CONFIG_EDIT = 'LOG_CONFIG_EDIT';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_USER_EDIT = 'LOG_USER_EDIT';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_USER_BLOCK = 'LOG_USER_BLOCK';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_USER_UNBLOCK = 'LOG_USER_UNBLOCK';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_USER_BAN = 'LOG_USER_BAN';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_USER_UNBAN = 'LOG_USER_UNBAN';

    /**
     * A warning with points given to a user.
     *
     * @since   Kunena 8.0
     */
    public const string LOG_USER_WARNING = 'LOG_USER_WARNING';

    /**
     * A warning of a user removed.
     *
     * @since   Kunena 8.0
     */
    public const string LOG_USER_UNWARNING = 'LOG_USER_UNWARNING';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    // Const LOG_USER_WARNING = 'LOG_USER_WARNING';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    // Const LOG_IMAGE_ATTACHMENT_RESIZE = 'LOG_IMAGE_ATTACHMENT_RESIZE';

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    // Const LOG_IMAGE_AVATAR_RESIZE = 'LOG_IMAGE_AVATAR_RESIZE';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ERROR_GENERAL = 'LOG_ERROR_GENERAL';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ERROR_CRITICAL = 'LOG_ERROR_CRITICAL';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ERROR_ALERT = 'LOG_ERROR_ALERT';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ERROR_EMERGENCY = 'LOG_ERROR_EMERGENCY';

    /**
     * @since   Kunena 5.0
     */
    public const string LOG_ERROR_FATAL = 'LOG_ERROR_FATAL';

    /**
     * @since   Kunena 7.0
     */
    public const string LOG_EMAIL_NOTIFICATION_SENT = 'LOG_EMAIL_NOTIFICATION_SENT';

    /**
     * @since   Kunena 7.0
     */
    public const string LOG_EMAIL_NOTIFICATION_NOTSENT = 'LOG_EMAIL_NOTIFICATION_NOTSENT';

    /**
     * @since   Kunena 7.0
     */
    public const string LOG_EMAIL_NOTIFICATION_START = 'LOG_EMAIL_NOTIFICATION_START';

    /**
     * @var     array| KunenaEntry[]
     * @since   Kunena 5.0
     */
    protected static array $entries = [];

    /**
     * Whether this request asked already for the write of the entries at its end.
     *
     * @var     boolean
     * @since   Kunena 8.0
     */
    protected static bool $flushRegistered = false;

    /**
     * Add a KunenaLogEntry entry to the Kunena log.
     *
     * @param   KunenaEntry  $entry  An instance of an entry to be logged.
     *
     * @return  void
     *
     * @since   Kunena 5.0
     */
    public static function addEntry(KunenaEntry $entry): void
    {
        static::$entries[] = $entry;
        static::registerFlush();
    }

    /**
     * Clear out the log entries.
     *
     * @return  void
     *
     * @since   Kunena 5.0
     */
    public static function clear(): void
    {
        static::$entries = [];
    }

    /**
     * Flush the log entries to the database for storage.
     *
     * Should only be called as a shutdown function in order to make sure all items are logged.
     *
     * @return  void
     *
     * @since   Kunena 5.0
     */
    public static function flush(): void
    {
        if (!empty(static::$entries)) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->insert($db->quoteName('#__kunena_logs'))
                ->columns('type, user_id, category_id, topic_id, target_user, ip, time, operation, data');

            foreach (static::$entries as $entry) {
                $fields = [];

                foreach ($entry->getData() as $field) {
                    $fields[] = $db->quote($field);
                }

                $fields = implode(',', $fields);

                $query->values($fields);
            }

            $db->setQuery($query);
            $db->execute();

            // The copy in the action log of Joomla must never break the request or the log of Kunena.
            try {
                KunenaActionLog::write(static::$entries);
            } catch (Throwable) {
            }

            static::clear();
        }
    }

    /**
     * Log new entry.
     *
     * @param   int                  $type       Log entry type.
     * @param   string               $operation  Performed operation.
     * @param   string|array         $data       JSON encoded string.
     * @param   KunenaCategory|null  $category   Target category.
     * @param   KunenaTopic|null     $topic      Target topic.
     * @param   KunenaUser|null      $user       Target user.
     *
     * @return  void
     *
     * @since   Kunena 5.0
     *
     * @throws Exception
     */
    public static function log(
        int $type,
        string $operation,
        $data,
        ?KunenaCategory $category = null,
        ?KunenaTopic $topic = null,
        ?KunenaUser $user = null
    ): void {
        static::$entries[] = new KunenaEntry($type, $operation, $data, $category, $topic, $user);
        static::registerFlush();
    }

    /**
     * Write the entries at the end of the request, from its first entry. Only the error handler of the frontend asked for it
     * (KunenaError::initialize()): it does nothing on a development build (-DEV, -GIT) and a request outside the frontend (the
     * API) never runs it, so their entries (the moderation) were never written. A second write finds no entries.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected static function registerFlush(): void
    {
        if (static::$flushRegistered) {
            return;
        }

        static::$flushRegistered = true;
        static::registerShutdown([static::class, 'flushAtShutdown']);
    }

    /**
     * @param   callable  $callback  The function to run at the end of the request.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected static function registerShutdown(callable $callback): void
    {
        register_shutdown_function($callback);
    }

    /**
     * Takes the author of a message out of the entries about it: he made the message anonymous. What a moderator did with it stays, with
     * the moderator, also when that is the author himself.
     *
     * @param   int  $messageId  The message.
     * @param   int  $author     The user who wrote it.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function anonymize(int $messageId, int $author): void
    {
        if ($messageId < 1 || $author < 1) {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'type', 'user_id', 'target_user', 'data']))
            ->from($db->quoteName('#__kunena_logs'))
            ->where('(' . $db->quoteName('user_id') . ' = ' . $author . ' OR ' . $db->quoteName('target_user') . ' = ' . $author . ')')
            ->where($db->quoteName('data') . ' LIKE ' . $db->quote('%"mesid":%' . $messageId . '%'));
        $own    = [];
        $others = [];

        foreach ((array) $db->setQuery($query)->loadObjectList() as $entry) {
            // The number itself: 12 is in 123 too. The entry of a moved post has it one level deeper: it kept the name.
            $data = (array) json_decode((string) $entry->data, true);

            if ((int) ($data['mesid'] ?? $data['move']['mesid'] ?? 0) !== $messageId) {
                continue;
            }

            if ((int) $entry->user_id === $author && (int) $entry->type === self::TYPE_ACTION) {
                $own[] = (int) $entry->id;
            }

            if ((int) $entry->target_user === $author) {
                $others[] = (int) $entry->id;
            }
        }

        foreach ([[$own, 'user_id = 0, ip = ' . $db->quote('')], [$others, 'target_user = 0']] as [$ids, $set]) {
            if ($ids) {
                $db->setQuery('UPDATE ' . $db->quoteName('#__kunena_logs') . ' SET ' . $set . ' WHERE id IN (' . implode(',', $ids) . ')')->execute();
            }
        }
    }

    /**
     * The write at the end of the request: a failure there (the database gone) is not shown to the user, after the page.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function flushAtShutdown(): void
    {
        try {
            static::flush();
        } catch (Throwable) {
        }
    }
}
