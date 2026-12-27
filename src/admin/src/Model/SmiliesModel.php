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

/**
 * Smileys Model for Kunena
 *
 * @since  3.0
 */
class SmiliesModel extends ListModel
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
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id',
                'code',
                'location',
                'emoticonbar',
                'ordering',
            ];
        }

        parent::__construct($config);
    }

    /**
     * @param   array    $data      data
     * @param   boolean  $loadData  load data
     *
     * @return false  This model has no form.
     *
     * @since  Kunena 6.0
     */
    public function getForm($data = [], $loadData = true)
    {
        // No form: this model does not use one (the method is kept for the callers of getForm()).
        return false;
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
    protected function populateState($ordering = 'ordering', $direction = 'asc')
    {
        $app = Factory::getApplication();

        // Adjust the context to support modal layouts.
        $layout        = $app->getInput()->get('layout');
        $this->context = 'com_kunena.admin.smilies';

        if ($layout) {
            $this->context .= '.' . $layout;
        }

        $search = $this->getUserStateFromRequest($this->context . '.filter.search', 'filter_search');
        $this->setState('filter.search', $search);

        // List state information.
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
                'a.id, a.code, a.location, a.emoticonbar, a.ordering'
            )
        );

        $query->from($db->quoteName('#__kunena_smileys', 'a'));

        // Filter by search.
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->quote('%' . $db->escape($search, true) . '%');
                $query->where('(a.location LIKE ' . $search . ' OR a.emoticonbar LIKE ' . $search . ' OR a.code LIKE ' . $search . ' OR a.id LIKE ' . $search . ')');
            }
        }

        $filter = $this->getState('filter.code');

        if (!empty($filter)) {
            $code = $db->quote('%' . $db->escape($filter, true) . '%');
            $query->where('(a.code LIKE ' . $code . ')');
        }

        $filter = $this->getState('filter.location');

        if (!empty($filter)) {
            $location = $db->quote('%' . $db->escape($filter, true) . '%');
            $query->where('(a.location LIKE ' . $location . ')');
        }

        // Add the list ordering clause.
        $direction = strtoupper((string) $this->state->get('list.direction'));

        switch ($this->state->get('list.ordering')) {
            case 'code':
                $query->order($db->escape('a.code ' . $direction . ', a.id ' . $direction));
                break;
            case 'location':
                $query->order($db->escape('a.location ' . $direction . ', a.id ' . $direction));
                break;
            case 'emoticonbar':
                $query->order($db->escape('a.emoticonbar ' . $direction . ', a.id ' . $direction));
                break;
            case 'ordering':
                $query->order($db->escape('a.ordering ' . $direction . ', a.id ' . $direction));
                break;
            default:
                $query->order($db->escape('a.id ' . $direction));
        }

        return $query;
    }
}
