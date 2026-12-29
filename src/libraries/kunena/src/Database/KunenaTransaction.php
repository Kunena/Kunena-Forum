<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Database
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Database;

\defined('_JEXEC') or die();

use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * Changes of the database which belong together: all of them are stored, or none.
 *
 * Inside, an error of the database is never only shown (KunenaError::displayDatabaseError() throws it): after a deadlock the server has
 * undone everything, and what the code did next was stored on its own.
 *
 * @since   Kunena 8.0
 */
final class KunenaTransaction
{
    /**
     * What waits for the end of the transaction, null when there is none.
     *
     * @var     callable[]|null
     * @since   Kunena 8.0
     */
    private static ?array $after = null;

    /**
     * Run the changes in one transaction. Inside another one they are a part of it.
     *
     * @param   DatabaseInterface  $db       The database.
     * @param   callable           $changes  The changes. They are undone when it throws, and when it returns false.
     *
     * @return  mixed  What the changes return.
     *
     * @throws  Throwable  What the changes throw.
     * @since   Kunena 8.0
     */
    public static function run(DatabaseInterface $db, callable $changes): mixed
    {
        if (self::isOpen()) {
            return $changes();
        }

        self::$after = [];

        try {
            $db->transactionStart();
            $result = $changes();

            if ($result === false) {
                $db->transactionRollback();
            } else {
                $db->transactionCommit();
            }
        } catch (Throwable $e) {
            self::$after = null;

            try {
                $db->transactionRollback();
            } catch (Throwable) {
                // The connection is gone: the server undoes the changes.
            }

            throw $e;
        }

        $after       = $result === false ? [] : self::$after;
        self::$after = null;

        // The changes are stored: what fails now does not undo them.
        foreach ($after as $callback) {
            try {
                $callback();
            } catch (Throwable $e) {
                Log::add('After a transaction: ' . $e->getMessage(), Log::ERROR, 'kunena');
            }
        }

        return $result;
    }

    /**
     * Is a transaction running?
     *
     * @since   Kunena 8.0
     */
    public static function isOpen(): bool
    {
        return self::$after !== null;
    }

    /**
     * Run something when the changes are stored, or now when there is no transaction: the plugins (the index of Smart Search empties tables with
     * TRUNCATE, which stores the first half of the changes) and the caches (another request would fill them with the old data again).
     *
     * @param   callable  $callback  What to run.
     *
     * @since   Kunena 8.0
     */
    public static function after(callable $callback): void
    {
        if (self::isOpen()) {
            self::$after[] = $callback;

            return;
        }

        $callback();
    }
}
