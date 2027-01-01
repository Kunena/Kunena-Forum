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

use Exception;
use InvalidArgumentException;
use Joomla\CMS\Event\AbstractEvent;
use Joomla\CMS\Table\Table;
use Kunena\Forum\Libraries\Exception\KunenaException;
use RuntimeException;
use UnexpectedValueException;

\defined('_JEXEC') or die();

/**
 * @since   Kunena 6.0
 */
abstract class KunenaTable extends Table
{
    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $_exists = false;

    /**
     * The columns of the row: the public properties, without the internal ones (their names start with "_"), as the method of
     * Joomla's LegacyPropertyManagementTrait gives them (deprecated since Joomla 4.3, removed in 7.0, without a replacement).
     *
     * @param   boolean  $public  Only the public properties (false: all of them).
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public function getProperties($public = true)
    {
        if (!$public) {
            return get_object_vars($this);
        }

        // get_object_vars() from outside of the object gives its public properties only.
        $vars = (static fn (object $object): array => get_object_vars($object))->bindTo(null, null)($this);

        return array_filter($vars, static fn ($key): bool => !str_starts_with((string) $key, '_'), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param   array|integer|null  $pk  pk
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delete($pk = null): bool
    {
        $tbl_keys = $this->_tbl_keys;

        if (\is_null($pk)) {
            $pk = [];

            foreach ($tbl_keys as $key) {
                $pk[$key] = $this->{$key};
            }
        } elseif (!\is_array($pk)) {
            $key = reset($tbl_keys);
            $pk  = [$key => $pk];
        }

        foreach ($tbl_keys as $key) {
            $pk[$key] ??= $this->{$key};

            if ($pk[$key] === null) {
                throw new UnexpectedValueException('Null primary key not allowed.');
            }

            $this->{$key} = $pk[$key];
        }

        // Check for a database error.
        try {
            $this->getDatabase()->transactionStart(true);

            // Delete the row by primary key.
            $query = $this->getDatabase()->createQuery()
                ->delete($this->getDatabase()->quoteName($this->_tbl));

            foreach ($pk as $key => $value) {
                $query->where("{$this->getDatabase()->quoteName($key)} = {$this->getDatabase()->quote($value)}");
            }

            $this->getDatabase()->setQuery($query);

            $this->getDatabase()->execute();

            $this->getDatabase()->transactionCommit(true);
        } catch (Exception $e) {
            // Catch any database errors.
            $this->undo();

            throw new KunenaException($e->getMessage(), previous: $e);
        }

        return true;
    }

    /**
     * @param   bool|null  $exists  Set whether the row exists (null: only read it).
     *
     * @since   Kunena 6.0
     */
    public function exists($exists = null): bool
    {
        $return = $this->_exists;

        if ($exists !== null) {
            $this->_exists = $exists;
        }

        return $return;
    }

    /**
     * Undo the change of this table: a part of a larger transaction (KunenaTransaction) only to its own start. After a deadlock the server has undone everything, and
     * that start is gone: the error which is told is the deadlock.
     *
     * @since   Kunena 8.0
     */
    private function undo(): void
    {
        try {
            $this->getDatabase()->transactionRollback(true);
        } catch (Exception) {
            // Undone already.
        }
    }

