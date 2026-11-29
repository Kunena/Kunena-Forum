<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Joomla
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Kunena\Joomla\Helper;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Access\KunenaAccessAbstract;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use StdClass;

/**
 * Kunena Access Control for Joomla 4.0
 *
 * @since   Kunena 6.0
 */
class KunenaAccessJoomla extends KunenaAccessAbstract
{
    /**
     * @var     array  User ids by group ("recursive|groupid" => int[]) which were already loaded in this request.
     * @since   Kunena 8.0
     */
    protected array $groupUsers = [];

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected static mixed $viewLevels = null;

    /**
     * Get list of supported access types.
     *
     * List all access types you want to handle. All names must be less than 20 characters.
     * Examples: joomla.level, mycomponent.groups, mycomponent.vipusers
     *
     * @return  array    Supported access types.
     * @since   Kunena 6.0
     */
    public function getAccessTypes(): array
    {
        return ['joomla.level', 'joomla.group'];
    }

    /**
     * Get access groups for the selected category.
     *
     * @param   KunenaCategory  $category  Category
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getCategoryAccess(KunenaCategory $category)
    {
        $list = [];

        if ($category->accesstype == 'joomla.group') {
            $groupname  = (string) $this->getGroupName($category->accesstype, $category->pubAccess);
            $accessname = Text::sprintf($category->pubRecurse ? 'COM_KUNENA_A_GROUP_X_PLUS' : 'COM_KUNENA_A_GROUP_X_ONLY', $groupname ? Text::_((string) $groupname) : Text::_('COM_KUNENA_NOBODY'));

            $list["joomla.group.{$category->pubAccess}"] = [
                'type'  => 'joomla.group',
                'id'    => $category->pubAccess,
                'alias' => $accessname,
                'title' => $accessname,
            ];

            $groupname = (string) $this->getGroupName((string) $category->accesstype, (string) $category->adminAccess);

            if ($groupname && $category->pubAccess != $category->adminAccess) {
                $accessname                                    = Text::sprintf($category->adminRecurse ? 'COM_KUNENA_A_GROUP_X_PLUS' : 'COM_KUNENA_A_GROUP_X_ONLY', Text::_((string) $groupname));
                $list["joomla.group.{$category->adminAccess}"] = [
                    'type'  => 'joomla.group',
                    'id'    => $category->adminAccess,
                    'alias' => $accessname,
                    'title' => $accessname,
                ];
            }
        } else {
            $groupname                                = (string) $this->getGroupName($category->accesstype, $category->access);
            $list["joomla.level.{$category->access}"] = [
                'type'  => 'joomla.level',
                'id'    => $category->access,
                'alias' => $groupname,
                'title' => $groupname,
            ];
        }

        return $list;
    }

    /**
     * Get group name in selected access type.
     *
     * @param   string    $accesstype  Access type.
     * @param   int|null  $id          Group id.
     *
     * @return  string|null|array
     *
     * @since   Kunena 6.0
     */
    public function getGroupName(string $accesstype, $id = null)
    {
        static $groups = [];

        if (!isset($groups[$accesstype])) {
            // Cache all group names.
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select('id, title');

            if ($accesstype == 'joomla.group') {
                $query->from($db->quoteName('#__usergroups'));
                $db->setQuery($query);
            } elseif ($accesstype == 'joomla.level') {
                $query->from($db->quoteName('#__viewlevels'));
                $db->setQuery($query);
            } else {
                return '';
            }

            $groups[$accesstype] = $db->loadObjectList('id');
        }

        if ($id !== null) {
            return isset($groups[$accesstype][$id]) ? $groups[$accesstype][$id]->title : Text::_('COM_KUNENA_NOBODY');
        }

        return $groups[$accesstype];
    }

