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
use Joomla\CMS\Language\Text;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Model\KunenaModel;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserName;

/**
 * User Model for Kunena
 *
 * @since   Kunena 6.0
 */
class UserModel extends KunenaModel
{
    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getTotal()
    {
        static $total = false;

        if ($total === false) {
            $db    = $this->getDatabase();
            $where = $this->getQueryWhere();
            $query = $db->createQuery();
            $query->select('COUNT(*)')->from($db->quoteName('#__users', 'u'))->where($where);

            try {
                $db->setQuery($query);
                $total = $db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $total;
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getQueryWhere()
    {
        $where = '';

        // Hide super admins from the list
        if (KunenaFactory::getConfig()->superAdminUserlist) {
            $db    = $this->getDatabase();
            $query = $db->createQuery();
            $query->select($db->quoteName('user_id'))->from($db->quoteName('#__user_usergroup_map'))->where($db->quoteName('group_id') . ' = 8');
            $db->setQuery($query);
            $superadmins = (array) $db->loadColumn();

            if (!$superadmins) {
                $superadmins = [0];
            }

            $this->setState('list.exclude', implode(',', $superadmins));

            $where = ' u.id NOT IN (' . $this->getState('list.exclude') . ') AND ';
        }

        if ($this->config->userlistCountUsers == '1') {
            $where .= '(u.block=0 OR u.activation="")';
        } elseif ($this->config->userlistCountUsers == '2') {
            $where .= '(u.block=0 AND u.activation="")';
        } elseif ($this->config->userlistCountUsers == '3') {
            $where .= 'u.block=0';
        } else {
            $where .= '1';
        }

        return $where;
    }

    /**
     * @return  array|false
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getItems()
    {
        // A page past the end (fewer users found than before): the last page. A new search starts on the first page
        // (populateState()).
        static $items = false;

        if ($items === false) {
            $limitstart = $this->getState('list.start');
            $limit      = $this->getState('list.limit');
            $count      = $this->getCount();

            if ($count > 0 && $count <= $limitstart) {
                // Out of range: use the last page
                $limitstart = (int) floor(($count - 1) / $limit) * $limit;
                $this->setState('list.start', $limitstart);
            }

            $direction = $this->getState('list.direction');

            switch ($this->getState('list.ordering')) {
                case 'posts':
                    $orderby = 'ku.posts ';
                    break;
                case 'karma':
                    $orderby = 'ku.karma ';
                    break;
                case 'registerDate':
                    $orderby = 'u.registerDate ';
                    break;
                case 'lastvisitDate':
                    $orderby = 'u.lastvisitDate ';
                    break;
                case 'uhits':
                    $orderby = 'ku.uhits ';
                    break;
                case 'username':
                default:
                    $orderby = 'u.username ';
            }

            $db     = $this->getDatabase();
            $where  = $this->getQueryWhere();
            $search = $this->getQuerySearch();
            $query  = $db->createQuery();

            $query->select($db->quoteName('u.id'))
                ->from($db->quoteName('#__users', 'u'))
                ->join('left', $db->quoteName('#__kunena_users', 'ku') . ' ON (' . $db->quoteName('ku.userid') . ' = ' . $db->quoteName('u.id') . ')')
                ->where("{$where} {$search}")
                ->order("{$orderby} {$direction}");
            $query->setLimit($limit, $limitstart);
            $db->setQuery($query);

            $items = [];

            try {
                $items = $db->loadColumn();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }

            // Prefetch all users/avatars to avoid user by user queries during template iterations
            $items = KunenaUserHelper::loadUsers($items);
        }

        return $items;
    }

    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getCount()
    {
        static $total = false;

        if ($total === false) {
            $db     = $this->getDatabase();
            $where  = $this->getQueryWhere();
            $search = $this->getQuerySearch();

            $query = $db->createQuery();
            $query->select('COUNT(*)')
                ->from($db->quoteName('#__users', 'u'))
                ->join('left', $db->quoteName('#__kunena_users', 'ku') . ' ON (' . $db->quoteName('ku.userid') . ' = ' . $db->quoteName('u.id') . ')')
                ->where("{$where} {$search}");
            $db->setQuery($query);

            try {
                $total = $db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $total;
    }

    /**
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public function getQuerySearch()
    {
        $search = $this->getState('list.search');
        $where  = [];

        if ($search) {
            $db = $this->getDatabase();

            // The user is found by the username, the real name or the display name.
            // A name which starts with the text when the option says so ("Search from the beginning of the name"), else one which
            // has it anywhere.
            $where[] = KunenaUserName::getSearchCondition((string) $search, 'u', false, (bool) KunenaFactory::getConfig()->userlistSearchFromStart);

            $where = 'AND (' . implode(' OR ', $where) . ')';
        } else {
            $where = '';
        }

        return $where;
    }

    /**
     * Method to auto-populate the model state.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param   string|null  $ordering
     * @param   string|null  $direction
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        $active = $this->app->getMenu()->getActive();
        $active = $active ? (int) $active->id : 0;

        $layout = $this->getCmd('layout', 'default');
        $this->setState('layout', $layout);

        $display = $this->getUserStateFromRequest('com_kunena.users_display', 'display', 'topics');
        $this->setState('display', $display);

        $config = KunenaFactory::getConfig();

        // List state information
        $limit = $this->getUserStateFromRequest("com_kunena.users_{$active}_list_limit", 'limit', $config->userlistRows, 'int');

        if ($limit < 1 || $limit > 100) {
            $limit = $config->userlistRows;
        }

        if ($limit < 1) {
            $limit = 30;
        }

        $this->setState('list.limit', $limit);

        $value = $this->getUserStateFromRequest("com_kunena.users_{$active}_list_start", 'limitstart', 0, 'int');

        // A search without a page (the form of the search): its first page, not the page of the list before it.
        if ($this->app->getInput()->getString('search', '') !== '' && $this->app->getInput()->get('limitstart') === null) {
            $value = 0;
            $this->app->setUserState("com_kunena.users_{$active}_list_start", 0);
        }

        $value -= $value % $limit;
        $this->setState('list.start', $value);

        // The field of the order is one of the fields of the list: another word gave an SQL error (which stayed in the session,
        // so the list was broken until the end of it), and a word like "email" ordered the list by a column which it does not show.
        // The name is the one which the forum shows (both templates have its column only): the other one (the username which is
        // used to log in, or the real name) ordered the list by a name which it hides. The e-mail addresses only for a moderator,
        // who sees all of them: the column hides the address of each member who hides it, and the order gave it away.
        // Not by a name which no column has (the display name, the choice of each user): KunenaUserName::sortColumn().
        $fields = array_filter(['id', KunenaUserName::sortColumn()]);

        // The other columns when the list shows them: the order by a hidden column gave it away (the last visit: who came last).
        foreach (['registerDate' => 'userlistJoinDate', 'lastvisitDate' => 'userlistLastVisitDate', 'posts' => 'userlistPosts', 'karma' => 'userlistKarma', 'uhits' => 'userlistUserHits'] as $field => $option) {
            // The karma only when the forum has it: with the karma turned off the list still ordered by the old values.
            if ($this->config->$option && ($field !== 'karma' || $this->config->showKarma)) {
                $fields[] = $field;
            }
        }

        if ($this->config->userlistEmail && $this->me->isModerator()) {
            $fields[] = 'email';
        }

        $value = $this->getUserStateFromRequest("com_kunena.users_{$active}_list_ordering", 'filter_order', 'id', 'cmd');

        if (!\in_array($value, $fields, true)) {
            $value = 'id';
            $this->app->setUserState("com_kunena.users_{$active}_list_ordering", $value);
        }

        $this->setState('list.ordering', $value);

        $value = $this->getUserStateFromRequest("com_kunena.users_{$active}_list_direction", 'filter_order_Dir', 'asc', 'word');

        if ($value != 'asc') {
            $value = 'desc';
        }

        $this->setState('list.direction', $value);

        $value = $this->app->getInput()->get('search', null, 'string');

        if (!empty($value) && $value != Text::_('COM_KUNENA_USRL_SEARCH')) {
            $this->setState('list.search', rtrim($value));
        }

        $usertype = $this->getCmd('usertype', 'all');
        $this->setState('userlist.usertype', $usertype);
    }
}
