<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Email
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Email;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Kunena\Forum\Libraries\User\KunenaUser;

/**
 * The queue of the notifications, which the task of the forum sends (plugin Task - Kunena).
 *
 * @since   Kunena 8.0
 */
abstract class KunenaMailQueue
{
    /**
     * Take a user who is removed off the lists which wait: his name, his user name and his address stayed in them for as long as the queue
     * waits (the forum sends no e-mails, or the task is switched off). A list which is empty then is marked as sent by the task.
     *
     * @param   int  $userid  The user.
     *
     * @since   Kunena 8.0
     */
    public static function forget(int $userid): void
    {
        self::change($userid, static fn (object $entry): array => [
            'emailListJson' => array_values(array_filter($entry->recipients, static fn (object $recipient): bool => (int) ($recipient->id ?? 0) !== $userid)),
        ]);
    }

    /**
     * The notifications which wait for a user whose account is merged into another one go to the other one, once for each message. The merged
     * account is blocked: the task took it off the list, and the other one, which has its subscriptions now, was never told.
     *
     * @param   int         $from  The user who is merged.
     * @param   KunenaUser  $into  The user who stays.
     *
     * @since   Kunena 8.0
     */
    public static function merge(int $from, KunenaUser $into): void
    {
        $id = (int) $into->userid;

        self::change($from, static function (object $entry) use ($from, $into, $id): array {
            $merged = null;
            $list   = [];

            foreach ($entry->recipients as $recipient) {
                if (!\in_array((int) ($recipient->id ?? 0), [$from, $id], true)) {
                    $list[] = $recipient;

                    continue;
                }

                if ($merged === null) {
                    $merged = $recipient;
                    $list[] = $recipient;

                    continue;
                }

                // Both are on the list: what one of them is. A follower is who gets it as a follower only.
                foreach (['subscription', 'moderator', 'admin', 'categorySubscriber', 'approvedAuthor'] as $flag) {
                    if (!empty($recipient->{$flag})) {
                        $merged->{$flag} = $recipient->{$flag};
                    }
                }

                if (empty($recipient->follower)) {
                    unset($merged->follower);
                }
            }

            $merged->id       = $id;
            $merged->name     = (string) $into->name;
            $merged->username = (string) $into->username;
            $merged->email    = (string) $into->email;

            $told = array_map(static fn ($user): int => (int) $user === $from ? $id : (int) $user, (array) json_decode((string) $entry->sentusers, true));

            return ['emailListJson' => $list, 'sentusers' => array_values(array_unique($told))];
        });
    }

    /**
     * Change the notifications which wait and have a user on their list.
     *
     * @param   int       $userid  The user.
     * @param   callable  $change  Gets the entry with its recipients, gives the new lists by their column.
     *
     * @since   Kunena 8.0
     */
    private static function change(int $userid, callable $change): void
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__kunena_notifications_mailsqueue'))
            ->where($db->quoteName('send') . ' = 0')
            // The driver of the database gives the id as a number or as a text.
            ->where('(' . $db->quoteName('emailListJson') . ' LIKE ' . $db->quote('%"id":' . $userid . '%')
                . ' OR ' . $db->quoteName('emailListJson') . ' LIKE ' . $db->quote('%"id":"' . $userid . '"%') . ')');

        // One at a time: a list has all the subscribers of a topic.
        foreach ((array) $db->setQuery($query)->loadColumn() as $id) {
            $query = $db->createQuery()
                ->select($db->quoteName(['emailListJson', 'sentusers']))
                ->from($db->quoteName('#__kunena_notifications_mailsqueue'))
                ->where($db->quoteName('id') . ' = ' . (int) $id);
            $entry             = $db->setQuery($query)->loadObject();
            $entry->recipients = json_decode((string) $entry->emailListJson);

            // Another user, whose number begins with his.
            if (!\is_array($entry->recipients) || !\in_array($userid, array_map(intval(...), array_column($entry->recipients, 'id')), true)) {
                continue;
            }

            $query = $db->createQuery()
                ->update($db->quoteName('#__kunena_notifications_mailsqueue'))
                ->where($db->quoteName('id') . ' = ' . (int) $id);

            foreach ($change($entry) as $column => $list) {
                $query->set($db->quoteName($column) . ' = ' . $db->quote((string) json_encode($list)));
            }

            $db->setQuery($query)->execute();
        }
    }
}