    /**
     * Get HTML list of the available groups
     *
     * @param   string|null     $accesstype  Access type.
     * @param   KunenaCategory  $category    Group id.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAccessOptions($accesstype, KunenaCategory $category): array
    {
        $html = [];

        if (!$accesstype || $accesstype == 'joomla.level') {
            $html['joomla-level']['access'] = [
                'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_LEVEL_TITLE'),
                'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_LEVEL_DESC') . '<br /><br />' . Text::_('PLG_KUNENA_JOOMLA_ACCESS_LEVEL_DESC_J25'),
                'input' => HTMLHelper::_('access.assetgrouplist', 'access', $category->accesstype == 'joomla.level' ? $category->access : 1, ['class' => 'form-select', 'size' => 3]),
            ];

            if (!$category->isSection()) {
                $html['joomla-level']['post']  = [
                    'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUPS_POST_TITLE'),
                    'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUPS_POST_DESC'),
                    // An empty value first: a list without a choice is not sent, and the defaults (Registered, Manager, Super
                    // Users) came back, so nobody could be refused.
                    'input' => '<input type="hidden" name="params-joomla-level[access_post][]" value="">' . HTMLHelper::_(
                        'access.usergroup',
                        'params-joomla-level[access_post][]',
                        $category->params->get('access_post', [2, 6, 8]),
                        'multiple="multiple" class="inputbox form-select" size="10"',
                        false
                    ),
                ];
                $html['joomla-level']['reply'] = [
                    'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUPS_REPLY_TITLE'),
                    'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUPS_REPLY_DESC'),
                    // An empty value first: a list without a choice is not sent, and the defaults (Registered, Manager, Super
                    // Users) came back, so nobody could be refused.
                    'input' => '<input type="hidden" name="params-joomla-level[access_reply][]" value="">' . HTMLHelper::_(
                        'access.usergroup',
                        'params-joomla-level[access_reply][]',
                        $category->params->get('access_reply', [2, 6, 8]),
                        'multiple="multiple" class="inputbox form-select" size="10"',
                        false
                    ),
                ];
            }
        }

        if (!$accesstype || $accesstype == 'joomla.group') {
            $yesno    = [];
            $yesno[]  = HTMLHelper::_('select.option', 0, Text::_('COM_KUNENA_NO'));
            $yesno[]  = HTMLHelper::_('select.option', 1, Text::_('COM_KUNENA_YES'));

            $html['joomla-group']['pubAccess'] = [
                'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_PRIMARY_TITLE'),
                'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_PRIMARY_DESC') . '<br /><br />' .
                    Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_PRIMARY_DESC2') . '<br /><br />' .
                    Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_PRIMARY_HINT_DESC'),
                // One group (the column is one number): with "multiple" a choice of several kept only the last one.
                'input' => HTMLHelper::_('access.usergroup', 'pubAccess', $category->pubAccess, 'class="form-select" size="10"', false),
            ];

            $html['joomla-group']['pubRecurse']  = [
                'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_PRIMARY_CHILDS_TITLE'),
                'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_PRIMARY_CHILDS_DESC'),
                'input' => HTMLHelper::_('select.genericlist', $yesno, 'pubRecurse', 'class="form-select" size="1"', 'value', 'text', $category->pubRecurse),
            ];
            $html['joomla-group']['adminAccess'] = [
                'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_SECONDARY_TITLE'),
                'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_SECONDARY_DESC') . '<br /><br />' .
                    Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_SECONDARY_DESC2') . '<br /><br />' .
                    Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_SECONDARY_HINT_DESC'),
                // One group (the column is one number): with "multiple" a choice of several kept only the last one.
                'input' => HTMLHelper::_('access.usergroup', 'adminAccess', $category->adminAccess, 'class="form-select" size="10"', false),
            ];

            $html['joomla-group']['adminRecurse'] = [
                'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_SECONDARY_CHILDS_TITLE'),
                'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUP_SECONDARY_CHILDS_DESC'),
                'input' => HTMLHelper::_('select.genericlist', $yesno, 'adminRecurse', 'class="form-select" size="1"', 'value', 'text', $category->adminRecurse),
            ];

            if (!$category->isSection()) {
                $html['joomla-group']['post']  = [
                    'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUPS_POST_TITLE'),
                    'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUPS_POST_DESC'),
                    // An empty value first: a list without a choice is not sent, and the defaults (Registered, Manager, Super
                    // Users) came back, so nobody could be refused.
                    'input' => '<input type="hidden" name="params-joomla-group[access_post][]" value="">' . HTMLHelper::_(
                        'access.usergroup',
                        'params-joomla-group[access_post][]',
                        $category->params->get('access_post', [2, 6, 8]),
                        'multiple="multiple" class="form-select" multiple size="10"',
                        false
                    ),
                ];
                $html['joomla-group']['reply'] = [
                    'title' => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUPS_REPLY_TITLE'),
                    'desc'  => Text::_('PLG_KUNENA_JOOMLA_ACCESS_GROUPS_REPLY_DESC'),
                    // An empty value first: a list without a choice is not sent, and the defaults (Registered, Manager, Super
                    // Users) came back, so nobody could be refused.
                    'input' => '<input type="hidden" name="params-joomla-group[access_reply][]" value="">' . HTMLHelper::_(
                        'access.usergroup',
                        'params-joomla-group[access_reply][]',
                        $category->params->get('access_reply', [2, 6, 8]),
                        'multiple="multiple" class="form-select" multiple size="10"',
                        false
                    ),
                ];
            }
        }

        return $html;
    }

    /**
     * Load moderators and administrators for listed categories.
     *
     * This function is used to add category administrators and moderators to listed categories. In addition
     * integration can also add global administrators (catid=0).
     *
     * Results may be cached.
     *
     * @param   array|null  $categories  List of categories, null = all.
     *
     * @return  array of (catid=>userid)
     *
     * @since   Kunena 6.0
     */
    public function loadCategoryRoles(?array $categories = null): array
    {
        $list = [];

        // Load the users of the groups of both actions with one query, instead of one query for each action.
        $groups = [];

        foreach (['core.admin', 'core.manage'] as $action) {
            foreach ($this->getActionGroups($action, 'com_kunena') as $ids) {
                $groups = array_merge($groups, $ids);
            }
        }

        // The moderator groups of the categories are loaded in the same query.
        $moderatorGroups = $this->getModeratorGroups();

        foreach ($moderatorGroups as $ids) {
            $groups = array_merge($groups, $ids);
        }

        $this->loadGroupUsers($groups, true);

        // Global administrators
        $admins = array_merge($this->getAuthorisedUsers('core.admin', 'com_kunena'), $this->getAuthorisedUsers('core.manage', 'com_kunena'));

        foreach ($admins as $userid) {
            $item              = new StdClass();
            $item->user_id     = (int) $userid;
            $item->category_id = 0;
            $item->role        = KunenaForum::ADMINISTRATOR;
            $list[]            = $item;
        }

        // The members of the moderator groups (and of their child groups) moderate the category.
        foreach ($moderatorGroups as $catid => $ids) {
            $users = [];

            foreach ($ids as $id) {
                $users = array_merge($users, $this->groupUsers['1|' . $id] ?? []);
            }

            foreach (array_unique($users) as $userid) {
                $item              = new StdClass();
                $item->user_id     = (int) $userid;
                $item->category_id = (int) $catid;
                $item->role        = KunenaForum::MODERATOR;
                $list[]            = $item;
            }
        }

        return $list;
    }

