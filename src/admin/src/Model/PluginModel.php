<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Model;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Joomla\Component\Plugins\Administrator\Model\PluginModel as JoomlaPluginModel;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Exception\KunenaRefusalTrait;

/**
 * The model of the plugins of Joomla (the plugins of Kunena are extensions of Joomla), which says a refusal with an exception: the
 * model of Joomla gives false and keeps the reason with setError(), which was read with getError() (deprecated since Joomla 3.1.4:
 * "catch thrown Exceptions instead").
 *
 * @since   Kunena 8.0
 */
class PluginModel extends JoomlaPluginModel
{
    use KunenaRefusalTrait;

    /**
     * The component of the plugins: the rights (core.edit.state), the events and the texts are those of com_plugins, as before.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $option = 'com_plugins';

    /**
     * @var    string
     * @since  Kunena 8.0
     */
    protected $name = 'plugin';

    /**
     * Publishes, unpublishes, archives or trashes the plugins.
     *
     * @param   array    $pks    The ids of the plugins.
     * @param   integer  $value  The new state.
     *
     * @return  boolean  True.
     *
     * @throws  KunenaException  The model refused, with its reason.
     * @since   Kunena 8.0
     */
    public function publish(&$pks, $value = 1)
    {
        $this->resetRefusal();

        if (!parent::publish($pks, $value)) {
            $this->failWithRefusal(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return true;
    }

    /**
     * Moves the plugins one place up or down.
     *
     * @param   array    $pks    The ids of the plugins.
     * @param   integer  $delta  -1 up, +1 down.
     *
     * @return  boolean  True.
     *
     * @throws  KunenaException  The model refused, with its reason.
     * @since   Kunena 8.0
     */
    public function reorder($pks, $delta = 0)
    {
        $this->resetRefusal();

        // AdminModel::reorder() takes the ids as an array (it casts them); its docblock says int.
        /** @noinspection PhpParamsInspection */
        if (parent::reorder($pks, $delta) === false) {
            $this->failWithRefusal(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return true;
    }

    /**
     * Saves the order of the plugins.
     *
     * @param   array  $pks    The ids of the plugins.
     * @param   array  $order  The order of each.
     *
     * @return  boolean  True.
     *
     * @throws  KunenaException  The model refused, with its reason.
     * @since   Kunena 8.0
     */
    public function saveorder($pks = [], $order = null)
    {
        $this->resetRefusal();

        if (parent::saveorder($pks, $order) === false) {
            $this->failWithRefusal(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return true;
    }

    /**
     * Checks the plugins in.
     *
     * @param   array  $pks  The ids of the plugins.
     *
     * @return  integer|boolean  The number of the plugins checked in (FormModel, its parent, says boolean).
     *
     * @throws  KunenaException  The model refused, with its reason.
     * @since   Kunena 8.0
     */
    public function checkin($pks = [])
    {
        $this->resetRefusal();
        $count = parent::checkin($pks);

        if ($count === false) {
            $this->failWithRefusal(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return $count;
    }
}
