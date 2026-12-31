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
use Joomla\Database\DatabaseInterface;
use RuntimeException;

/**
 * A check and the save after it, for one request at a time: the flood protection, the check for the same text again and the one for a second
 * rating read the saved rows, so requests which were sent together all read them from before the first save, and all were stored.
 *
 * @since   Kunena 7.1.5
 */
final class KunenaMessageLock
{
    /**
     * How long a request waits for the one before it, in seconds.
     *
     * @since   Kunena 7.1.5
     */
    public const WAIT = 10;

    /**
     * Run the check and the save, when no other request does it for the same key.
     *
     * @param   DatabaseInterface  $db    The database.
     * @param   string             $key   Whose turn it is: the id of the user, the address of a guest. Empty: not known, there is no lock.
     * @param   callable           $save  The check and the save.
     * @param   string             $busy  The message for the user when the request before it takes too long.
     *
     * @return  mixed  What the save returns.
     *
     * @throws  Exception  429 when the request before it takes too long, and what the save throws.
     * @since   Kunena 7.1.5
     */
    public static function run(DatabaseInterface $db, string $key, callable $save, string $busy): mixed
    {
        if ($key === '') {
            return $save();
        }

        // The locks are those of the whole server: the name has the database and the prefix of the site. At most 64 characters.
        $name = $db->quote('kunena.' . md5(Factory::getApplication()->get('db') . '.' . $db->getPrefix() . '.' . $key));

        try {
            $locked = $db->setQuery('SELECT GET_LOCK(' . $name . ', ' . self::WAIT . ')')->loadResult();
        } catch (RuntimeException $e) {
            // A server without these locks (some clusters): saved as before.
            $locked = null;
        }

        if ($locked !== null && (int) $locked === 0) {
            throw new Exception($busy, 429);
        }

        try {
            return $save();
        } finally {
            if ($locked !== null) {
                try {
                    $db->setQuery('SELECT RELEASE_LOCK(' . $name . ')')->loadResult();
                } catch (RuntimeException $e) {
                    // It ends with the connection.
                }
            }
        }
    }
}
