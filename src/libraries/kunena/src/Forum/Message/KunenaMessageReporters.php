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

use Exception;
use Joomla\CMS\Factory;

/**
 * Who reported the messages: the plugin Kunena - Reports keeps a list of user ids with each reported message (its own table).
 *
 * @since   Kunena 8.0
 */
abstract class KunenaMessageReporters
{
    /**
     * The messages which a user reported.
     *
     * @param   int  $userid  The user.
     *
     * @return  array  message id => the ids of all its reporters. Empty without the plugin.
     *
     * @since   Kunena 8.0
     */
    public static function reportedBy(int $userid): array
    {
        if ($userid < 1) {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['message_id', 'reporters']))
            ->from($db->quoteName('#__kunena_reports'))
            ->where($db->quoteName('reporters') . ' LIKE ' . $db->quote('%' . $userid . '%'))
            ->order($db->quoteName('message_id'));

        try {
            $rows = (array) $db->setQuery($query)->loadObjectList();
        } catch (Exception) {
            // The plugin is not installed: there is no table.
            return [];
        }

        $reported = [];

        foreach ($rows as $row) {
            $ids = array_map('intval', (array) json_decode((string) $row->reporters, true));

            // The search in the text finds 142 for 42 too.
            if (\in_array($userid, $ids, true)) {
                $reported[(int) $row->message_id] = $ids;
            }
        }

        return $reported;
    }

    /**
     * Take the id of a user who is removed out of the reports. His place stays, as a number below zero which names nobody: a post is
     * held at a number of reporters, which are counted from the list (a number of its own for each, equal ones would count once).
     *
     * @param   int  $userid  The user.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function forget(int $userid): void
    {
        foreach (self::reportedBy($userid) as $id => $reporters) {
            $nobody    = min(0, ...$reporters) - 1;
            $reporters = array_map(static fn (int $reporter): int => $reporter === $userid ? $nobody : $reporter, $reporters);
            self::save($id, $reporters);
        }
    }

    /**
     * The reports of a user whose account is merged into another one are those of the other one, once for each message.
     *
     * @param   int  $from  The user who is merged.
     * @param   int  $into  The user who stays.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function merge(int $from, int $into): void
    {
        foreach (self::reportedBy($from) as $id => $reporters) {
            self::save($id, array_values(array_unique(array_map(static fn (int $reporter): int => $reporter === $from ? $into : $reporter, $reporters))));
        }
    }

    /**
     * Save the reporters of a message.
     *
     * @param   int    $id         The message.
     * @param   int[]  $reporters  The ids of the users.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    private static function save(int $id, array $reporters): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_reports'))
            ->set($db->quoteName('reporters') . ' = ' . $db->quote(json_encode($reporters)))
            ->where($db->quoteName('message_id') . ' = ' . $id);
        $db->setQuery($query)->execute();
    }
}
