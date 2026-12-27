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
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Users Model for Kunena
 *
 * @since   Kunena 2.0
 */
class UsersModel extends ListModel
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
     * Constructor.
     *
     * @param   array  $config  An optional associative array of configuration settings.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id',
                'username',
                'name',
                'rank',
                'email',
                'ip',
                'signature',
                'enabled',
                'banned',
                'moderator',
                'group_id',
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
     * Method to get User objects of data items.
     *
     * @return  boolean|KunenaUser|array
     *
     * @throws  Exception
     * @since   Kunena 3.0
     */
    public function getItems()
    {
        // Get a storage key.
        $store = $this->getStoreId();

        // Try to load the data from internal storage.
        if (isset($this->cache[$store])) {
            return $this->cache[$store];
        }

        $items = parent::getItems();
        $ids   = array_column($items, 'id');

        $instances = KunenaUserHelper::loadUsers($ids);

        // Add the items to the internal cache.
        $this->cache[$store] = $instances;

        return $this->cache[$store];
    }

    /**
     * Method to get a store id based on model configuration state.
     *
     * This is necessary because the model is used by the component and
     * different modules that might need different sets of data or different
     * ordering requirements.
     *
     * @param   string  $id  A prefix for the store id.
     *
     * @return  string  A store id.
     *
     * @since   Kunena 6.0
     */
    protected function getStoreId($id = ''): string
    {
        // Compile the store id.
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.username');
        $id .= ':' . $this->getState('filter.email');
        $id .= ':' . $this->getState('filter.ip');
        $id .= ':' . $this->getState('filter.rank');
        $id .= ':' . $this->getState('filter.signature');
        $id .= ':' . $this->getState('filter.enabled');
        $id .= ':' . $this->getState('filter.banned');
        $id .= ':' . $this->getState('filter.moderator');
        $id .= ':' . $this->getState('filter.group_id');

        return parent::getStoreId($id);
    }

    /**
     * Method to get html list of Kunena categories
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 3.0
     */
    public function getModCatsList(): string
    {
        $options = [];
        $me      = KunenaUserHelper::getMyself();

        if ($me->isAdmin()) {
            $options[] = HTMLHelper::_('select.option', 0, Text::_('COM_KUNENA_GLOBAL_MODERATOR'));
        }

        return HTMLHelper::_('kunenaforum.categorylist', 'catid[]', 0, $options, ['action' => 'admin', 'preselect' => false], 'class="form-select w-100" multiple="multiple" size="5"', 'value', 'text', [], 'catidmodslist');
    }

    /**
     * The list of the categories to subscribe the users to: a field of its own. The list of the moderators is in the same form, and
     * both were "catid[]": a choice in one dialog was sent with the other one too (the users became moderators of the categories
     * picked for the subscriptions), and "Global moderator" was offered for a subscription.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function getSubscribeCatsList(): string
    {
        return HTMLHelper::_('kunenaforum.categorylist', 'subscribe_catid[]', 0, [], ['action' => 'admin', 'preselect' => false], 'class="form-select w-100" multiple="multiple" size="5"', 'value', 'text', [], 'catidsubscribelist');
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
    protected function populateState($ordering = 'username', $direction = 'asc')
    {
        $app = Factory::getApplication();

        // Adjust the context to support modal layouts.
        $layout        = $app->getInput()->get('layout');
        $this->context = 'com_kunena.admin.users';

        if ($layout) {
            $this->context .= '.' . $layout;
        }

        $search = $this->getUserStateFromRequest($this->context . '.filter.search', 'filter_search');
        $this->setState('filter.search', $search);

        $rank = $this->getUserStateFromRequest($this->context . '.filter.rank', 'filter_rank', '');
        $this->setState('filter.rank', $rank);

        $signature = $this->getUserStateFromRequest($this->context . '.filter.signature', 'filter_signature', '');
        $this->setState('filter.signature', $signature);

        $enabled = $this->getUserStateFromRequest($this->context . '.filter.enabled', 'filter_enabled', '');
        $this->setState('filter.enabled', $enabled);

        $banned = $this->getUserStateFromRequest($this->context . '.filter.banned', 'filter_banned', '');
        $this->setState('filter.banned', $banned);

        $moderator = $this->getUserStateFromRequest($this->context . '.filter.moderator', 'filter_moderator', '');
        $this->setState('filter.moderator', $moderator);

        $groupId = $this->getUserStateFromRequest($this->context . '.filter.group_id', 'filter_group_id', '');
        $this->setState('filter.group_id', $groupId);

        // List state information.
        parent::populateState($ordering, $direction);
    }

    /**
     * Build an SQL query to load the list data.
     *
     * @return  QueryInterface
     *
     * @since   Kunena 6.0
     */
    protected function getListQuery(): QueryInterface
    {
        // Create a new query object.
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        // Select the required fields from the table.
        // We construct a composedBanned here to we can correctly sort of banned status: the end of the ban, as the column of the list
        // (KunenaUser::isBanned()), not the block of Joomla (an account which waits for its activation was a ban for ever).
        $query->select(
            $this->getState(
                'list.select',
                'a.id, ku.banned AS composedBanned'
            )
        );
        $query->from($db->quoteName('#__users', 'a'));

        // Join over the users for the linked user.
        $query->join('LEFT', $db->quoteName('#__kunena_users', 'ku') . ' ON a.id = ku.userid');

        // Filter by search.
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->quote('%' . $db->escape($search, true) . '%');
                $query->where('(a.username LIKE ' . $search . ' OR a.name LIKE ' . $search . ' OR a.email LIKE ' . $search . ' OR ku.ip LIKE ' . $search . ' OR a.id LIKE ' . $search . ')');
            }
        }

        // Filter by rank.
        $rank = $this->getState('filter.rank');

        if (!empty($rank)) {
            $rank = $db->quote('%' . $db->escape($rank, true) . '%');
            $query->where('ku.rank LIKE ' . $rank);
        }

        // Filter by signature.
        $filter = $this->getState('filter.signature');

        if ($filter !== '') {
            if ($filter) {
                $query->where("(ku.signature!={$db->quote('')} AND ku.signature IS NOT NULL)");
            } else {
                $query->where("(ku.signature={$db->quote('')} OR ku.signature IS NULL)");
            }
        }

        // Filter by enabled state.
        $filter = $this->getState('filter.enabled');

        if ($filter !== '') {
            $query->where('a.block=' . (int) $filter);
        }

        // Filter by banned state.
        $filter = $this->getState('filter.banned');

        if ($filter !== '') {
            $now      = new Date();
            $nullDate = $db->quote('1000-01-01 00:00:00');

            // The end of the ban, as the column of the list: a user blocked in Joomla (not activated yet, blocked in the users of
            // Joomla) was listed as banned, with the icon "not banned", and was missing from the users who are not banned.
            $composedBannedCondition = 'ku.banned';

            if ($filter) {
                // Banned = the ban has not expired yet (an expired ban is listed with the users who are not banned).
                $query->where("$composedBannedCondition >= {$db->quote($now->toSql())}");
            } else {
                $query->where("( $composedBannedCondition IS NULL OR ( $composedBannedCondition >={$nullDate} AND $composedBannedCondition < {$db->quote($now->toSql())}))");
            }
        }

        $filter = $this->getState('filter.moderator');

        // A user without a profile of the forum yet (no row) is no moderator: the filter "No" left him out.
        if ($filter !== '') {
            $query->where((int) $filter ? 'ku.moderator = 1' : '(ku.moderator = 0 OR ku.moderator IS NULL)');
        }

        // Filter by Joomla user group (direct membership only, one row per user).
        $groupId = (int) $this->getState('filter.group_id');

        if ($groupId > 0) {
            $query->where('a.id IN (SELECT ' . $db->quoteName('user_id') . ' FROM ' . $db->quoteName('#__user_usergroup_map') . ' WHERE ' . $db->quoteName('group_id') . ' = :groupId)')
                ->bind(':groupId', $groupId, ParameterType::INTEGER);
        }

        // Add the list ordering clause.
        $direction = strtoupper((string) $this->state->get('list.direction'));

        switch ($this->state->get('list.ordering')) {
            case 'id':
                $query->order($db->escape('a.id ' . $direction));
                break;
            case 'email':
                $query->order($db->escape('a.email ' . $direction));
                break;
            case 'ip':
                $query->order($db->escape('ku.ip ' . $direction));
                break;
            case 'rank':
                $query->order($db->escape('ku.rank ' . $direction));
                break;
            case 'signature':
                $query->order($db->escape('ku.signature ' . $direction));
                break;
            case 'enabled':
                $query->order($db->escape('a.block ' . $direction));
                break;
            case 'banned':
                $query->order($db->escape('composedBanned ' . $direction));
                break;
            case 'moderator':
                $query->order($db->escape('ku.moderator ' . $direction));
                break;
            case 'name':
                $query->order($db->escape('a.name ' . $direction));
                break;
            case 'username':
            default:
                $query->order($db->escape('a.username ' . $direction));
        }

        // The id last: rows with the same value had no order of their own, so one could be on two pages of the list and another on none.
        $query->order($db->escape('a.id ' . $direction));

        return $query;
    }
}
