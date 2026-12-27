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
     * @var     int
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
}