    /**
     * The moderator groups of all categories (the category parameter moderatorGroups), read with one query.
     *
     * The access of Kunena is not asked here: this runs while KunenaAccess is made.
     *
     * @return  array  Group ids by category id (category id => int[]), only for the categories which have groups.
     *
     * @since   Kunena 8.0
     */
    protected function getModeratorGroups(): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'params']))
            ->from($db->quoteName('#__kunena_categories'))
            ->where($db->quoteName('params') . ' LIKE ' . $db->quote('%moderatorGroups%'));
        $db->setQuery($query);

        $list = [];

        foreach ((array) $db->loadObjectList() as $row) {
            $params = json_decode((string) $row->params, true);
            $groups = \is_array($params) ? ($params['moderatorGroups'] ?? null) : null;
            $ids    = \is_array($groups) ? $groups : [];
            $ids    = array_values(array_unique(array_filter(array_map('intval', array_filter($ids, 'is_numeric')), static fn ($id) => $id > 0)));

            if ($ids) {
                $list[(int) $row->id] = $ids;
            }
        }

        return $list;
    }

    /**
     * Groups which are allowed or denied to do an action on an asset.
     *
     * @param   string       $action  action
     * @param   string|null  $asset   asset
     *
     * @return  array  ['allow' => group ids, 'deny' => group ids]
     *
     * @since   Kunena 8.0
     */
    protected function getActionGroups(string $action, $asset = null): array
    {
        $action = strtolower(preg_replace('#[\s\-]+#', '.', trim($action)));
        $asset  = strtolower(preg_replace('#[\s\-]+#', '.', trim((string) $asset)));

        // Default to the root asset node.
        if (empty($asset)) {
            $asset = 1;
        }

        // Get all asset rules
        $rules = Access::getAssetRules($asset, true);
        $data  = $rules->getData();

        // Get all action rules for the asset
        $groups = [];

        if (!empty($data[$action])) {
            $groups = $data[$action]->getData();
        }

        // Split groups into allow and deny list
        $allow = [];
        $deny  = [];

        foreach ($groups as $groupid => $access) {
            if ($access) {
                $allow[] = $groupid;
            } else {
                $deny[] = $groupid;
            }
        }

        return ['allow' => $allow, 'deny' => $deny];
    }

    /**
     * @param   string       $action  action
     * @param   string|null  $asset   asset
     *
     * @return  array
     * @since   Kunena 6.0
     */
    protected function getAuthorisedUsers(string $action, $asset = null): array
    {
        [$allow, $deny] = array_values($this->getActionGroups($action, $asset));

        // Get userids
        if ($allow) {
            // These users can do the action
            $allow = $this->getUsersByGroup($allow, true);
        }

        if ($deny) {
            // But these users have explicit deny for the action
            $deny = $this->getUsersByGroup($deny, true);
        }

        // Remove denied users from allowed users list
        return array_diff($allow, $deny);
    }

    /**
     * Method to return a list of user Ids contained in a Group (derived from Joomla 1.6)
     *
     * @param   int|array  $groupId    The group Id
     * @param   boolean    $recursive  Recursively include all child groups (optional)
     * @param   array      $inUsers    Only list selected users.
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    protected function getUsersByGroup($groupId, $recursive = false, $inUsers = []): array
    {
        // Get a database object.
        $db = Factory::getContainer()->get('DatabaseDriver');

        $rec = $recursive ? '>=' : '=';

        if (empty($groupId)) {
            return [];
        }

        if (\is_array($groupId)) {
            $groupId = implode(',', $groupId);
        }

        $inUsers = implode(',', $inUsers);

        if (!$inUsers) {
            // Without a filter of users: take them from the groups which are loaded once.
            $ids = array_values(array_unique(array_map('intval', explode(',', $groupId))));
            $this->loadGroupUsers($ids, (bool) $recursive);
            $users = [];

            foreach ($ids as $id) {
                $users = array_merge($users, $this->groupUsers[($recursive ? '1' : '0') . '|' . $id] ?? []);
            }

            return array_values(array_unique($users));
        }

        // First find the users contained in the group
        $query = $db->createQuery();
        $query->select('DISTINCT(user_id)')
            ->from($db->quoteName('#__usergroups', 'ug1'))
            ->innerJoin($db->quoteName('#__usergroups', 'ug2') . ' ON ug2.lft ' . $rec . ' ug1.lft AND ug1.rgt ' . $rec . ' ug2.rgt')
            ->innerJoin($db->quoteName('#__user_usergroup_map', 'm') . ' ON ug2.id = m.group_id')
            ->where('ug1.id IN ( ' . $groupId . ')');

        if ($inUsers) {
            $query->andWhere('user_id IN (' . $inUsers . ')');
        }

        $db->setQuery($query);

        $result = (array) $db->loadColumn();

        // Clean up any NULL values, just in case
        $result = ArrayHelper::toInteger($result);

        return $result;
    }

    /**
     * Load the user ids of groups (and of their child groups when recursive) with one query. Groups which were loaded before are not asked again.
     *
     * @param   array    $groupIds   Group ids.
     * @param   boolean  $recursive  Include the users of the child groups.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function loadGroupUsers(array $groupIds, bool $recursive): void
    {
        $prefix  = $recursive ? '1|' : '0|';
        $missing = [];

        foreach (array_unique(array_map('intval', $groupIds)) as $id) {
            if ($id > 0 && !isset($this->groupUsers[$prefix . $id])) {
                $missing[] = $id;
            }
        }

        if (!$missing) {
            return;
        }

        $db  = Factory::getContainer()->get('DatabaseDriver');
        $rec = $recursive ? '>=' : '=';

        $query = $db->createQuery();
        $query->select('DISTINCT ug1.id AS gid, m.user_id AS uid')
            ->from($db->quoteName('#__usergroups', 'ug1'))
            ->innerJoin($db->quoteName('#__usergroups', 'ug2') . ' ON ug2.lft ' . $rec . ' ug1.lft AND ug1.rgt ' . $rec . ' ug2.rgt')
            ->innerJoin($db->quoteName('#__user_usergroup_map', 'm') . ' ON ug2.id = m.group_id')
            ->where('ug1.id IN (' . implode(',', $missing) . ')');

        $db->setQuery($query);

        foreach ($missing as $id) {
            $this->groupUsers[$prefix . $id] = [];
        }

        foreach ((array) $db->loadObjectList() as $row) {
            $this->groupUsers[$prefix . (int) $row->gid][] = (int) $row->uid;
        }
    }

    /**
     * Authorise user actions in a category.
     *
     * Function returns a list of authorised actions. Missing actions are threaded as inherit.
     *
     * @param   KunenaCategory  $category  category
     * @param   int             $userid    userid
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getAuthoriseActions(KunenaCategory $category, int $userid): array
    {
        $category->params = new Registry($category->params);
        $groups           = (array) Access::getGroupsByUser($userid, true);
        $post             = array_intersect($groups, (array) $category->params->get('access_post', [2, 6, 8]));
        $reply            = array_intersect($groups, (array) $category->params->get('access_reply', [2, 6, 8]));

        return ['topic.create' => !empty($post), 'topic.reply' => !empty($reply), 'topic.post.reply' => !empty($reply)];
    }

    // Internal functions

    /**
     * Authorise list of categories.
     *
     * Function accepts array of id indexed \Kunena\Forum\Libraries\Forum\Category\Category objects and removes
     * unauthorised categories from the list.
     *
     * Results for the current user are saved into session.
     *
     * @param   int    $userid      User who needs the authorisation (null=current user, 0=visitor).
     * @param   array  $categories  List of categories in access type.
     *
     * @return  array where category ids are in the keys.
     *
     * @since   Kunena 6.0
     */
    public function authoriseCategories(int $userid, array $categories): array
    {
        // The logged in user is already loaded by Joomla, other users are loaded once.
        $user = KunenaUserHelper::getJoomlaUser($userid);

        $accesslevels = (array) $user->getAuthorisedViewLevels();
        $groups_r     = (array) Access::getGroupsByUser($user->id, true);
        $groups       = (array) Access::getGroupsByUser($user->id, false);

        $catlist = [];

        foreach ($categories as $category) {
            // Check against Joomla access level
            if ($category->accesstype == 'joomla.level') {
                if (\in_array($category->access, $accesslevels)) {
                    $catlist[$category->id] = $category->id;
                }
            }
            // Check against Joomla user group
            elseif ($category->accesstype == 'joomla.group') {
                $pubAccess   = \in_array($category->pubAccess, $category->pubRecurse ? $groups_r : $groups);
                // No secondary group when it is none or the primary group (the hint of the form: the same group disables it), as
                // getCategoryAccess() and authoriseUsers() take it: "Registered only" with the same secondary group and its default
                // "with the child groups" let the child groups of Registered read.
                $adminAccess = $category->adminAccess > 0 && $category->adminAccess != $category->pubAccess
                    && \in_array($category->adminAccess, $category->adminRecurse ? $groups_r : $groups);

                if ($pubAccess || $adminAccess) {
                    $catlist[$category->id] = $category->id;
                }
            }
        }

        return $catlist;
    }

    /**
     * Authorise list of userids to topic or category.
     *
     * @param   mixed  $topic    Category or topic.
     * @param   array  $userids  list(allow, deny).
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function authoriseUsers(KunenaDatabaseObject $topic, array $userids): array
    {
        $allow = $deny = [];

        if (empty($userids)) {
            return [$allow, $deny];
        }

        $category = $topic->getCategory();

        if ($category->accesstype == 'joomla.level') {
            // Check against Joomla access levels
            $groups = $this->getGroupsByViewLevel($category->access);
            $allow  = $this->getUsersByGroup($groups, true, $userids);
        } elseif ($category->accesstype == 'joomla.group') {
            if ($category->pubAccess <= 0) {
                return [$allow, $deny];
            }

            // Check against Joomla user groups
            $public = $this->getUsersByGroup($category->pubAccess, $category->pubRecurse, $userids);
            $admin  = $category->adminAccess && $category->adminAccess != $category->pubAccess ? $this->getUsersByGroup(
                $category->adminAccess,
                $category->adminRecurse,
                $userids
            ) : [];
            $allow  = array_merge($public, $admin);
        }

        return [$allow, $deny];
    }

    /**
     * Method to return a list of groups which have view level (derived from Joomla 1.6)
     *
     * @param   integer  $viewlevel  viewlevel
     *
     * @return    array    List of view levels for which the user is authorised.
     *
     * @since   Kunena 6.0
     */
    protected function getGroupsByViewLevel(int $viewlevel): array
    {
        // Only load the view levels once.
        if (empty(self::$viewLevels)) {
            // Get a database object.
            $db = Factory::getContainer()->get('DatabaseDriver');

            // Build the base query.
            $query = $db->createQuery();
            $query->select('id, rules');
            $query->from($db->quoteName('#__viewlevels'));

            // Set the query for execution.
            $db->setQuery($query);

            // Build the view levels array.
            foreach ($db->loadAssocList() as $level) {
                self::$viewLevels[$level['id']] = (array) json_decode($level['rules']);
            }
        }

        return isset(self::$viewLevels[$viewlevel]) ? self::$viewLevels[$viewlevel] : [];
    }
}
