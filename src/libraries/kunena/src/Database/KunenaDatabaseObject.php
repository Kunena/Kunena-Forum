<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Object
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Database;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Event\KunenaAfterDeleteEvent;
use Kunena\Forum\Libraries\Event\KunenaAfterSaveEvent;
use Kunena\Forum\Libraries\Event\KunenaBeforeDeleteEvent;
use Kunena\Forum\Libraries\Event\KunenaBeforeSaveEvent;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Tables\KunenaTable;
use Throwable;

/**
 * @since   Kunena 6.0
 */
abstract class KunenaDatabaseObject
{
    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public $id;

    /**
     * @var     null|string
     * @since   Kunena 6.0
     */
    protected mixed $_name = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    protected mixed $_table = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $_exists = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $_saving = false;

    /**
     * The columns as they were loaded or saved last. A save writes the ones which this request changed.
     *
     * @since   Kunena 8.0
     */
    protected array $_row = [];

    /**
     * Class constructor, overridden in descendant classes.
     *
     * @param   mixed  $properties  Associative array to set the initial properties of the object.
     *                              If not provided, default values will be used.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     *
     * @internal
     */
    public function __construct($properties = null)
    {
        if (!$this->_name) {
            $this->_name = static::class;
        }

        // Load properties from database.
        if (!empty($this->id)) {
            $this->_exists = true;
            $this->rememberRow();
        } elseif ($properties !== null) {
            // Bind properties provided as parameters.
            $this->bind($properties);
        } else {
            // Initialize new object.
            $this->load();
        }

        $this->bind($properties);
    }

    /**
     * Method to bind an associative array to the instance.
     *
     * This method optionally takes an array of properties to ignore or allow when binding.
     *
     * @param   array|null  $src      An associative array or object to bind to the Joomla\CMS\Table\Table instance.
     * @param   array|null  $fields   An optional array list of properties to ignore / include only while binding.
     * @param   boolean     $include  True to include only listed fields, false to ignore listed fields.
     *
     * @return  boolean  True on success.
     *
     * @since   Kunena 6.0
     */
    public function bind(?array $src = null, ?array $fields = null, $include = false): bool
    {
        if (empty($src)) {
            return false;
        }

        if (!empty($fields)) {
            $src = $include ? array_intersect_key($src, array_flip($fields)) : array_diff_key($src, array_flip($fields));
        }

        // Only the properties of the object are bound: a field of a form which is no property (a token, a button, a name which a request
        // invents) is not a new property of the object, and the internal ones (their names start with _) are not for a request.
        $src = array_filter(
            $src,
            fn ($key): bool => \is_string($key) && $key !== '' && $key[0] !== '_' && property_exists($this, $key),
            ARRAY_FILTER_USE_KEY
        );

        $this->setProperties($src);

        return true;
    }

    /**
     * Method to perform sanity checks on the instance properties to ensure
     * they are safe to store in the database.
     *
     * Child classes should override this method to make sure the data they are storing in
     * the database is safe and as expected before storage.
     *
     * @return  boolean  True if the instance is sane and able to be stored in the database.
     *
     * @since   Kunena 6.0
     */
    public function check(): bool
    {
        return true;
    }

    /**
     * Method to delete the object from the database.
     *
     * @return    boolean    True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delete(): bool
    {
        // An object which is not in the database is not deleted, and that is no failure: the callers show an error for false, and
        // a second delete of the same object (a double click, two moderators at once) would show one for nothing.
        if (!$this->exists()) {
            return true;
        }

        // Initialize table object.
        $table = $this->getTable();
        $table->bind($this->getTableProperties());
        $table->exists($this->_exists);

        // Include the Kunena plugins for the on save events.
        PluginHelper::importPlugin('kunena');

        try {
            // Trigger the onKunenaBeforeDelete event.
            $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
            $dispatcher->dispatch('onKunenaBeforeDelete', new KunenaBeforeDeleteEvent('onKunenaBeforeDelete', ['com_kunena.' . $this->_name, $table]));
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        // Table::delete() of Joomla says a refusal with false, not with an exception: the object was counted as deleted all the same
        // (and the plugins were told so).
        try {
            if (!$table->delete()) {
                return false;
            }
        } catch (KunenaException) {
            return false;
        }

        $this->_exists = false;

        // Trigger the onKunenaAfterDelete event.
        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);

        // The row is gone: as after a save, a plugin which fails now does not stop the rest of the delete (the counters, the files).
        KunenaTransaction::after(function () use ($dispatcher, $table): void {
            try {
                $dispatcher->dispatch('onKunenaAfterDelete', new KunenaAfterDeleteEvent('onKunenaAfterDelete', ['com_kunena.' . $this->_name, $table]));
            } catch (Throwable $e) {
                Log::add('onKunenaAfterDelete: ' . $e->getMessage(), Log::ERROR, 'kunena');
            }
        });

        // The parts of the pages in the cache show the forum as it was.
        KunenaLayoutCache::clear();

        return true;
    }

    /**
     * Returns true if the object exists in the database.
     *
     * @param   boolean  $exists  Internal parameter to change state.
     *
     * @return  boolean  True if object exists in database.
     *
     * @since   Kunena 6.0
     */
    public function exists($exists = null): bool
    {
        $return = $this->_exists;

        if ($exists !== null) {
            $this->_exists = (bool) $exists;
            $this->rememberRow();
        }

        return $return;
    }

