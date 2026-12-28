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
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;
use UnexpectedValueException;

/**
 * Kunena Announcements
 * Provides access to the #__kunena_announcements table
 *
 * @since   Kunena 6.0
 */
class TableKunenaAnnouncements extends KunenaTable
{
    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public $id;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $title = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $created_by = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $sdescription = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $description = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $created = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $publish_up = null;

    /**
     * @var     string|null
     * @since   Kunena 6.0
     */
    public mixed $publish_down = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $published = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $ordering = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    public mixed $showdate = null;

    /**
     * @param   DatabaseDriver  $db  Database driver
     *
     * @since   Kunena 6.0
     */
    public function __construct(DatabaseDriver $db)
    {
        parent::__construct('#__kunena_announcement', 'id', $db);
    }

    /**
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function check(): bool
    {
        if ($this->created_by) {
            $user = KunenaUserHelper::get($this->created_by);

            // A new announcement only: one which is there keeps its author when his account is gone. It was refused at every save,
            // so it could not be edited, published or unpublished any more, only deleted.
            if (!$this->id && !$user->exists()) {
                throw new RuntimeException(Text::sprintf('COM_KUNENA_LIB_TABLE_ANNOUNCEMENTS_ERROR_USER_INVALID', (int) $user->userid));
            }
        } else {
            $this->created_by = KunenaUserHelper::getMyself()->userid;
        }

        if (!$this->created) {
            $this->created = Factory::getDate()->toSql();
        }

        if (!$this->publish_up) {
            $this->publish_up = '';
        }

        if (!$this->publish_down) {
            $this->publish_down = '';
        }

        // A TINYTEXT column (255 bytes) which the form does not limit: a longer title was an error of the database, and the announcement
        // was not saved.
        $this->title = mb_strcut(trim((string) $this->title), 0, 255, 'UTF-8');

        if (!$this->title) {
            throw new UnexpectedValueException(Text::_('COM_KUNENA_LIB_TABLE_ANNOUNCEMENTS_ERROR_NO_TITLE'));
        }

        $this->sdescription = trim((string) $this->sdescription);
        $this->description  = trim((string) $this->description);

        if (!$this->sdescription) {
            throw new UnexpectedValueException(Text::_('COM_KUNENA_LIB_TABLE_ANNOUNCEMENTS_ERROR_NO_DESCRIPTION'));
        }

        return true;
    }
}
