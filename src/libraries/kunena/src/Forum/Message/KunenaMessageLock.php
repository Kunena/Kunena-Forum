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
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use RuntimeException;

/**
 * One new message of a poster at a time: the flood protection and the check for the same text again read the saved messages, so requests
 * which were sent together all read the messages from before the first one was saved, and all were posted.
 *
 * @since   Kunena 8.0
 */
final class KunenaMessageLock
{
    /**
     * How long a message waits for the one before it, in seconds.
     *
     * @since   Kunena 8.0
     */
    private const int WAIT = 10;

    /**
     * Run the check and the save of a new message, when no other message of the poster is being saved.
     *
     * @param   DatabaseInterface  $db      The database.
     * @param   string             $poster  The poster: the id of the user, or the address of a guest. Empty: not known, there is no lock.
     * @param   callable           $save    The check and the save.
     * @param   bool               $must    False: when the one before it takes too long, the save is done without the lock (a message which
     *                                      is saved already still has to be counted).
     *
     * @return  mixed  What the save returns.
     *
     * @throws  Exception  429 when the message before it takes too long, and what the save throws.
     * @since   Kunena 8.0
     */
    public static function run(DatabaseInterface $db, string $poster, callable $save, bool $must = true): mixed
    {
        if ($poster === '') {
            return $save();
        }

        // The locks are those of the whole server: the name has the database and the prefix of the site. At most 64 characters.
        $name = $db->quote('kunena.' . md5(Factory::getApplication()->get('db') . '.' . $db->getPrefix() . '.' . $poster));

        try {
            $locked = $db->setQuery('SELECT GET_LOCK(' . $name . ', ' . self::WAIT . ')')->loadResult();
        } catch (RuntimeException) {
            // A server without these locks (some clusters): the message is saved as before.
            $locked = null;
        }

        if (!$must && (int) $locked === 0) {
            return $save();
        }

        if ($locked !== null && (int) $locked === 0) {
            throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_BUSY'), 429);
        }

        try {
            return $save();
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
     * Take the change of the state (hold) of a message or a topic, at once and in the database: of the same delete or approval which was sent
     * twice (a double click, two moderators) both had read the old state, and both changed the counts, the points and the mails.
     *
     * @param   DatabaseInterface  $db     The database.
     * @param   string             $table  #__kunena_messages or #__kunena_topics.
     * @param   int                $id     The message or the topic.
     * @param   int                $from   The state which was read.
     * @param   int                $to     The new state.
     *
     * @return  int  The state from which this request changed it; the new one when there was nothing to change any more.
     *
     * @since   Kunena 8.0
     */
    public static function takeHold(DatabaseInterface $db, string $table, int $id, int $from, int $to): int
    {
        while ($from !== $to) {
            $query = $db->createQuery()
                ->update($db->quoteName($table))
                ->set($db->quoteName('hold') . ' = ' . $to)
                ->where($db->quoteName('id') . ' = ' . $id)
                ->where($db->quoteName('hold') . ' = ' . $from);

            // With its time: a request which was stopped before the save left a post in the trash without one, and the task which empties
            // the trash deleted it for good at its next run.
            if ($table === '#__kunena_messages' && ($from >= KunenaForum::DELETED) !== ($to >= KunenaForum::DELETED)) {
                $query->set($db->quoteName('deleted_time') . ' = ' . ($to >= KunenaForum::DELETED ? time() : 0));
            }

            $db->setQuery($query)->execute();

            if ($db->getAffectedRows() > 0) {
                break;
            }

            // Another request was first: from the state which it left.
            $query = $db->createQuery()
                ->select($db->quoteName('hold'))
                ->from($db->quoteName($table))
                ->where($db->quoteName('id') . ' = ' . $id);
            $now  = $db->setQuery($query)->loadResult();
            $from = $now === null || (int) $now === $from ? $to : (int) $now;
        }

        return $from;
    }
}
