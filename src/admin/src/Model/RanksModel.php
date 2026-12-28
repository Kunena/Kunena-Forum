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

use Collator;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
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
     * The ranks whose title is a language key, and those of them whose text has the search.
     *
     * @param   string  $search  The text of the search.
     *
     * @return  array  Two lists of ids: the ranks with a language key, and those which are found.
     *
     * @since   Kunena 8.0
     */
    private function searchTranslatedTitles(string $search): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['rankId', 'rankTitle']))
            ->from($db->quoteName('#__kunena_ranks'));
        $keys  = [];
        $found = [];

        foreach ($db->setQuery($query)->loadObjectList() as $rank) {
            $text = Text::_($rank->rankTitle);

            if ($text === $rank->rankTitle) {
                continue;
            }

            $keys[] = (int) $rank->rankId;

            if (mb_stripos($text, $search) !== false) {
                $found[] = (int) $rank->rankId;
            }
        }

        return [$keys, $found];
    }

    /**
     * The ranks by the title which the list shows. The ranks of a new forum have a language key as their title: they were sorted by the key.
     *
     * @return  int[]  Their ids.
     *
     * @since   Kunena 8.0
     */
    private function sortTranslatedTitles(): array
    {
        $db     = $this->getDatabase();
        $query  = $db->createQuery()
            ->select($db->quoteName(['rankId', 'rankTitle']))
            ->from($db->quoteName('#__kunena_ranks'))
            ->order($db->quoteName('rankId'));
        $titles = [];

        foreach ($db->setQuery($query)->loadObjectList() as $rank) {
            $titles[(int) $rank->rankId] = Text::_($rank->rankTitle);
        }

        uasort($titles, class_exists(Collator::class) ? [new Collator('root'), 'compare'] : 'strnatcasecmp');

        return array_keys($titles);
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
            // The titles which are a language key (the ranks of a new forum) are searched as the list shows them.
            [$keys, $found] = $this->searchTranslatedTitles((string) $filter);

            $title = 'a.rankTitle LIKE ' . $db->quote('%' . $db->escape($filter, true) . '%');

            if ($keys) {
                $title = '(' . $title . ' AND a.rankId NOT IN (' . implode(',', $keys) . '))';
            }

            if ($found) {
                $title .= ' OR a.rankId IN (' . implode(',', $found) . ')';
            }

            $query->where('(' . $title . ')');
        }

        $filter = $this->getState('filter.rankSpecial');

        if (is_numeric($filter)) {
            $query->where('a.rankSpecial = ' . (int) $filter);
        }

        $filter = $this->getState('filter.rankMin');

        if (is_numeric($filter)) {
            $query->where('a.rankMin >= ' . (int) $filter);
        }

        // Add the list ordering clause.
        $orderCol  = $this->state->get('list.ordering', 'rankId');
        $orderDirn = $this->state->get('list.direction', 'ASC');

        if ($orderCol === 'rankTitle' && ($ids = $this->sortTranslatedTitles())) {
            $query->order('FIELD(a.rankId, ' . implode(',', $ids) . ') ' . (strtoupper((string) $orderDirn) === 'DESC' ? 'DESC' : 'ASC'));
        } elseif ($orderCol && $orderDirn) {
            // The id last: all the special ranks are equal, and one could be on two pages of the list and another on none.
            $query->order($db->escape($orderCol . ' ' . $orderDirn . ', a.rankId ' . $orderDirn));
        }

        return $query;
    }
}
