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
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\User\KunenaBan;

/**
 * A task plugin.
 * {@see ExecuteTaskEvent}.
 *
 * @since 7.0.0
 */
final class Kunena extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;
    use TaskPluginTrait;

    /**
     * The e-mails of a queued notification after which the recipients who are still to be sent are saved.
     *
     * @since  Kunena 7.1.3
     */
    private const PENDING_SAVE_INTERVAL = 50;

    /**
     * @var string[]
     */
    private const TASKS_MAP = [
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
            'method'          => 'sendNotifications',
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
            'onExecuteTask'        => 'standardRoutineHandler',
            'onContentPrepareForm' => 'enhanceTaskItemForm',
        ];
    }

    /**
     * Method to remove expired bans.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @since  7.0.0
     * @throws \Exception
     */
    private function removeExpiredBans(ExecuteTaskEvent $event): int
    {
        if (!\array_key_exists($event->getRoutineId(), self::TASKS_MAP)) {
            return Status::NO_TASK;
        }

        try {
            /** @var DatabaseDriver */
            $db = $this->getDatabase();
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

            foreach ($expiredBans as $ban) {
                // Another ban of the user which has not ended stays: an old ban which the task had not handled yet lifted the newer one.
                $query = $db->createQuery()
                    ->select($db->quoteName(['id', 'blocked', 'params']))
                    ->from($db->quoteName('#__kunena_users_banned'))
                    ->where($db->quoteName('userid') . ' = ' . (int) $ban->userid)
                    ->where($db->quoteName('id') . ' != ' . (int) $ban->id)
                    ->where($db->quoteName('expiration') . ' > ' . $db->quote($now->toSql()));
                $active   = $db->setQuery($query)->loadObjectList() ?: [];
                $blocking = array_filter($active, static fn ($other): bool => (int) $other->blocked === 1);

                // The other ban found the account blocked by this one: from now on it is the one which blocks it (and unblocks it at its end).
                foreach (KunenaBan::forumBlocked($ban->params ?? null) ? $blocking : [] as $other) {
                    $params = json_decode((string) $other->params, true);
                    $params = json_encode(['blockedByForum' => 1] + (\is_array($params) ? $params : []));
                    $db->setQuery(
                        $db->createQuery()
                            ->update($db->quoteName('#__kunena_users_banned'))
                            ->set($db->quoteName('params') . ' = ' . $db->quote($params))
                            ->where($db->quoteName('id') . ' = ' . (int) $other->id)
                    )->execute();
                }

                if (!$blocking) {
                    // Unblock user in Joomla
                    $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($ban->userid);
                    // Not an account which was blocked by an administrator before the ban.
                    if ($user && $user->block && KunenaBan::forumBlocked($ban->params ?? null)) {
                        $user->block = 0;
                        $user->save();
                    }
                }

                if (!$active) {
                    // Update Kunena user profile
                    $profile = KunenaFactory::getUser($ban->userid);
                    $profile->banned = \null;
                    $profile->save(\true);
                }

                // Mark the expired ban as handled without requiring moderator permissions.
                $banId     = (int) $ban->id;
                $handledAt = $now->toSql();
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__kunena_users_banned'))
                        ->set($db->quoteName('modified_time') . ' = :handled')
                        ->where($db->quoteName('id') . ' = :id')
                        ->bind(':handled', $handledAt)
                        ->bind(':id', $banId, ParameterType::INTEGER)
                )->execute();
            }

            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_REMOVE_EXPIRED_BANS_SUCCESS', $countExpiredbans));
        } catch (\Exception $e) {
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
     * @since  7.0.0
     * @throws \Exception
     */
    private function purgeTrash(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return Status::NO_RUN;
        }

        $params      = $event->getArgument('params');
        $params = (object) $params; 
        // Define $age to default value else if empty
        $age    = $params->age ?? 31;
        $app         = Factory::getApplication();
        $trashsModel = new TrashsModel();

        $app->input->set('layout', 'messages');
        $messages  = $trashsModel->getItems();
        $cid       = [];

        if (!empty($messages)) {
            $cid    = \array_column($messages, 'id');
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
     * @throws \Exception
     */
    private function sendNotifications(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
            ) {
                return Status::NO_RUN;
            }
        
        $config = KunenaFactory::getConfig();
        
        if (!$config->email) {
            KunenaError::warning(Text::_('COM_KUNENA_EMAIL_DISABLED'));
            
            return Status::KNOCKOUT;
        } elseif (!MailHelper::isEmailAddress($config->email)) {
            KunenaError::warning(Text::_('COM_KUNENA_EMAIL_INVALID'));
            
            return Status::KNOCKOUT;
        }
        
        KunenaForum::loadApi();
        
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $batchSize =  $config->emailBatchSize;
        $processedCount = 0;
        $failedIds = [];
        
        // Process the notifications by batch
        do {
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__kunena_notifications_mailsqueue'))
                ->where($db->quoteName('send') . ' = ' . $db->quote('0'))
                ->order($db->quoteName('id') . ' ASC')
                ->setLimit($batchSize);

            // Failed entries stay queued for a later run but are not retried within this run
            if (!empty($failedIds)) {
                $query->where($db->quoteName('id') . ' NOT IN (' . implode(',', array_map('intval', $failedIds)) . ')');
            }
            
            $db->setQuery($query);
            
            try {
                $mailsToSend = $db->loadObjectList();
            } catch (ExecutionFailureException $e) {
                $mailsToSend = [];
            }
            
            // If no more notifications to process, we exit the loop
            if (empty($mailsToSend)) {
                break;
            }
            
            // Table to store the IDs of the notifications which are processed
            $processedIds = [];
            
            foreach($mailsToSend as $mail) {
                $message = KunenaMessageHelper::get($mail->messageId);
                
                if (!$message || !$message->exists()) {
                    // Message no longer exists: mark as processed so it doesn't loop forever
                    $processedIds[] = $mail->id;
                    continue;
                }
                
                $emailToList = json_decode($mail->emailListJson);
                $sentusers = json_decode($mail->sentusers);
                $pendingRecipients = $emailToList;
                $unsaved = 0;
                // The recipients who are still to be sent are saved, so a retry (after a failure, or a run which was stopped) does
                // not send the e-mail twice. Saved after every 50 e-mails and at the end of the notification: saved after each
                // e-mail, the list of a topic with many subscribers was written again for every recipient. A run which is stopped in
                // between sends at most 49 e-mails again.
                $savePending = function () use (&$pendingRecipients, &$unsaved, $db, $mail): void {
                    $updateQuery = $db->createQuery()
                        ->update($db->quoteName('#__kunena_notifications_mailsqueue'))
                        ->set(
                            $db->quoteName('emailListJson') . ' = '
                            . $db->quote(json_encode(array_values($pendingRecipients)))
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

                try {
                    $sent = $message->sendNotificationNow(
                        $emailToList,
                        $mail->subject,
                        $mail->url,
                        $mail->once,
                        $sentusers,
                        $persistRecipientSent
                    );
                } catch (\Throwable $e) {
                    $sent = false;
                    $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_SEND_EXCEPTION', (int) $mail->id, $e->getMessage()), 'error');
                }

                // The recipients who got the e-mail since the last save are not sent again: after a failure, and after a run which is
                // stopped before the end of the batch, where the notifications are marked as sent. (A sent one keeps no addresses.)
                if ($unsaved) {
                    $savePending();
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
            if (!empty($processedIds)) {
                $updateQuery = $db->createQuery()
                    ->update($db->quoteName('#__kunena_notifications_mailsqueue'))
                    ->set($db->quoteName('send') . ' = ' . $db->quote('1'))
                    ->where($db->quoteName('id') . ' IN (' . implode(',', $processedIds) . ')');
                
                $db->setQuery($updateQuery);
                
                try {
                    $db->execute();
                    $processedCount += count($processedIds);
                } catch (ExecutionFailureException $e) {
                    // If an error is throwed, teh error is logged and we continue
                    $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_ERROR_UPDATING', $e->getMessage()));

                    // Left out of the next batches of this run, as the failed ones: they stayed "not sent", and the loop read the same
                    // rows again until the run was stopped (a batch which is not full does not end it).
                    $failedIds    = array_merge($failedIds, array_map('intval', $processedIds));
                    $processedIds = [];
                }
            }

            // If the batch is full, there may be more notifications left to process.
            // Exit now and let the task be resumed on the next run instead of looping forever.
            // A batch of which no mail could be sent (addresses which the server refuses) does not end the run: the next run began
            // with the same rows again, so the queue never went past them and the later notifications were never sent. The loop
            // goes on with the rows after them (this run leaves out the ones which failed).
            if (\count($mailsToSend) >= $batchSize && !empty($processedIds)) {
                if ($processedCount > 0) {
                    $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_PROCESSED', $processedCount));
                }

                return Status::WILL_RESUME;
            }
            
        } while (!empty($mailsToSend));
        
        // Log the number of notifications processed
        if ($processedCount > 0) {
            $this->logTask(Text::sprintf('PLG_TASK_SENDNOTIFICATIONSKUNENA_PROCESSED', $processedCount));
        }
        
        if (!empty($failedIds)) {
            // Failures stay queued; returning OK avoids KNOCKOUT failure counting disabling the task
            $this->logTask(Text::_('PLG_TASK_SENDNOTIFICATIONSKUNENA_DELIVERY_FAILED'), 'warning');
        }

        return Status::OK;
    }

    /**
     * Method to clean up pending (status = 0) attachments which never got attached to a message.
     *
     * @param   ExecuteTaskEvent  $event  The `onExecuteTask` event.
     *
     * @return integer  The routine exit code.
     *
     * @since  7.1.0
     * @throws \Exception
     */
    private function cleanPendingAttachments(ExecuteTaskEvent $event): int
    {
        if (
            !ComponentHelper::isEnabled('com_kunena')
            || !KunenaForum::isCompatible('7.1')
            || !KunenaForum::installed()
        ) {
            return Status::NO_RUN;
        }

        try {
            /** @var DatabaseDriver */
            $db    = $this->getDatabase();
            $query = $db->createQuery()
                ->select('id')
                ->from($db->quoteName('#__kunena_attachments'))
                ->where($db->quoteName('status') . ' = 0')
                // Never attached to a message; the oldest first.
                ->where($db->quoteName('mesid') . ' = 0')
                ->order($db->quoteName('id') . ' ASC')
                ->setLimit(50);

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

            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_CLEAN_PENDING_ATTACHMENTS_SUCCESS', $countDeleted));
        } catch (\Exception $e) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_CLEAN_PENDING_ATTACHMENTS_ERROR', $e->getMessage()));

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
     * @throws \Exception
     */
    private function unsubscribeInactiveUsers(ExecuteTaskEvent $event): int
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
            /** @var DatabaseDriver */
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
        } catch (\Exception $e) {
            $this->logTask(Text::sprintf('PLG_TASK_KUNENA_UNSUBSCRIBE_INACTIVE_ERROR', $e->getMessage()));

            return Status::KNOCKOUT;
        }

        return Status::OK;
    }
}
