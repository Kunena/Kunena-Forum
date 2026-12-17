<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Model;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ListModel;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Announcement Model for Kunena
 *
 * @since   Kunena 2.0
 */
class AnnouncementModel extends ListModel
{
    /**
     * The component of the model. Joomla reads it from the namespace of the class (what follows "\Component\"), which the namespace
     * of Kunena has not: it made "com_m" of it.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $option = 'com_kunena';

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $total = false;

    private ?KunenaUser $me = null;

    /**
     * @return  KunenaAnnouncement
     *
     * @since   Kunena 6.0
     */
    public function getNewAnnouncement()
    {
        return new KunenaAnnouncement();
    }

    /**
     * @return  KunenaAnnouncement
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getAnnouncement()
    {
        return KunenaAnnouncementHelper::get($this->getState('item.id'));
    }

    /**
     * @return  boolean|void
     *
     * @since   Kunena 6.0
     */
    public function getTotal()
    {
        if ($this->total === false) {
            return;
        }

        return $this->total;
    }

    /**
     * @return  KunenaAnnouncement[]
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getAnnouncements()
    {
        $start = $this->getState('list.start');
        $limit = $this->getState('list.limit');

        $this->total = KunenaAnnouncementHelper::getCount(!$this->me->isModerator());

        // If out of range, use last page
        if ($limit && $this->total <= $start) {
            $start = max(0, (int) ceil($this->total / $limit) - 1) * $limit;
        }

        $announces = KunenaAnnouncementHelper::getAnnouncements($start, $limit, !$this->me->isModerator());

        if ($limit && $this->total <= $start) {
            $this->setState('list.start', max(0, (int) ceil($this->total / $limit) - 1) * $limit);
        }

        return $announces;
    }

    /**
     * @return  array
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getannouncementActions()
    {
        $actions = [];
        $user    = KunenaUserHelper::getMyself();

        if ($user->isModerator()) {
            $actions[] = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));
            $actions[] = HTMLHelper::_('select.option', 'unpublish', Text::_('COM_KUNENA_BULK_ANNOUNCEMENT_UNPUBLISH'));
            $actions[] = HTMLHelper::_('select.option', 'publish', Text::_('COM_KUNENA_BULK_ANNOUNCEMENT_PUBLISH'));
            $actions[] = HTMLHelper::_('select.option', 'edit', Text::_('COM_KUNENA_EDIT'));
            $actions[] = HTMLHelper::_('select.option', 'delete', Text::_('COM_KUNENA__BULK_ANNOUNCEMENT_DELETE'));
        }

        return $actions;
    }

    /**
     * Method to populate the model state automatically.
     *
     * Note. Calling getState in this method will result in recursion.

     * @param   string|null  $ordering
     * @param   string|null  $direction
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        // The request: getInt() is a method of KunenaModel, not of this ListModel of Joomla (Call to undefined method).
        $input = Factory::getApplication()->getInput();
        $id    = $input->getInt('id', 0);
        $this->setState('item.id', $id);

        $value = $input->getInt('limit', 0);

        if ($value < 1 || $value > 100) {
            $value = 20;
        }

        $this->setState('list.limit', $value);

        $value = $input->getInt('limitstart', 0);

        if ($value < 0) {
            $value = 0;
        }

        $this->setState('list.start', $value);
    }
}
