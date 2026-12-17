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

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\QueryInterface;
use Kunena\Forum\Libraries\Model\KunenaListModelTrait;

/**
 * Ranks Model for Kunena
 *
 * @since 3.0
 */
class RanksModel extends ListModel
{
    // The errors of the database are thrown (ListModel keeps them with the deprecated setError()).
    use KunenaListModelTrait;

    /**
     * The component of the model. Joomla reads it from the namespace of the class (what follows "\Component\"), which the namespace
     * of Kunena has not: it made "com_m" of it.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $option = 'com_kunena';

    /**
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'rankId',
                'rankTitle',
                'rankMin',
                'rankSpecial',
                'rankImage',
            ];
        }

        parent::__construct($config);
    }

    /**
     * Method to populate the model state automatically.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param   string  $ordering   ordering
     * @param   string  $direction  direction
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function populateState($ordering = 'rankId', $direction = 'asc')
    {
        $app = Factory::getApplication();

        // The context of the list (the key of its filters in the session), with the layout for the modal layouts.
        $layout        = $app->getInput()->get('layout');
        $this->context = 'com_kunena.admin.ranks';

        if ($layout) {
            $this->context .= '.' . $layout;
        }

        // A dot before "filter" in the session key: without it the filters were not kept between two visits of the list.
        $this->setState('filter.rankTitle', $this->getUserStateFromRequest($this->context . '.filter.rankTitle', 'filter_rankTitle', null, 'string'));
        $this->setState('filter.rankSpecial', $this->getUserStateFromRequest($this->context . '.filter.rankSpecial', 'filter_rankSpecial', null, 'string'));
        $this->setState('filter.rankMin', $this->getUserStateFromRequest($this->context . '.filter.rankMin', 'filter_rankMin', null, 'int'));
        $this->setState('filter.search', $this->getUserStateFromRequest($this->context . '.filter.search', 'filter_search', null, 'string'));

        parent::populateState($ordering, $direction);
    }

    /**
     * @param   string  $id  id
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    protected function getStoreId($id = ''): string
    {
        // Compile the store id.
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.rankSpecial');
        $id .= ':' . $this->getState('filter.rankMin');

        return parent::getStoreId($id);
    }

    /**
     * @return  QueryInterface
     *
     * @since   Kunena 6.0
     */
    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            $this->getState(
                'list.select',
                'a.rankId, a.rankTitle, a.rankMin, a.rankSpecial, a.rankImage'
            )
        );

        $query->from($db->quoteName('#__kunena_ranks', 'a'));

        // Filter by access level.
        $filter = $this->getState('filter.search');

        if (!empty($filter)) {
            // Searching on title doesn't work as expected because title is stored as language string
            $title = $db->quote('%' . $db->escape($filter, true) . '%');
            $query->where('(a.rankTitle LIKE ' . $title . ')');
        }

        $filter = $this->getState('filter.rankSpecial');

        if (is_numeric($filter)) {
            $query->where('a.rankSpecial = ' . (int) $filter);
        }

        $filter = $this->getState('filter.rankMin');

        if (is_numeric($filter)) {
            $query->where('a.rankMin > ' . (int) $filter);
        }

        // Add the list ordering clause.
        $orderCol  = $this->state->get('list.ordering', 'rankId');
        $orderDirn = $this->state->get('list.direction', 'ASC');

        if ($orderCol && $orderDirn) {
            $query->order($db->escape($orderCol . ' ' . $orderDirn));
        }

        return $query;
    }
}
