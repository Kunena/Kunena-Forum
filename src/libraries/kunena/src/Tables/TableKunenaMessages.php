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
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use RuntimeException;
use UnexpectedValueException;

/**
 * Kunena Messages
 * Provides access to the #__kunena_messages table
 *
 * @since   Kunena 6.0
 */
class TableKunenaMessages extends KunenaTable
{
    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public $id = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $parent = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $thread = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $catid = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $name = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public $userid = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $email = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $subject = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $time = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $ip = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $topic_emoticon = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $locked = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $hold = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $ordering = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $hits = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $moved = null;

    /**
     * @var     int|null
     * @since   Kunena 7.0
     */
    public mixed $deleted_time = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $modified_by = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $modified_time = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $modified_reason = null;

    /**
     * @var     int|null
     * @since   Kunena 8.0
     */
    public mixed $scheduled_time = null;

    /**
     * @var     int|null
     * @since   Kunena 8.0
     */
    public mixed $scheduled_review = null;

    /**
     * @var     int|null
     * @since   Kunena 8.0
     */
    public mixed $notified = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $params = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public $message = null;

    /**
     * @param   DatabaseDriver  $db  Database driver
     *
     * @since   Kunena 6.0
     */
    public function __construct(DatabaseDriver $db)
    {
        parent::__construct('#__kunena_messages', 'id', $db);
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
        $category = KunenaCategoryHelper::get($this->catid);

        if (!$category->exists()) {
            throw new RuntimeException(Text::sprintf('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_CATEGORY_INVALID', $this->catid));
        }

        $this->catid   = $category->id;
        $this->subject = trim((string) $this->subject);

        if ($this->subject === '') {
            throw new UnexpectedValueException(Text::_('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_SUBJECT'));
        }

        $this->message = trim((string) $this->message);

        // The text "0" is a text. A post which has none in the database (its only picture was deleted) can still be deleted, moved or approved.
        if ($this->message === '' && !($this->_exists && $this->getSavedLength() === 0)) {
            throw new UnexpectedValueException(Text::_('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE'));
        }

        // A few posts of several MB took all the memory of PHP on every page and in every list which loads them. The size of the
        // saved text is only asked for when the text is too long.
        if (\strlen($this->message) > KunenaMessage::MAX_LENGTH) {
            KunenaMessage::checkLength($this->message, $this->_exists ? $this->getSavedLength() : 0);
        }

        if (!$this->time) {
            $this->time = Factory::getDate()->toUnix();
        }

        if (isset($this->modified_reason)) {
            $this->modified_reason = trim((string) $this->modified_reason);
        }

        // TINYTEXT columns: 255 bytes. A longer text (also a short one in letters of more bytes) was an error of a strict
        // database, and the post was lost: it is cut at a character.
        foreach (['subject', 'name', 'email', 'modified_reason'] as $field) {
            if (\is_string($this->$field) && \strlen($this->$field) > 255) {
                $this->$field = mb_strcut($this->$field, 0, 255, 'UTF-8');
            }
        }

        return true;
    }

    /**
     * The number of bytes of the text which the message has in the database.
     *
     * @return  integer
     *
     * @since   Kunena 8.0
     */
    protected function getSavedLength(): int
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select('LENGTH(' . $db->quoteName('message') . ')')
            ->from($db->quoteName('#__kunena_messages_text'))
            ->where($db->quoteName('mesid') . ' = ' . (int) $this->id);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * @param   mixed  $id     id
     * @param   bool   $reset  reset
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function load($id = null, $reset = true): bool
    {
        $this->_exists = false;
        $k             = $this->_tbl_key;

        // Get the id to load.
        if ($id !== null) {
            $this->$k = $id;
        }

        // Reset the table.
        if ($reset) {
            $this->reset();
        }

        // Check for a valid id to load.
        if ($this->$k === null || \intval($this->$k) < 1) {
            $this->$k = 0;

            return false;
        }

        // Load the user data.
        $query = $this->getDatabase()->createQuery()
            ->select(['m.*', 't.message'])
            ->from($this->getDatabase()->quoteName('#__kunena_messages', 'm'))
            ->innerJoin(
                $this->getDatabase()->quoteName('#__kunena_messages_text', 't') .
                    ' ON ' . $this->getDatabase()->quoteName('m.id') . ' = ' . $this->getDatabase()->quoteName('t.mesid')
            )
            ->where($this->getDatabase()->quoteName('m.id') . ' = ' . (int) $this->$k);
        $this->getDatabase()->setQuery($query);

        try {
            $data = $this->getDatabase()->loadAssoc();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        if (!$data) {
            $this->$k = 0;

            return false;
        }

        $this->_exists = true;

        // Bind the data to the table.
        $this->bind($data);

        return $this->_exists;
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function reset()
    {
        parent::reset();
        $this->message = null;
    }

    /**
     * @see     KunenaTable::store()
     *
     * @param   boolean  $updateNulls  has no effect.
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function store($updateNulls = false): bool
    {
        $k       = $this->_tbl_key;
        $update  = $this->_exists;
        $message = $this->message;
        unset($this->message);

        if (!parent::store()) {
            return false;
        }

        $this->message = $message;

        // The text did not change.
        if ($update && \in_array('message', $this->_leftOut, true)) {
            return true;
        }

        $query = $this->getDatabase()->createQuery();

        if ($update) {
            $query->update($this->getDatabase()->quoteName('#__kunena_messages_text'))
                ->set($this->getDatabase()->quoteName('message') . ' = ' . $this->getDatabase()->quote($this->message))
                ->where($this->getDatabase()->quoteName('mesid') . ' = ' . (int) $this->$k);
        } else {
            $query->insert($this->getDatabase()->quoteName('#__kunena_messages_text'))
                ->columns(
                    [
                        $this->getDatabase()->quoteName('mesid'),
                        $this->getDatabase()->quoteName('message'),
                    ]
                )
                ->values((int) $this->$k . ', ' . $this->getDatabase()->quote($this->message));
        }

        $this->getDatabase()->setQuery($query);

        try {
            $this->getDatabase()->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return true;
    }
}
