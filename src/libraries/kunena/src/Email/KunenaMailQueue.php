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
                ->select($db->quoteName('emailListJson'))
                ->from($db->quoteName('#__kunena_notifications_mailsqueue'))
                ->where($db->quoteName('id') . ' = ' . (int) $id);
            $list = json_decode((string) $db->setQuery($query)->loadResult());

            if (!\is_array($list)) {
                continue;
            }

            $others = array_values(array_filter($list, static fn (object $recipient): bool => (int) ($recipient->id ?? 0) !== $userid));

            if (\count($others) === \count($list)) {
                continue;
            }

            $query = $db->createQuery()
                ->update($db->quoteName('#__kunena_notifications_mailsqueue'))
                ->set($db->quoteName('emailListJson') . ' = ' . $db->quote((string) json_encode($others)))
                ->where($db->quoteName('id') . ' = ' . (int) $id);
            $db->setQuery($query)->execute();
        }
    }
}