    /**
     * Returns the global object.
     *
     * @param   int      $identifier  Object identifier to load.
     * @param   boolean  $reload      Force object reload from the database.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance($identifier = null, $reload = false)
    {
        throw new KunenaException(self::class . '::' . __FUNCTION__ . '(): Not defined.');
    }

    /**
     * Method to get the table object.
     *
     * @return  KunenaTable  The table object.
     *
     * @since   Kunena 6.0
     */
    protected function getTable()
    {
        $className = 'Kunena\Forum\Libraries\Tables\\' . $this->_table;
        $db        = Factory::getContainer()->get(DatabaseInterface::class);

        if (class_exists($className)) {
            $table = new $className($db);
        } else {
            $className = 'Kunena\Forum\Libraries\Tables\Table' . $this->_table;
            $table     = new $className($db);
        }

        return $table;
    }

    /**
     * Get the table relevant properties. Override for your specific Object
     *
     * @return array    Assocative array with the propertie values of table
     *
     * @since   Kunena 6.4
     */
    protected function getTableProperties(): array
    {
        return [
            'id' => $this->id,
        ];
    }

    /**
     * Method to load object from the database.
     *
     * @param   mixed  $id  Id to be loaded.
     *
     * @return  boolean  True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function load($id = null): bool
    {
        if ($id !== null) {
            $this->id = \intval($id);
        }

        // Create the table object
        $table = $this->getTable();

        if ($table) {
            // Load the object based on id
            if ($this->id) {
                $this->_exists = $table->load($this->id);
            }

            // Always set id
            $table->id = $this->id;

            // Assuming all is well at this point lets bind the data
            $this->setProperties($table->getProperties());
            $this->rememberRow();

            return $this->_exists;
        }

        return false;
    }

    /**
     * Method to save the object to the database.
     *
     * Before saving the object, this method checks if object can be safely saved.
     * It will also trigger onKunenaBeforeSave and onKunenaAfterSave events.
     *
     * @return  boolean  True on success, Exception when fail.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function save()
    {
        $this->_saving = true;

        // Check the object.
        if (!$this->check()) {
            return $this->_saving = false;
        }

        // Initialize table object.
        $table = $this->getTable();
        $table->bind($this->getTableProperties());
        $table->exists($this->_exists);
        $isNew = !$this->_exists;

        // Check the table object.
        if (!$table->check()) {
            return $this->_saving = false;
        }

        // Include the Kunena plugins for the on save events.
        PluginHelper::importPlugin('kunena');

        try {
            // Trigger the onKunenaBeforeSave event.
            $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
            $dispatcher->dispatch('onKunenaBeforeSave', new KunenaBeforeSaveEvent('onKunenaBeforeSave', ['com_kunena.' . $this->_name, &$table, $isNew]));
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        // Only the columns which this request changed: the whole row took back what another request saved since it was loaded (a post which a
        // moderator deleted came back with an edit, and the text of an edit was lost when the post was approved).
        if (!$isNew && $table instanceof KunenaTable) {
            $table->leaveOut($this->unchanged($table));
        }

        // Store the data, the store() method from Joomla\CMS\Table\Table return only boolean and not exception: a refusal was a save
        // all the same (the object loaded itself again and told the plugins that it was saved).
        try {
            if (!$table->store()) {
                return $this->_saving = false;
            }
        } catch (Exception $e) {
            throw new KunenaException($e->getMessage(), previous: $e);
        }

        $this->rememberRow();

        // If item was created, load the object.
        if ($isNew) {
            $this->load($table->id);
        }

        $this->saveInternal();

        // Trigger the onKunenaAfterSave event.
        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);

        // The item is stored: a plugin which fails now (a deadlock in the index of Smart Search) does not stop the rest of the save. A reply was
        // in the topic then, but not in its counts and last post, and its author read an error and posted it again.
        KunenaTransaction::after(function () use ($dispatcher, &$table, $isNew): void {
            try {
                $dispatcher->dispatch('onKunenaAfterSave', new KunenaAfterSaveEvent('onKunenaAfterSave', ['com_kunena.' . $this->_name, &$table, $isNew]));
            } catch (Throwable $e) {
                Log::add('onKunenaAfterSave: ' . $e->getMessage(), Log::ERROR, 'kunena');
            }
        });

        $this->_saving = false;

        // The parts of the pages in the cache show the forum as it was.
        KunenaLayoutCache::clear();

        return true;
    }

    // Internal functions

    /**
     * Remember the columns as they are in the database now.
     *
     * @since   Kunena 8.0
     */
    protected function rememberRow(): void
    {
        $this->_row = $this->_exists ? $this->getTableProperties() : [];
    }

    /**
     * The columns whose value is the one which was loaded.
     *
     * @param   object  $table  The table object with the values to save.
     *
     * @return  string[]  The names of the columns.
     *
     * @since   Kunena 8.0
     */
    private function unchanged(object $table): array
    {
        $same = [];

        foreach ($this->_row as $column => $value) {
            $new = $table->{$column} ?? null;

            if ($column === 'id' || $new === null || !\is_scalar($value) || !\is_scalar($new)) {
                continue;
            }

            // The parameters are written in another way than they were read ({"a":1}): the same ones are no change.
            if ((string) $new === (string) $value || ($column === 'params' && json_decode((string) $new, true) == (json_decode((string) $value, true) ?: []))) {
                $same[] = $column;
            }
        }

        return $same;
    }

    /**
     * Internal save method.
     *
     * @return  boolean  True on success.
     *
     * @since   Kunena 6.0
     */
    protected function saveInternal()
    {
        return true;
    }

    /**
     * Set the properties of the object from an array or an object.
     *
     * @param   array|object  $properties  The properties, name => value.
     *
     * @return  boolean  False when the properties are neither an array nor an object.
     *
     * @since   Kunena 6.0
     */
    public function setProperties($properties)
    {
        if (\is_array($properties) || \is_object($properties)) {
            foreach ((array) $properties as $k => $v) {
                // Use the set function which might be overridden.
                $this->{$k} = $v;
            }

            return true;
        }

        return false;
    }
}