    /**
     * Inserts a row into a table based on an object's properties.
     *
     * @return  boolean  True on success.
     *
     * @throws  RuntimeException
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function insertObject(): bool
    {
        $fields = [];
        $values = [];

        $tbl_keys = $this->_tbl_keys;

        // Iterate over the object variables to build the query fields and values.
        foreach (get_object_vars($this) as $k => $v) {
            // Only process non-null scalars.
            if (\is_array($v) || \is_object($v) || $v === null) {
                continue;
            }

            // Ignore any internal fields.
            if ($k[0] == '_') {
                continue;
            }

            // Prepare and sanitize the fields and values for the database query.
            $fields[] = $this->getDatabase()->quoteName($k);
            $values[] = $this->getDatabase()->quote($v);
        }

        try {
            $this->getDatabase()->transactionStart(true);

            // Create the base insert statement.
            $query = $this->getDatabase()->createQuery()
                ->insert($this->getDatabase()->quoteName($this->_tbl))
                ->columns($fields)
                ->values(implode(',', $values));

            // Set the query and execute the insert.
            $this->getDatabase()->setQuery($query);

            if (!$this->getDatabase()->execute()) {
                return false;
            }

            // Update the primary key if it exists.
            $id = $this->getDatabase()->insertid();

            $this->getDatabase()->transactionCommit(true);
        } catch (Exception $e) {
            // Catch any database errors.
            $this->undo();

            throw new KunenaException($e->getMessage(), previous: $e);
        }

        if (\count($tbl_keys) === 1 && $id) {
            $key          = reset($tbl_keys);
            $this->{$key} = $id;
        }

        return true;
    }

    /**
     * @param   array|integer|null  $keys   keys
     * @param   bool                $reset  reset
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function load($keys = null, $reset = true)
    {
        // Pre-processing by observers
        $event = AbstractEvent::create(
            'onTableBeforeLoad',
            [
                'subject' => $this,
                'keys'    => $keys,
                'reset'   => $reset,
            ],
        );
        $this->getDispatcher()->dispatch('onTableBeforeLoad', $event);

        if (empty($keys)) {
            $empty = true;
            $keys  = [];

            // If empty, use the value of the current key
            foreach ($this->_tbl_keys as $key) {
                $empty      = $empty && empty($this->{$key});
                $keys[$key] = $this->{$key};
            }

            // If empty primary key there is no need to load anything
            if ($empty) {
                return true;
            }
        } elseif (!\is_array($keys)) {
            // Load by primary key.
            $keyCount = \count($this->_tbl_keys);

            if ($keyCount) {
                if ($keyCount > 1) {
                    throw new InvalidArgumentException('Table has multiple primary keys specified, only one primary key value provided.');
                }

                $keys = [$this->getKeyName() => $keys];
            } else {
                throw new RuntimeException('No table keys defined.');
            }
        }

        if ($reset) {
            $this->reset();
        }

        // Initialise the query.
        $query  = $this->getDatabase()->createQuery()
            ->select('*')
            ->from($this->_tbl);
        $fields = array_keys($this->getProperties());

        foreach ($keys as $field => $value) {
            // Check that $field is in the table.
            if (!\in_array($field, $fields)) {
                throw new UnexpectedValueException(\sprintf('Missing field in database: %s &#160; %s.', static::class, $field));
            }

            // Add the search tuple to the query.
            $query->where($this->getDatabase()->quoteName($field) . ' = ' . $this->getDatabase()->quote($value));
        }

        $this->getDatabase()->setQuery($query);

        $row = $this->getDatabase()->loadAssoc();

        // Check that we have a result.
        if (empty($row)) {
            $result = false;
        } else {
            // Bind the object with the row and return.
            $result = $this->bind($row);
        }

        // Post-processing by observers
        $event = AbstractEvent::create(
            'onTableAfterLoad',
            [
                'subject' => $this,
                'result'  => &$result,
                'row'     => $row,
            ],
        );
        $this->getDispatcher()->dispatch('onTableAfterLoad', $event);

        return $result;
    }

    /**
     * @param   bool  $updateNulls  update
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function store($updateNulls = false): bool
    {
        if ($this->exists()) {
            try {
                $result = $this->updateObject($updateNulls);
            } catch (Exception $e) {
                throw new KunenaException($e->getMessage(), previous: $e);
            }
        } else {
            try {
                $result = $this->insertObject();
            } catch (Exception $e) {
                throw new KunenaException($e->getMessage(), previous: $e);
            }
        }

        if (!$result) {
            return false;
        }

        $this->_exists = true;

        return true;
    }

    /**
     * The columns which the next update of the row does not write.
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected array $_leftOut = [];

    /**
     * Leave columns out of the update of the row: what another request saved in them stays.
     *
     * @param   string[]  $columns  The names of the columns.
     *
     * @since   Kunena 8.0
     */
    public function leaveOut(array $columns): void
    {
        $this->_leftOut = $columns;
    }

    /**
     * Updates a row in a table based on an object's properties.
     *
     * @param   boolean  $nulls  True to update null fields or false to ignore them.
     *
     * @return  boolean  True on success.
     *
     * @throws  RuntimeException
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function updateObject($nulls = false): bool
    {
        $fields = [];
        $where  = [];

        $tbl_keys = $this->_tbl_keys;

        // Create the base update statement.
        $statement = 'UPDATE ' . $this->getDatabase()->quoteName($this->_tbl) . ' SET %s WHERE %s';

        // Iterate over the object variables to build the query fields/value pairs.
        foreach (get_object_vars($this) as $k => $v) {
            // Only process scalars that are not internal fields.
            if (\is_array($v) || \is_object($v) || $k[0] == '_' || \in_array($k, $this->_leftOut, true)) {
                continue;
            }

            // Set the primary key to the WHERE clause instead of a field to update.
            if (\in_array($k, $tbl_keys)) {
                $where[] = $this->getDatabase()->quoteName($k) . '=' . $this->getDatabase()->quote($v);
                continue;
            }

            // Prepare and sanitize the fields and values for the database query.
            if ($v === null) {
                // If the value is null and we want to update nulls then set it.
                if ($nulls) {
                    $val = 'NULL';
                } else {
                    // If the value is null and we do not want to update nulls then ignore this field.
                    continue;
                }
            } else {
                // The field is not null so we prep it for update.
                $val = $this->getDatabase()->quote($v);
            }

            // Add the field to be updated.
            $fields[] = $this->getDatabase()->quoteName($k) . '=' . $val;
        }

        // We don't have any fields to update.
        if ($fields === []) {
            return true;
        }

        try {
            $this->getDatabase()->transactionStart(true);

            // Set the query and execute the update.
            $this->getDatabase()->setQuery(\sprintf($statement, implode(",", $fields), implode(' AND ', $where)));

            $this->getDatabase()->execute();

            $this->getDatabase()->transactionCommit(true);
        } catch (Exception $e) {
            // Catch any database errors.
            $this->undo();

            throw new KunenaException($e->getMessage(), previous: $e);
        }

        return true;
    }
}
