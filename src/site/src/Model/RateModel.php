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
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRate;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateHelper;

/**
 * Rate Model for Kunena
 *
 * @since   Kunena 2.0
 */
class RateModel extends ListModel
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
     * @return  KunenaRate
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getNewRate()
    {
        return new KunenaRate();
    }

    /**
     * @return  KunenaRate
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getRate()
    {
        return KunenaRateHelper::get($this->getState('item.topicid'));
    }

    /**
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getRateActions()
    {
        $actions   = [];
        $actions[] = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));
        $actions[] = HTMLHelper::_('select.option', 'unpublish', Text::_('COM_KUNENA_BULK_RATE_UNPUBLISH'));
        $actions[] = HTMLHelper::_('select.option', 'publish', Text::_('COM_KUNENA_BULK_RATE_PUBLISH'));
        $actions[] = HTMLHelper::_('select.option', 'delete', Text::_('COM_KUNENA_BULK_RATE_DELETE'));

        return $actions;
    }

    /**
     * Method to populate the model state automatically.
     *
     * Note. Calling getState in this method will result in recursion.
     *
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
        $id    = $input->getInt('topicid', 0);
        $this->setState('item.topicid', $id);

        $value = $input->getInt('limit', 0);

        if ($value < 1) {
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
