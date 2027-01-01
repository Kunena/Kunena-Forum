<?php

/**
 * Kunena Plugin
 *
 * @package        Kunena.Plugins
 * @subpackage     Task
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Task\Kunena\Extension;

// No direct access
\defined('_JEXEC') or die;

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Kunena\Forum\Administrator\Model\TrashsModel;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Forum\Libraries\Email\KunenaDigest;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Draft\KunenaDraftHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageSchedule;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;
use Throwable;

/**
 * A task plugin.
 * {@see ExecuteTaskEvent}.
 *
 * The methods of the tasks are called by their names in TASKS_MAP (TaskPluginTrait, through reflection): protected, so that
 * they do not look unused.
 * @since 7.0.0
 */
final class Kunena extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;
    use TaskPluginTrait;

    /**
     * The e-mails of a queued notification after which the recipients who are still to be sent are saved.
     *
     * @since  Kunena 8.0
     */
    private const int PENDING_SAVE_INTERVAL = 50;

    /**
     * For how long the e-mail to an address which is refused is tried again, in seconds.
     *
     * @since   Kunena 8.0
     */
    private const int RETRY_TIME = 259200;

    /**
     * @var array<string, array<string, string>>
     */
    private const array TASKS_MAP = [
        'remove.expiredbans' => [
            'langConstPrefix' => 'PLG_TASK_KUNENA_REMOVEEXPIREDBANS',
            'method'          => 'removeExpiredBans',
        ],
        'purge.trash' => [
            'langConstPrefix' => 'PLG_TASK_KUNENA_PURGETRASH',
            'form'            => 'trashbin',
            'method'          => 'purgeTrash',
        ],
        'add.mailsqueue' => [
            'langConstPrefix' => 'PLG_TASK_SENDNOTIFICATIONSKUNENA_SENDING',
            'method'          => 'sendAlone',
        ],
        'clean.pendingattachments' => [
            'langConstPrefix' => 'PLG_TASK_KUNENA_CLEANPENDINGATTACHMENTS',
            'method'          => 'cleanPendingAttachments',
        ],
        'unsubscribe.inactiveusers' => [
            'langConstPrefix' => 'PLG_TASK_KUNENA_UNSUBSCRIBEINACTIVE',
            'form'            => 'unsubscribeinactive',
            'method'          => 'unsubscribeInactiveUsers',
        ],
        'publish.scheduledreplies' => [
            'langConstPrefix' => 'PLG_TASK_KUNENA_PUBLISHSCHEDULED',
            'method'          => 'publishScheduledReplies',
        ],
        'send.digests' => [
            'langConstPrefix' => 'PLG_TASK_KUNENA_SENDDIGESTS',
            'method'          => 'sendAlone',
        ],
    ];

    /**
     * @var boolean
     */
    protected $autoloadLanguage = true;

    /**
     * @inheritDoc
     *
     * @return string[]
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onTaskOptionsList'    => 'advertiseRoutines',
            'onExecuteTask'        => 'runRoutine',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    /**
     * Run a task as nobody. The scheduler works in the request of any visitor, and the visitor sees only the categories of the language of his
     * page: his own scheduled reply in a category of another language was refused for good, and his digest and e-mails were left out.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function runRoutine(ExecuteTaskEvent $event): void
    {
        if (!\array_key_exists($event->getRoutineId(), self::TASKS_MAP)) {
            return;
        }

        $me = class_exists(KunenaUserHelper::class) ? KunenaUserHelper::setMyself(KunenaUserHelper::get(0)) : null;

        try {
            $this->standardRoutineHandler($event);
        } finally {
            if (class_exists(KunenaUserHelper::class)) {
                KunenaUserHelper::setMyself($me);
            }
        }
    }

    /**
     * Run a task which sends e-mails, when no other run of it is still busy. Joomla takes a run of more than five minutes (its option
     * "Task Timeout") for a dead one and starts the next beside it: both had read the same recipients, who got the e-mail twice.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return  integer  The status of the task.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function sendAlone(ExecuteTaskEvent $event): int
    {
        $db = $this->getDatabase();
        // The locks are those of the whole server: the name has the database and the prefix of the site. At most 64 characters.
        $name = $db->quote('kunena.' . md5(Factory::getApplication()->get('db') . '.' . $db->getPrefix() . '.' . $event->getRoutineId()));

        try {
            $locked = $db->setQuery('SELECT GET_LOCK(' . $name . ', 0)')->loadResult();
        } catch (RuntimeException) {
            // A server without these locks (some clusters): the task runs as before.
            $locked = null;
        }

        // The other run goes on with the e-mails; what it leaves is for the next one.
        if ($locked !== null && (int) $locked === 0) {
            return Status::OK;
        }

        try {
            return $event->getRoutineId() === 'send.digests' ? $this->sendDigests($event) : $this->sendNotifications($event);
        } finally {
            if ($locked !== null) {
                try {
                    $db->setQuery('SELECT RELEASE_LOCK(' . $name . ')')->loadResult();
                } catch (RuntimeException) {
                    // It ends with the connection.
                }
            }
        }
    }

    /**
     * Method to remove expired bans.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return  integer  The status of the task.
     *
     * @throws  Exception
     * @since   7.0.0
     */
    protected function removeExpiredBans(ExecuteTaskEvent $event): int
    {
        if (!\array_key_exists($event->getRoutineId(), self::TASKS_MAP)) {
            return Status::NO_TASK;
        }

        try {
            /** @var DatabaseDriver $db */
            $db  = $this->getDatabase();
            $now = new Date();

            // Find expired site-wide bans
            $query = $db->createQuery()
                ->select('b.*')
                ->from($db->quoteName('#__kunena_users_banned', 'b'))
                ->where($db->quoteName('b.expiration') . ' <= ' . $db->quote($now->toSql()))
                ->where($db->quoteName('b.blocked') . ' = 1')
                ->where($db->quoteName('b.expiration') . ' != ' . $db->quote('9999-12-31 23:59:59'))
                // Skip bans already handled: processing stamps modified_time at or after the expiration
                ->where('(' . $db->quoteName('b.modified_time') . ' IS NULL OR ' . $db->quoteName('b.modified_time') . ' < ' . $db->quoteName('b.expiration') . ')');

            $db->setQuery($query);
            $expiredBans      = $db->loadObjectList();
            $countExpiredbans = \count($expiredBans ?? []);
            $refused          = 0;

            foreach ($expiredBans as $ban) {
                // A user who is banned again (a newer ban which has not ended) stays blocked and banned: only the old ban is
                // marked as handled below. The account was unblocked and the profile cleared whatever other ban the user had: an
                // old ban which the task had not handled yet (a forum upgraded from a version without the task, or the task
                // switched off for a while) lifted the block of a user who was banned again since.
                $query = $db->createQuery()
                    ->select($db->quoteName(['id', 'params']))
                    ->from($db->quoteName('#__kunena_users_banned'))
                    ->where($db->quoteName('userid') . ' = ' . (int) $ban->userid)
                    ->where($db->quoteName('id') . ' != ' . (int) $ban->id)
                    ->where($db->quoteName('blocked') . ' = 1')
                    ->where($db->quoteName('expiration') . ' > ' . $db->quote($now->toSql()));
                $newer       = (int) $ban->userid > 0 ? $db->setQuery($query)->loadObjectList() : [];
                $bannedAgain = $newer !== [];

                // The newer ban blocks the account from now on, and unblocks it at its end: a ban of a version before 8.0 found it blocked
                // by this one and noted that somebody else did it, so the account stayed blocked for good.
                foreach ($newer as $other) {
                    if (!KunenaBan::forumBlocked($ban->params ?? null) || KunenaBan::forumBlocked($other->params ?? null)) {
                        continue;
                    }

                    $params  = json_decode((string) $other->params, true);
                    $params  = json_encode(['blockedByForum' => 1] + (\is_array($params) ? $params : []));
                    $otherId = (int) $other->id;

                    $db->setQuery(
                        $db->createQuery()
                            ->update($db->quoteName('#__kunena_users_banned'))
                            ->set($db->quoteName('params') . ' = :params')
                            ->where($db->quoteName('id') . ' = :id')
                            ->bind(':params', $params)
                            ->bind(':id', $otherId, ParameterType::INTEGER),
                    )->execute();
                }

                // An old ban of an address has no user: it is only marked as handled. The user of no id was loaded (a TypeError,
                // which is no Exception), so every run stopped at it and no expired ban after it was lifted any more.
                if (!$bannedAgain && (int) $ban->userid > 0) {
                    // Unblock user in Joomla
                    $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $ban->userid);
                    // Only when the ban itself blocked the account: one which an administrator had blocked before the ban (or
                    // a registration which waits for its activation) stays blocked.
                    if ($user && $user->block && KunenaBan::forumBlocked($ban->params ?? null)) {
                        $user->block = 0;

                        // Joomla tells a refused save by false (the check of its table, a user plugin). The ban is not marked as
                        // handled then, so the next run tries again: it was marked, and the account stayed blocked for good.
                        // An error of a user plugin is one refused save too: it ended every run at this ban, the bans after it
                        // were never lifted.
                        try {
                            $saved  = $user->save();
                            $reason = '';
                        } catch (Throwable $e) {
                            $saved  = false;
                            $reason = ': ' . $e->getMessage();
                        }

                        if (!$saved) {
                            KunenaFactory::loadLanguage('com_kunena.libraries', 'admin');
                            $this->logTask(
                                Text::sprintf(
                                    'PLG_TASK_KUNENA_REMOVE_EXPIRED_BANS_ERROR',
                                    Text::_('COM_KUNENA_LIB_USER_BAN_ERROR_UNBLOCK_ACCOUNT') . ' (ID ' . (int) $ban->userid . ')' . $reason,
                                ),
                                'warning',
                            );
                            $refused++;

                            continue;
                        }
                    }

                    // Update Kunena user profile
                    $profile         = KunenaFactory::getUser((int) $ban->userid);
                    $profile->banned = \null;
                    $profile->save(\true);
                }

                // Mark the ban as handled with a comment, directly in the table: KunenaBan::save() needs a moderator, which
                // the scheduler is not, so the ban was never stamped and came back at every run.
                $comments   = json_decode((string) $ban->comments) ?: [];
                $comments   = \is_array($comments) ? $comments : [];
                $comments[] = (object) ['userid' => 0, 'time' => $now->toSql(), 'comment' => Text::_('PLG_TASK_KUNENA_REMOVEEXPIREDBANSCOMMENT')];
                $comments   = json_encode($comments);
                $handledAt  = $now->toSql();
                $banId      = (int) $ban->id;

                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__kunena_users_banned'))
                        ->set($db->quoteName('modified_time') . ' = :handled')
                        ->set($db->quoteName('comments') . ' = :comments')
                        ->where($db->quoteName('id') . ' = :id')
                        ->bind(':handled', $handledAt)
                        ->bind(':comments', $comments)
                        ->bind(':id', $banId, ParameterType::INTEGER),
                )->execute();
            }

            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_REMOVE_EXPIRED_BANS_SUCCESS', $countExpiredbans - $refused));
        } catch (Exception $e) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_REMOVE_EXPIRED_BANS_ERROR', $e->getMessage()));

            return Status::KNOCKOUT;
        }

        return Status::OK;
    }

    /**
     * Method to purge trashbin.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return  integer  The status of the task.
     *
     * @throws  Exception
     * @since   7.0.0
     */
    protected function purgeTrash(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return Status::NO_RUN;
        }

        $params      = $event->getArgument('params');
        $params      = (object) $params;
        // Define $age to default value else if empty
        $age         = (int) ($params->age ?? 31);
        $app         = Factory::getApplication();
        $trashsModel = new TrashsModel();

        // The messages in the trash for longer than the age, the oldest first (500 a run). They were taken from the list of the
        // backend: one page of it (the list limit of the site, 20 by default, in the order of the ids, with the search of the
        // session which ran the task), so the rest of the trash was never purged while a lately trashed message was on that page.
        $db    = $this->getDatabase();
        $date  = (new Date('now - ' . $age . ' days'))->toUnix();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__kunena_messages'))
            // Not a message without a text (of an import, a crash): Kunena does not load it, so it is not deleted, and 500 of them, the first ones of every
            // run, kept the rest of the trash for good. Diagnostics deletes them.
            ->innerJoin($db->quoteName('#__kunena_messages_text'), $db->quoteName('mesid') . ' = ' . $db->quoteName('id'))
            ->whereIn($db->quoteName('hold'), [KunenaForum::DELETED, KunenaForum::TOPIC_DELETED])
            ->where($db->quoteName('deleted_time') . ' < :date')
            ->order($db->quoteName('deleted_time') . ' ASC, ' . $db->quoteName('id') . ' ASC')
            ->bind(':date', $date, ParameterType::INTEGER)
            ->setLimit(500);
        $cid = array_map(intval(...), (array) $db->setQuery($query)->loadColumn());

        if ($cid !== []) {
            $result = $trashsModel->purgeMessages($cid, $age);

            if (!$result) {
                $msgs = $app->getMessageQueue();

                foreach ($msgs as $msg) {
                    $this->logTask($msg['message']);
                }

                return Status::KNOCKOUT;
            }
        }

        return Status::OK;
    }

    /**
     * Method to retrieve the list of mails to send from the table and send them.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return integer  The routine exit code.
     *
     * @since  7.1.0
     * @throws Exception
     */
    protected function sendNotifications(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return Status::NO_RUN;
        }

        $config = KunenaFactory::getConfig();

        // The forum sends no e-mail now ("Send E-mails to Users"): the queue waits, as the digests do. The option was read only when a post
        // was written, so what was in the queue (a copy of a live site) still went to the members.
        // The same for "Send Mail" of Joomla: every recipient was refused then, and given up after three days (giveUp()).
        if (!$config->sendEmails || !Factory::getApplication()->get('mailonline', 1)) {
            return Status::OK;
        }

        // The reason in the log of the task: the warning of the forum is shown in its debug mode only (and its text is not loaded
        // here), so the failure of the task (the mail to the Super Users, every run) did not say why.
        if (!$config->email) {
            KunenaError::warning(Text::_('COM_KUNENA_EMAIL_DISABLED'));
            $this->logTask(Text::_('PLG_TASK_SENDNOTIFICATIONSKUNENA_NO_EMAIL'), 'error');

            return Status::KNOCKOUT;
        }

        if (!MailHelper::isEmailAddress($config->email)) {
            KunenaError::warning(Text::_('COM_KUNENA_EMAIL_INVALID'));
            $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_EMAIL_INVALID', $config->email), 'error');

            return Status::KNOCKOUT;
        }

        KunenaForum::loadApi();

        $db             = Factory::getContainer()->get('DatabaseDriver');
        $batchSize      =  $config->emailBatchSize;
        $processedCount = 0;
        /** @var list<int> $failedIds The ids which failed in this run (filled in the loop). */
        $failedIds = [];
        $waiting   = 0;

        // Process the notifications by batch
        do {
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__kunena_notifications_mailsqueue'))
                ->where($db->quoteName('send') . ' = ' . $db->quote('0'))
                ->order($db->quoteName('id') . ' ASC')
                ->setLimit($batchSize);

            // Failed entries stay queued for a later run but are not retried within this run
            if ($failedIds !== []) {
                $query->where($db->quoteName('id') . ' NOT IN (' . implode(',', array_map(intval(...), $failedIds)) . ')');
            }

            $db->setQuery($query);

            try {
                $mailsToSend = $db->loadObjectList();
            } catch (ExecutionFailureException) {
                $mailsToSend = [];
            }

            // If no more notifications to process, we exit the loop
            if (empty($mailsToSend)) {
                break;
            }

            // Table to store the IDs of the notifications which are processed
            $processedIds = [];

            foreach ($mailsToSend as $mail) {
                $message = KunenaMessageHelper::get($mail->messageId);

                if (!$message->exists()) {
                    // Is it gone, or could it not be read now? The e-mail of a post which is there was marked as sent, and nobody got it. (An
                    // error of this query ends the run: the entry waits for the next one.)
                    $query = $db->createQuery()
                        ->select('COUNT(*)')
                        ->from($db->quoteName('#__kunena_messages', 'm'))
                        ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('t.mesid') . ' = ' . $db->quoteName('m.id'))
                        ->where($db->quoteName('m.id') . ' = ' . (int) $mail->messageId);

                    if ((int) $db->setQuery($query)->loadResult() > 0) {
                        $failedIds[] = (int) $mail->id;

                        continue;
                    }

                    // Message no longer exists: mark as processed so it doesn't loop forever
                    $processedIds[] = $mail->id;
                    continue;
                }

                $emailToList          = json_decode($mail->emailListJson);
                $sentusers            = json_decode($mail->sentusers);
                $pendingRecipients    = $emailToList;
                $unsaved              = 0;
                // The recipients who are still to be sent are saved, so a retry (after a failure, or a run which was stopped) does
                // not send the e-mail twice. Saved after every 50 e-mails and at the end of the notification: saved after each e-mail, the
                // list of a topic with many subscribers was written again for every recipient (2,000 recipients: 2,000 writes of up
                // to 240 KB, 12 s of a run of 31 s). A run which is stopped in between sends at most 49 e-mails again.
                $savePending          = function () use (&$pendingRecipients, &$unsaved, $db, $mail): void {
                    $updateQuery = $db->createQuery()
                        ->update($db->quoteName('#__kunena_notifications_mailsqueue'))
                        ->set(
                            $db->quoteName('emailListJson') . ' = '
                            . $db->quote(json_encode(array_values($pendingRecipients))),
                        )
                        ->where($db->quoteName('id') . ' = ' . (int) $mail->id);

                    $db->setQuery($updateQuery);
                    $db->execute();
                    $unsaved = 0;
                };
                $persistRecipientSent = function ($recipientIndex) use (&$pendingRecipients, &$unsaved, $savePending): void {
                    unset($pendingRecipients[$recipientIndex]);

                    if (++$unsaved >= self::PENDING_SAVE_INTERVAL) {
                        $savePending();
                    }
                };

                $stopped = false;

                try {
                    $sent = $message->sendNotificationNow(
                        $emailToList,
                        $mail->subject,
                        $mail->url,
                        $mail->once,
                        $sentusers,
                        $persistRecipientSent,
                    );
                } catch (Throwable $e) {
                    $sent    = false;
                    $stopped = true;
                    $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_SEND_EXCEPTION', (int) $mail->id, $e->getMessage()), 'error');
                }

                // The recipients who got the e-mail since the last save are not sent again: after a failure, and after a run which is
                // stopped before the end of the batch, where the notifications are marked as sent. (A sent one keeps no addresses.)
                if ($unsaved) {
                    $savePending();
                }

                if (!$sent && $message->waitsAgain()) {
                    // Its subscribers wait for the approval of the post: no failure.
                    $waiting++;
                } elseif (!$sent && !$stopped) {
                    if (self::giveUp($pendingRecipients)) {
                        $savePending();
                    }

                    $sent = $pendingRecipients === [];
                }

                if (!$sent) {
                    // Keep send = 0 so the remaining recipients are retried later
                    $failedIds[] = (int) $mail->id;
                    continue;
                }

                // Add the ID in the list of processed
                $processedIds[] = $mail->id;
            }

            // Mark the notifications as send
            if ($processedIds !== []) {
                $updateQuery = $db->createQuery()
                    ->update($db->quoteName('#__kunena_notifications_mailsqueue'))
                    ->set($db->quoteName('send') . ' = ' . $db->quote('1'))
                    // A sent one keeps no addresses: those of a post which was deleted before its e-mail stayed, also of members who are erased since.
                    ->set($db->quoteName('emailListJson') . ' = ' . $db->quote('[]'))
                    ->where($db->quoteName('id') . ' IN (' . implode(',', $processedIds) . ')');

                $db->setQuery($updateQuery);

                try {
                    $db->execute();
                    $processedCount += \count($processedIds);
                } catch (ExecutionFailureException $e) {
                    // If an error is thrown, the error is logged and we continue
                    $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_ERROR_UPDATING', $e->getMessage()));

                    // Left out of the next batches of this run, as the failed ones: they stayed "not sent", and the loop read the same rows
                    // again until the run was stopped (a batch which is not full does not end it).
                    $failedIds    = array_merge($failedIds, array_map(intval(...), $processedIds));
                    $processedIds = [];
                }
            }

            // If the batch is full, there may be more notifications left to process.
            // Exit now and let the task be resumed on the next run instead of looping forever.
            // A batch of which no mail could be sent (addresses which the server refuses) does not end the run: the next run began
            // with the same rows again, so the queue never went past them and the later notifications were never sent. The loop
            // goes on with the rows after them (this run leaves out the ones which failed).
            if (\count($mailsToSend) >= $batchSize && $processedIds !== []) {
                if ($processedCount > 0) {
                    $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_PROCESSED', $processedCount));
                }

                return Status::WILL_RESUME;
            }
        } while (true);

        // Log the number of notifications processed
        if ($processedCount > 0) {
            $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_PROCESSED', $processedCount));
        }

        // The failed ones stay in the queue for the next run: the task itself went on with the others.
        if (\count($failedIds) > $waiting) {
            $this->logTask(Text::_('PLG_TASK_SENDNOTIFICATIONSKUNENA_DELIVERY_FAILED'), 'warning');
        }

        return Status::OK;
    }

    /**
     * The recipients whose e-mail was refused get the time of the first refusal, and are taken off the list when it was refused for three days
     * (long enough for a mail server which is down in a weekend): an address which does not exist any more was tried again at every
     * run, for good, with an entry in the log of the forum each time.
     *
     * @param   array  $recipients  The recipients who are left.
     *
     * @return  boolean  The list was changed.
     *
     * @since   Kunena 8.0
     */
    private static function giveUp(array &$recipients): bool
    {
        $changed = false;

        foreach ($recipients as $index => $recipient) {
            if (empty($recipient->failed)) {
                $recipient->failed = time();
                $changed           = true;
            } elseif ((int) $recipient->failed < time() - self::RETRY_TIME) {
                unset($recipients[$index]);
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * Method to clean up pending (status = 0) attachments which never got attached to a message.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return integer  The routine exit code.
     *
     * @since  7.1.0
     * @throws Exception
     */
    protected function cleanPendingAttachments(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return Status::NO_RUN;
        }

        try {
            /** @var DatabaseDriver $db */
            $db    = $this->getDatabase();
            $query = $db->createQuery()
                ->select('id')
                ->from($db->quoteName('#__kunena_attachments'))
                ->where($db->quoteName('status') . ' = 0')
                // Never attached to a message; the oldest first.
                ->where($db->quoteName('mesid') . ' = 0')
                ->order($db->quoteName('id') . ' ASC')
                ->setLimit(50);

            // The uploads of the drafts wait for the post of the draft: a draft which was continued after a day had lost its files.
            $held = KunenaDraftHelper::getHeldAttachments();

            if ($held !== []) {
                $query->where($db->quoteName('id') . ' NOT IN (' . implode(',', $held) . ')');
            }

            $db->setQuery($query);
            $ids = $db->loadColumn();

            $countDeleted = 0;

            foreach ($ids ?? [] as $id) {
                $attachment = KunenaAttachmentHelper::get($id);

                // An upload of the last hours may belong to a message that is still being written: it stays.
                $path     = $attachment->getPath();
                $fileTime = $path && is_file($path) ? (int) filemtime($path) : null;

                if (!KunenaPendingAttachment::mayRemove($fileTime, time())) {
                    unset($attachment);

                    continue;
                }

                if ($attachment->delete()) {
                    $countDeleted++;
                }

                unset($attachment);
            }

            // The parts of the uploads which were never finished: in the temporary folder, without a row (they stayed for good).
            KunenaUpload::removeStaleTemp(KunenaPath::tmpdir() . '/uploads', time());

            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_CLEAN_PENDING_ATTACHMENTS_SUCCESS', $countDeleted));
        } catch (Exception $e) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_CLEAN_PENDING_ATTACHMENTS_ERROR', $e->getMessage()));

            return Status::KNOCKOUT;
        }

        return Status::OK;
    }

    /**
     * Method to publish the scheduled replies whose time has come.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return integer  The routine exit code.
     *
     * @since  8.0.0
     * @throws Exception
     */
    protected function publishScheduledReplies(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return Status::NO_RUN;
        }

        try {
            $result = KunenaMessageSchedule::publishDue(time());

            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_PUBLISHSCHEDULEDSUCCESS', $result['published'], $result['skipped']));
        } catch (Exception $e) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_PUBLISHSCHEDULEDERROR', $e->getMessage()));

            return Status::KNOCKOUT;
        }

        return Status::OK;
    }

    /**
     * Send the daily and weekly digests which are due: each user who chose one gets one e-mail with the new posts of his
     * subscriptions since his last digest.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return  integer  The routine exit code.
     *
     * @since   Kunena 8.0
     */
    protected function sendDigests(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return Status::NO_RUN;
        }

        try {
            $result = KunenaDigest::sendDue(time());

            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_SENDDIGESTSSUCCESS', $result['sent'], $result['users']));
        } catch (Exception $e) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_SENDDIGESTSERROR', $e->getMessage()));

            return Status::KNOCKOUT;
        }

        return Status::OK;
    }

    /**
     * Method to unsubscribe from categories the users inactive for a configured duration.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return integer  The routine exit code.
     *
     * @since  7.1.0
     * @throws Exception
     */
    protected function unsubscribeInactiveUsers(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return Status::NO_RUN;
        }

        $params = (object) $event->getArgument('params');
        $years  = (int) ($params->years ?? 1);

        if (!\in_array($years, [1, 2], \true)) {
            $years = 1;
        }

        try {
            /** @var DatabaseDriver $db */
            $db        = $this->getDatabase();
            $threshold = (new Date('now'))->modify('-' . $years . ' years')->toSql();

            $subQuery = $db->createQuery()
                ->select($db->quoteName('u.id'))
                ->from($db->quoteName('#__users', 'u'))
                ->where($db->quoteName('u.lastvisitDate') . ' IS NOT NULL')
                ->where($db->quoteName('u.lastvisitDate') . ' > ' . $db->quote('0000-00-00 00:00:00'))
                ->where($db->quoteName('u.lastvisitDate') . ' <= :threshold');

            $query = $db->createQuery()
                ->update($db->quoteName('#__kunena_user_categories'))
                ->set($db->quoteName('subscribed') . ' = 0')
                ->where($db->quoteName('subscribed') . ' = 1')
                ->where($db->quoteName('user_id') . ' IN (' . $subQuery . ')')
                ->bind(':threshold', $threshold);

            $db->setQuery($query);
            $db->execute();
            $count = $db->getAffectedRows();

            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_UNSUBSCRIBE_INACTIVE_SUCCESS', $count));
        } catch (Exception $e) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_UNSUBSCRIBE_INACTIVE_ERROR', $e->getMessage()));

            return Status::KNOCKOUT;
        }

        return Status::OK;
    }
}
