<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Tables
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Tables;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;

/**
 * Kunena User Bans
 * Provides access to the #__kunena_users_banned table
 *
 * @since   Kunena 6.0
 */
class KunenaUserBans extends KunenaTable
{
    /**
     * @since   Kunena 6.0
     */
    public const int ANY = 0;

    /**
     * @since   Kunena 6.0
     */
    public const int ACTIVE = 1;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public $id = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public $userid = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $ip = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $blocked = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $expiration = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $created_by = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $created_time = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $reason_private = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $reason_public = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $modified_by = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $modified_time = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $comments = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $params = null;

    /**
     * @param   DatabaseDriver  $db  Database driver
     *
     * @since   Kunena 6.0
     */
    public function __construct(DatabaseDriver $db)
    {
        parent::__construct('#__kunena_users_banned', 'id', $db);
    }

    /**
     * @param   mixed  $data    data
     * @param   array  $ignore  ignore
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function bind($data, $ignore = [])
    {
        if (isset($data['comments'])) {
            $data['comments'] = !\is_string($data['comments']) ? json_encode($data['comments']) : $data['comments'];
        }

        if (isset($data['params'])) {
            $data['params'] = !\is_string($data['params']) ? json_encode($data['params']) : $data['params'];
        }

        // KunenaTable::load() returns what bind() returns: without the return, a found ban was loaded as not found.
        return parent::bind($data, $ignore);
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function check(): bool
    {
        if (!$this->ip) {
            $user = KunenaUserHelper::get($this->userid);

            if (!$user->exists()) {
                throw new RuntimeException(Text::sprintf('COM_KUNENA_LIB_TABLE_USERBANS_ERROR_USER_INVALID', (int) $user->userid));
            }
        }

        return true;
    }

    /**
     * @param   string   $ip    ip
     * @param   int      $mode  mode
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function loadByIP(string $ip, $mode = self::ACTIVE): bool
    {
        // Reset the table.
        $k        = $this->_tbl_key;
        $this->$k = 0;
        $this->reset();

        // Check for a valid id to load.
        if ($ip === '') {
            return false;
        }

        $now      = new Date();
        $nullDate = $this->getDatabase()->getNullDate() ? $this->getDatabase()->quote($this->getDatabase()->getNullDate()) : 'NULL';

        // Load the user data.

        if ($mode == self::ACTIVE) {
            $where = 'AND (expiration = ' . $nullDate . ' OR expiration > ' . $this->getDatabase()->quote($now->toSql()) . ')';
        } else {
            $where = '';
        }

        $query = $this->getDatabase()->createQuery();
        $query->select('*')
            ->from($this->getDatabase()->quoteName($this->_tbl))
            ->where($this->getDatabase()->quoteName('ip') . ' = ' . $this->getDatabase()->quote($ip) . ' ' . $where)
            ->order($this->getDatabase()->quoteName('id') . ' DESC');
        $query->setLimit(1);
        $this->getDatabase()->setQuery($query);

        try {
            $data = $this->getDatabase()->loadAssoc();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        if (empty($data)) {
            $this->ip = $ip;

            return false;
        }

        // Bind the data to the table.
        $this->bind($data);

        return true;
    }

    /**
     * @param   integer  $userid  userid
     * @param   int      $mode    mode
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function loadByUserid(int $userid, $mode = self::ACTIVE): bool
    {
        // Reset the table.
        $k        = $this->_tbl_key;
        $this->$k = 0;
        $this->reset();

        // Check for a valid id to load.
        if ($userid === null || \intval($userid) < 1) {
            return false;
        }

        $now      = new Date();
        $nullDate = $this->getDatabase()->getNullDate() ? $this->getDatabase()->quote($this->getDatabase()->getNullDate()) : 'NULL';

        // Load the user data.
        if ($mode == self::ACTIVE) {
            $where = ' AND (expiration = ' . $nullDate . ' OR expiration > ' . $this->getDatabase()->quote($now->toSql()) . ')';
        } else {
            $where = '';
        }

        $query = $this->getDatabase()->createQuery();
        $query->select('*')
            ->from($this->getDatabase()->quoteName($this->_tbl))
            ->where($this->getDatabase()->quoteName('userid') . ' = ' . $this->getDatabase()->quote($userid) . ' ' . $where)
            ->order($this->getDatabase()->quoteName('id') . ' DESC');
        $query->setLimit(1);
        $this->getDatabase()->setQuery($query);

        try {
            $data = $this->getDatabase()->loadAssoc();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        if (empty($data)) {
            $this->userid = $userid;

            return false;
        }

        // Bind the data to the table.
        $this->bind($data);

        return true;
    }
}
