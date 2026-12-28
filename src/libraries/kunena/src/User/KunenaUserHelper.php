<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\User;

\defined('_JEXEC') or die();

KunenaUserHelper::initialize();

use BadMethodCallException;
use Exception;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Joomla\Http\Http;
use Joomla\Http\Response;
use Joomla\Http\Transport\Stream as StreamTransport;
use Joomla\Utilities\ArrayHelper;
use Joomla\Utilities\IpHelper;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Throwable;

/**
 * Class \Kunena\Forum\Libraries\User\KunenaUserHelper
 *
 * @since   Kunena 4.0
 */
abstract class KunenaUserHelper
{
    /**
     * @var     array|KunenaUser[]
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * @var     array|KunenaUser[]
     * @since   Kunena 6.0
     */
    protected static array $_instances_name = [];

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected static mixed $_online = null;

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected static mixed $_online_status = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    protected static mixed $_lastid = null;

    /**
     * @var     int|null
     * @since   Kunena 6.0
     */
    protected static mixed $_total = null;

    /**
     * @var     array|null  The top posters, null before they are loaded.
     * @since   Kunena 6.0
     */
    protected static mixed $_topposters = null;

    /**
     * @var     KunenaUser|null
     * @since   Kunena 6.0
     */
    protected static mixed $_me = null;

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public static function cleanup(): void
    {
        self::$_instances      = [];
        self::$_instances_name = [];
    }

    /**
     * Returns the global \Kunena\Forum\Libraries\User\KunenaUser object, only creating it if it doesn't already exist.
     * The identifier only chooses the user (an id or a username): the object comes from the database, not from the identifier.
     *
     * @param   mixed  $identifier  The user to load - Can be an integer or string - If string, it is converted to ID
     *                              automatically.
     * @param   bool   $reload      Reload user from database.
     *
     * @return KunenaUser|null
     *
     * @throws Exception
     * @since   Kunena 6.0
     * @psalm-taint-escape input
     */
    public static function get($identifier = null, $reload = false): ?KunenaUser
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        if ($identifier === null || $identifier === false) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return self::$_me;
        }

        // A list is no user: an array in the request is the anonymous user.
        if (\is_array($identifier)) {
            $identifier = 0;
        }

        if ($identifier instanceof KunenaUser) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return $identifier;
        }

        // Find the user id
        if ($identifier instanceof User) {
            $id = (int) $identifier->id;
        } elseif (((string) (int) $identifier) === ((string) $identifier)) {
            // Ignore imported users, which haven't been mapped to Joomla (id<0).
            $id = (int) max($identifier, 0);
        } else {
            // Slow, don't use usernames!
            $id = (int) UserHelper::getUserId((string) $identifier);
        }

        // Always return fresh user if id is anonymous/not found
        if ($id === 0) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            $newUser         = new KunenaUser($id);
            $newUser->userid = $id;

            return $newUser;
        } elseif ($reload || empty(self::$_instances[$id])) {
            self::$_instances[$id] = new KunenaUser($id);

            // Preload avatar if configured.
            $avatars = KunenaFactory::getAvatarIntegration();
            $avatars->load([$id]);
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return self::$_instances[$id];
    }

    /**
     * @param   mixed   $id         The user to load - Can be an integer or string - If string, it is converted to ID
     *                              automatically.
     * @param   string  $name       Optionnal name of user if it doesn't exist
     *
     * @return KunenaUser|null
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function getAuthor($id, $name): ?KunenaUser
    {
        $id = (int) $id;

        // A user who is not there any more (deleted) is known by the name of the message: loadUsers() keeps him in memory without a
        // name, and he was given back so, so the lists of topics showed his posts without an author.
        if ($id && !empty(self::$_instances[$id]) && (self::$_instances[$id]->exists() || (string) self::$_instances[$id]->username !== '')) {
            return self::$_instances[$id];
        }

        // Only a visitor (or a deleted user) is known by his name: a member was kept so too, and the visitor who wrote with the same name
        // got the profile of the member, or the member the name without a profile.
        $user = self::get($id);

        if ($user->exists()) {
            return $user;
        }

        if (!empty(self::$_instances_name[$name])) {
            return self::$_instances_name[$name];
        }

        $user->username               = $user->name = $name;
        self::$_instances_name[$name] = $user;

        return $user;
    }

    /**
     * Method returns a list of users with their user groups.
     *
     * @param   array|null  $groupIds   List of Group Ids (null for all).
     * @param   array|null  $userIds    List of User Ids (null for all).
     * @param   boolean     $recursive  Recursively include all child groups (optional)
     *
     * @return  array
     *
     * @since   Kunena 5.0
     */
    public static function getGroupsForUsers(?array $groupIds = null, ?array $userIds = null, $recursive = false): array
    {
        // Check for bad calls.
        if (\is_null($userIds) && \is_null($groupIds)) {
            throw new BadMethodCallException(__CLASS__ . '::' . __FUNCTION__ . '(): Cannot load all groups for all users.');
        }

        // Check if there's anything to load.
        if ((\is_array($groupIds) && empty($groupIds)) || (\is_array($userIds) && empty($userIds))) {
            return [];
        }

        $recurs = $recursive ? ' >= ' : ' = ';

        // Find users and their groups.
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('m.*'))
            ->from($db->quoteName('#__usergroups', 'ug1'))
            ->innerJoin($db->quoteName('#__usergroups', 'ug2') . ' ON ' . $db->quoteName('ug2.lft') . $recurs . $db->quoteName('ug1.lft') . ' AND ' . $db->quoteName('ug1.rgt') . $recurs . $db->quoteName('ug2.rgt'))
            ->innerJoin($db->quoteName('#__user_usergroup_map', 'm') . ' ON ' . $db->quoteName('ug2.id') . ' = ' . $db->quoteName('m.group_id'));

        if ($groupIds) {
            $groupIds  = ArrayHelper::toInteger($groupIds);
            $groupList = implode(',', $groupIds);
            $query->where($db->quoteName('ug1.id') . ' IN (' . $groupList . ')');
        }

        if ($userIds) {
            $userIds  = ArrayHelper::toInteger($userIds);
            $userList = implode(',', $userIds);
            $query->where($db->quoteName('user_id') . ' IN (' . $userList . ')');
        }

        $db->setQuery($query);
        $results = (array) $db->loadObjectList();
        $list    = [];

        // Make sure that we list all given users (if provided).
        if ($userIds) {
            foreach ($userIds as $userId) {
                $list[$userId] = [];
            }
        }

        // Fill up the user groups.
        foreach ($results as $result) {
            $list[$result->user_id][$result->group_id] = $result->group_id;
        }

        return $list;
    }

    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getLastId(): int
    {
        // The newest member whom the forum shows: not a blocked account (a spammer whom the administrator blocked, an account which
        // was never activated) and not a Super User whom the user list hides, as the lists of the top posters. It was the last id of
        // the users which the setting of the count takes, blocked accounts included.
        if (self::$_lastid === null) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->select('MAX(' . $db->quoteName('id') . ')')
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('block') . ' = 0');

            if (KunenaFactory::getConfig()->superAdminUserlist && ($filter = Access::getUsersByGroup(8))) {
                $query->where($db->quoteName('id') . ' NOT IN (' . implode(',', array_map('intval', $filter)) . ')');
            }

            try {
                self::$_lastid = (int) $db->setQuery($query)->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return (int) self::$_lastid;
    }

    /**
     * Get the number of users online
     *
     * @return  array
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getOnlineCount(): array
    {
        static $counts = null;

        if ($counts === null) {
            $app    = Factory::getApplication();
            $config = KunenaFactory::getConfig();
            $db     = Factory::getContainer()->get('DatabaseDriver');
            $query  = $db->createQuery();
            $query->select('COUNT(*)')
                ->from($db->quoteName('#__session'))
                ->where($db->quoteName('client_id') . ' = 0')
                ->where($db->quoteName('userid') . ' = 0');

            if ($config->showSessionType == 2 && $config->showSessionStartTime != 0) {
                // Calculate x minutes by using Kunena setting.
                $time = Factory::getDate()->toUnix() - $config->showSessionStartTime;
                $query->where($db->quoteName('time') . ' > ' . $db->quote($time));
            } elseif ($config->showSessionType > 0) {
                // Calculate Joomla session expiration point.
                $time = Factory::getDate()->toUnix() - ($app->get('lifetime', 15) * 60);
                $query->where($db->quoteName('time') . ' > ' . $db->quote($time));
            }

            $db->setQuery($query);

            $count = 0;

            try {
                $count = $db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }

            $counts          = [];
            $counts['user']  = \count(self::getOnlineUsers());
            $counts['guest'] = $count;
        }

        return $counts;
    }

    /**
     * Get the list of users online by giving list of userid
     * The current user is always included: they are on the forum right now, whatever their session says.
     *
     * @return array|null
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function getOnlineUsers(): ?array
    {
        if (self::$_online === null) {
            $app    = Factory::getApplication();
            $config = KunenaFactory::getConfig();
            $db     = Factory::getContainer()->get('DatabaseDriver');
            $query  = $db->createQuery();
            $query->select('userid, MAX(time) AS time')
                ->from($db->quoteName('#__session'))
                ->where($db->quoteName('client_id') . ' = 0')
                ->where($db->quoteName('userid') . ' > 0')
                ->group($db->quoteName('userid'))
                ->order($db->quoteName('time') . ' DESC');

            if ($config->showSessionType == 2 && $config->showSessionStartTime != 0) {
                // Calculate x minutes by using Kunena setting.
                $time = Factory::getDate()->toUnix() - $config->showSessionStartTime;
                $query->where($db->quoteName('time') . ' > ' . $db->quote($time));
            } elseif ($config->showSessionType > 0) {
                // Calculate Joomla session expiration point.
                $time = Factory::getDate()->toUnix() - ($app->get('lifetime', 15) * 60);
                $query->where($db->quoteName('time') . ' > ' . $db->quote($time));
            }

            $db->setQuery($query);

            self::$_online = [];

            try {
                self::$_online = (array) $db->loadObjectList('userid');
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }

            $me = self::getMyself();

            // The current user is on the forum right now, even when their session row is older than the limit.
            if ($me && $me->userid > 0 && !isset(self::$_online[$me->userid])) {
                self::$_online = [$me->userid => (object) ['userid' => $me->userid, 'time' => Factory::getDate()->toUnix()]] + self::$_online;
            }
        }

        return self::$_online;
    }

    /**
     * Returns the status of a user. If as session exists, we can return the type of status the user set.
     * The current user always gets the status they set: they are on the forum right now, whatever their session says.
     *
     * @param   mixed  $user  The user object to get the status
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getStatus($user)
    {
        $config = KunenaFactory::getConfig();
        $status = $config->userStatus;

        if (!$status) {
            return false;
        }

        $user   = self::get($user);
        $online = false;
        $me     = self::getMyself();

        if (\intval($user->userid) > 0 && $me && $user->userid == $me->userid) {
            return (int) $user->status;
        }

        if (\intval($user->userid) > 0) {
            // First check if the user is actually has an active session regardless of the status the user set
            if (self::$_online === null) {
                self::getOnlineUsers();
            }

            // Online as in the list of who is online, which has the limit of the settings ("Show the sessions" of the last N
            // seconds, or of the session lifetime of Joomla): with its own limit (the lifetime of Joomla) a member of the list was
            // "Offline" on his profile and his posts. Only "all the sessions" (no limit in the list) keeps the lifetime here.
            $online = isset(self::$_online[$user->userid])
                && ($config->showSessionType > 0 || self::$_online[$user->userid]->time > time() - Factory::getApplication()->get('lifetime', 15) * 60);
        }

        if (!$online || ($user->status == 3 && !$user->isMyself() && !self::getMyself()->isModerator())) {
            return -1;
        }

        if (self::$_online[$user->userid]->time < time() - 30) {
            return 1;
        }

        return $user->status;
    }

    /**
     * @param   int  $limit  limit
     *
     * @return array|null
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function getTopPosters($limit = 0): ?array
    {
        $limit = $limit ? $limit : KunenaFactory::getConfig()->popUserCount;

        if (self::$_topposters === null || \count(self::$_topposters) < $limit) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select($db->quoteName(['u.id', 'ku.posts'], [null, 'count']));
            $query->from($db->quoteName(['#__kunena_users'], ['ku']));
            $query->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('ku.userid'));
            $query->where($db->quoteName('ku.posts') . ' > 0');
            // Not the users who are blocked in Joomla (a banned spammer with many posts was a top poster of the statistics).
            $query->where($db->quoteName('u.block') . ' = 0');
            $query->order($db->quoteName('ku.posts') . ' DESC');

            if (KunenaFactory::getConfig()->superAdminUserlist && ($filter = Access::getUsersByGroup(8))) {
                $query->where($db->quoteName('u.id') . ' NOT IN (' . implode(',', array_map('intval', $filter)) . ')');
            }

            $query->setLimit($limit);
            $db->setQuery($query);

            self::$_topposters = [];

            try {
                self::$_topposters = (array) $db->loadObjectList();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return self::$_topposters;
    }

    /**
     * The number of the users, as the configuration counts them.
     *
     * @param   bool  $asList  As the user list shows them: without the Super Users when the forum hides them in the list ("Total
     *                         members" of the statistics said one more than its list). The dashboard of the backend counts them.
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getTotalCount(bool $asList = false): int
    {
        $hidden = $asList && KunenaFactory::getConfig()->superAdminUserlist ? array_map('intval', Access::getUsersByGroup(8)) : [];
        $key    = $hidden ? 'list' : 'all';

        if (!\is_array(self::$_total)) {
            self::$_total = [];
        }

        if (!isset(self::$_total[$key])) {
            $db     = Factory::getContainer()->get('DatabaseDriver');
            $config = KunenaFactory::getConfig();

            if ($config->userlistCountUsers == '1') {
                $where = '(' . $db->quoteName('block') . ' = 0 OR activation="")';
            } elseif ($config->userlistCountUsers == '2') {
                $where = '(' . $db->quoteName('block') . ' = 0 AND activation="")';
            } elseif ($config->userlistCountUsers == '3') {
                $where = $db->quoteName('block') . ' = 0';
            } else {
                $where = '1';
            }

            $query = $db->createQuery();
            $query->select('COUNT(*)')
                ->from($db->quoteName('#__users'))
                ->where($where);

            if ($hidden) {
                $query->where($db->quoteName('id') . ' NOT IN (' . implode(',', $hidden) . ')');
            }

            $db->setQuery($query);
            self::$_total[$key] = 0;

            try {
                self::$_total[$key] = (int) $db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return self::$_total[$key];
    }

    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getTotalRanks(): int
    {
        $total = 0;
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_ranks'));
        $db->setQuery($query);

        try {
            $total = $db->setQuery($query)->loadResult();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return (int) $total;
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function initialize(): void
    {
        // Get the user ide for the current user, note that when run from the cli we need to set it to 0 as cli cannot handle user methods like getIdentity()
        $id        = Factory::getApplication()->getIdentity()->id ?? 0;
        self::$_me = self::$_instances[$id] = new KunenaUser($id);

        // Initialize avatar if configured.
        $avatars = KunenaFactory::getAvatarIntegration();
        $avatars->load([$id]);
    }

    /**
     * @param   array  $userids  userids
     *
     * @return  array
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function loadUsers(array $userids = []): array
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        // Make sure that userids are unique and that indexes are correct
        $e_userids = [];
        $members   = [];
        $missing   = [];

        foreach ($userids as $userid) {
            // Ignore guests and imported users, which haven't been mapped to Joomla (id<0).
            if ($userid > 0) {
                $members[(int) $userid] = (int) $userid;

                if (empty(self::$_instances[$userid])) {
                    $e_userids[(int) $userid] = (int) $userid;
                }
            }
        }

        if (!empty($e_userids)) {
            $userlist = implode(',', $e_userids);

            $db = Factory::getContainer()->get('DatabaseDriver');

            $query = $db->createQuery();
            $query->select('u.name, u.username, u.email, u.block AS blocked, u.registerDate, u.lastvisitDate, u.params AS joomlaParams, ku.*, u.id AS userid')
                ->from($db->quoteName('#__users', 'u'))
                ->leftJoin($db->quoteName('#__kunena_users') . ' AS ' . $db->quoteName('ku') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('ku.userid'))
                ->where($db->quoteName('u.id') . ' IN (' . $userlist . ')');
            $db->setQuery($query);

            $results = [];

            try {
                $results = (array) $db->loadAssocList();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }

            foreach ($results as $user) {
                // The Joomla parameters (timezone) are kept apart, they are no part of the Kunena user.
                self::$joomlaParams[(int) $user['userid']] = $user['joomlaParams'];
                unset($user['joomlaParams']);

                $instance = new KunenaUser(false);
                $instance->bind($user);
                $instance->exists(isset($user['posts']));
                self::$_instances[$instance->userid] = $instance;
            }

            // A user who is not there (deleted, or an id of a link) is known as one who does not exist, as get() makes him: get()
            // would read him again with a query of its own. He is no user of the list which this load gives back.
            foreach ($e_userids as $id) {
                if (empty(self::$_instances[$id])) {
                    $instance         = new KunenaUser(false);
                    $instance->userid = $id;
                    $instance->exists(false);
                    self::$_instances[$id] = $instance;
                    $missing[$id]          = true;
                }
            }

            // Preload avatars if configured
            $avatars = KunenaFactory::getAvatarIntegration();
            $avatars->load($e_userids);
        }

        // The display names (a custom field of the Joomla users) of all the users come with one query, also of the users which
        // were loaded before without their name (the current user): else each of them costs a query of its own later. The name
        // of the current user is on every page (the menu, the links to his profile): it comes with the first batch too.
        if ($members) {
            if (self::$_me instanceof KunenaUser && self::$_me->userid > 0) {
                $members[(int) self::$_me->userid] = (int) self::$_me->userid;
            }

            KunenaUserName::preload($members);
        }

        $list = [];

        foreach ($userids as $userid) {
            if (isset(self::$_instances[$userid]) && !isset($missing[(int) $userid])) {
                $list[$userid] = self::$_instances[$userid];
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $list;
    }

    /**
     * The Joomla parameters (JSON) of the users, as far as they were loaded together with the users.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected static array $joomlaParams = [];

    /**
     * Keep the Joomla parameters of a user which are loaded with the user, so they are not read again.
     *
     * @param   int          $id      The user.
     * @param   string|null  $params  The parameters (json).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function cacheJoomlaParams(int $id, ?string $params): void
    {
        if ($id > 0 && !\array_key_exists($id, self::$joomlaParams)) {
            self::$joomlaParams[$id] = $params;
        }
    }

    /**
     * A value of the Joomla parameters of a user (read like the timezone: with the users or with a small query).
     *
     * @param   int     $id       The user.
     * @param   string  $key      The key of the parameter.
     * @param   mixed   $default  The value when the user has none.
     *
     * @return  mixed
     *
     * @since   Kunena 8.0
     */
    public static function getJoomlaParam(int $id, string $key, $default = null)
    {
        $identity = Factory::getApplication()->getIdentity();

        if ($identity && $id && $identity->id == $id) {
            return $identity->getParam($key, $default);
        }

        if (!\array_key_exists($id, self::$joomlaParams)) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);

            self::$joomlaParams[$id] = $db->setQuery($query)->loadResult();
        }

        $params = json_decode((string) self::$joomlaParams[$id], true);

        return \is_array($params) && isset($params[$key]) ? $params[$key] : $default;
    }

    /**
     * The language of the e-mails to a user: the one stored by the forum (at his login), else the one of his Joomla account, else the default
     * language of the site. Without a stored language (he did not log in since the update to 8.0) he got his e-mails in the language of
     * whoever sent them: the member who posted, or the administrator whose page ran the scheduled tasks.
     *
     * @param   KunenaUser  $user  The user.
     *
     * @return  string  The tag, empty when it is not known.
     *
     * @since   Kunena 8.0
     */
    public static function getMailLanguage(KunenaUser $user): string
    {
        $language = (string) ($user->language ?? '');

        if ($language === '' && (int) $user->userid > 0) {
            $language = (string) self::getJoomlaParam((int) $user->userid, 'language', '');
        }

        if ($language === '') {
            try {
                $language = (string) ComponentHelper::getParams('com_languages')->get('site', '');
            } catch (Throwable) {
                // The language of the request.
            }
        }

        return $language;
    }

    /**
     * Get the Joomla user, loaded only once per request. The logged in user is reused as it is.
     *
     * Only for reading: a user which is going to be changed should be loaded with the UserFactory.
     *
     * @param   int  $id  Joomla user id.
     *
     * @return  User
     *
     * @since   Kunena 8.0
     */
    public static function getJoomlaUser(int $id): User
    {
        static $users = [];

        $identity = Factory::getApplication()->getIdentity();

        if ($identity && $id && $identity->id == $id) {
            return $identity;
        }

        return $users[$id] ??= Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($id);
    }

    /**
     * @return KunenaUser|null
     *
     * @since   Kunena 6.0
     */
    public static function getMyself(): ?KunenaUser
    {
        return self::$_me;
    }

    /**
     * Make another user the current user, for the code which acts for him (the task which publishes his scheduled reply).
     *
     * @param   KunenaUser|null  $user  The user.
     *
     * @return  KunenaUser|null  The current user until now, to put him back.
     *
     * @since   Kunena 8.0
     */
    public static function setMyself(?KunenaUser $user): ?KunenaUser
    {
        $previous  = self::$_me;
        self::$_me = $user;

        return $previous;
    }

    /**
     * The timezone which a user has chosen in his Joomla account. Loading the whole Joomla user for it would take
     * two queries (the user and its groups): the parameters come with the users which were loaded in one query, or are
     * read with a small query of their own.
     *
     * @param   int          $id       The user.
     * @param   string|null  $default  The timezone if the user has not chosen one.
     *
     * @return  string|null
     *
     * @since   Kunena 8.0
     */
    public static function getTimezone(int $id, ?string $default = null): ?string
    {
        $identity = Factory::getApplication()->getIdentity();

        if ($identity && $id && $identity->id == $id) {
            return $identity->getParam('timezone', $default);
        }

        if (!\array_key_exists($id, self::$joomlaParams)) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery()
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);

            self::$joomlaParams[$id] = $db->setQuery($query)->loadResult();
        }

        $params = json_decode((string) self::$joomlaParams[$id], true);

        return \is_array($params) && !empty($params['timezone']) ? (string) $params['timezone'] : $default;
    }

    /**
     * Return the IP used by the user
     *
     * @return  string
     *
     * @since   Kunena 6
     */
    public static function getUserIp(): string
    {
        // An IP address or nothing: behind a load balancer (an option of Joomla) the address comes from the header
        // X-Forwarded-For, which the visitor writes himself (a text with markup was kept with the posts).
        $ip = trim((string) IpHelper::getIp());

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
    }

    /**
     * Return is the user IP is ipv6 or not
     *
     * @param   string  $ip  ip
     *
     * @return  boolean
     *
     * @since   Kunena 6
     */
    public static function isIPv6(string $ip): bool
    {
        return IpHelper::isIPv6($ip);
    }

    /**
     * Count the posts of the users again from their topics.
     *
     * @param   int[]  $userids  Only these users (the users of one topic), all the users when empty.
     *
     * @return  boolean|integer
     *
     * @since   Kunena 5.1
     *
     * @throws  Exception
     */
    public static function recount(array $userids = [])
    {
        $db      = Factory::getContainer()->get('DatabaseDriver');
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));

        // Update user post count
        // Create the SELECT query for user post counts
        $selectQuery = $db->createQuery();
        $selectQuery->select($db->quoteName('user_id') . ' AS ' . $db->quoteName('userid'))
            ->select('SUM(' . $db->quoteName('posts') . ') AS ' . $db->quoteName('posts'))
            ->select(KunenaUser::getDefaultBirthdateChoice() . ' AS ' . $db->quoteName('displayAgeBirthdate'))
            ->from($db->quoteName('#__kunena_user_topics'))
            // Only users of Joomla get a profile: a deleted user keeps his posts, and the recount made his profile again.
            ->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('user_id'))
            ->group($db->quoteName('user_id'));

        if ($userids) {
            $selectQuery->where($db->quoteName('user_id') . ' IN (' . implode(',', $userids) . ')');
        }

        // Create the INSERT query using the SELECT query
        $query = $db->createQuery();
        $query->insert($db->quoteName('#__kunena_users'))
            ->columns([$db->quoteName('userid'), $db->quoteName('posts'), $db->quoteName('displayAgeBirthdate')])
            ->values($selectQuery);

        $query = (string) $query . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('posts') . '=VALUES(' . $db->quoteName('posts') . ')';
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $affected = $db->getAffectedRows();

        // A user who has no topics any more (his last topic was removed for ever) is not in the count above: his posts are 0.
        self::recountPostsNull($userids);

        // The users which this request has loaded get the number which is stored now. They kept the old one, and a later save
        // of one of them wrote it back: the clean-up of a user (his posts deleted for good, then his profile emptied or a ban)
        // left him with all the posts he no longer had.
        $cached = array_filter(
            $userids ? array_intersect_key(self::$_instances, array_flip($userids)) : self::$_instances,
            static fn ($user): bool => $user instanceof KunenaUser && (int) $user->userid > 0
        );

        if ($cached) {
            $query = $db->createQuery()
                ->select($db->quoteName(['userid', 'posts']))
                ->from($db->quoteName('#__kunena_users'))
                ->whereIn($db->quoteName('userid'), array_map('intval', array_keys($cached)));

            try {
                foreach ((array) $db->setQuery($query)->loadAssocList('userid', 'posts') as $userid => $posts) {
                    if (isset($cached[$userid])) {
                        $cached[$userid]->posts = (int) $posts;
                    }
                }
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $affected;
    }

    /**
     * @return  boolean|integer
     *
     * @since   Kunena 5.1
     *
     * @throws  Exception
     */
    public static function recountBanned()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        // Update banned state of the users who have bans: the latest expiration of their bans, a subquery of each user (an update
        // joined to a derived table failed with a syntax error on MariaDB 10.11, issue #10344)
        $latest = $db->createQuery();
        $latest->select('MAX(' . $db->quoteName('b.expiration') . ')')
            ->from($db->quoteName('#__kunena_users_banned', 'b'))
            ->where($db->quoteName('b.userid') . ' = ' . $db->quoteName('u.userid'));

        $banned = $db->createQuery();
        $banned->select($db->quoteName('userid'))
            ->from($db->quoteName('#__kunena_users_banned'));

        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_users', 'u'))
            ->set($db->quoteName('u.banned') . ' = (' . $latest . ')')
            ->where($db->quoteName('u.userid') . ' IN (' . $banned . ')');
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return $db->getAffectedRows();
    }

    /**
     * The users which this request has loaded get the number of thank yous which is stored now: a later save of one of them wrote the
     * old number back (the clean-up of a user deletes his posts for good, then empties his profile or bans him).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public static function refreshThankyou(): void
    {
        $cached = array_filter(self::$_instances, static fn ($user): bool => $user instanceof KunenaUser && (int) $user->userid > 0);

        if (!$cached) {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['userid', 'thankyou']))
            ->from($db->quoteName('#__kunena_users'))
            ->whereIn($db->quoteName('userid'), array_map('intval', array_keys($cached)));

        try {
            foreach ((array) $db->setQuery($query)->loadAssocList('userid', 'thankyou') as $userid => $thankyou) {
                if (isset($cached[$userid])) {
                    $cached[$userid]->thankyou = (int) $thankyou;
                }
            }
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }
    }

    /**
     * @param   int[]  $userids  Only these users, all the users when empty.
     *
     * @return  boolean|integer
     *
     * @since   Kunena 5.1
     *
     * @throws  Exception
     */
    public static function recountPostsNull(array $userids = [])
    {
        $db      = Factory::getContainer()->get('DatabaseDriver');
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));

        // If user has no user_topics, set posts into 0
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_users', 'u'))
            ->leftJoin($db->quoteName('#__kunena_user_topics', 'ut') . ' ON ' . $db->quoteName('ut.user_id') . ' = ' . $db->quoteName('u.userid'))
            ->set($db->quoteName('u.posts') . ' = 0')
            ->where($db->quoteName('ut.user_id') . ' IS NULL');

        if ($userids) {
            $query->where($db->quoteName('u.userid') . ' IN (' . implode(',', $userids) . ')');
        }
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return $db->getAffectedRows();
    }

    /**
     * Save a value in the Joomla parameters of a user (null removes it).
     *
     * @param   int     $id     The user.
     * @param   string  $key    The key of the parameter.
     * @param   mixed   $value  The value.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function setJoomlaParam(int $id, string $key, $value): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__users'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $params = json_decode((string) $db->setQuery($query)->loadResult(), true);
        $params = \is_array($params) ? $params : [];

        if ($value === null) {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
        }

        $json   = json_encode($params);
        $update = $db->createQuery()
            ->update($db->quoteName('#__users'))
            ->set($db->quoteName('params') . ' = :params')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':params', $json)
            ->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($update)->execute();

        self::$joomlaParams[$id] = $json;
    }

    /**
     * The reason why StopForumSpam refused a report. It gives one reason in a paragraph (which may have attributes or span lines). It is
     * text of another site, so it is shown without its tags and escaped.
     *
     * @param   string  $body    The answer.
     * @param   int     $status  Its HTTP status, 0 without an answer.
     *
     * @return  string  HTML.
     *
     * @since   Kunena 8.0
     */
    public static function getStopForumSpamReason(string $body, int $status): string
    {
        $reasons = [];
        preg_match('/<p\b[^>]*>(.*?)<\/p>/is', $body, $reasons);
        $reason = isset($reasons[1]) ? trim(strip_tags($reasons[1])) : '';

        return $reason !== '' ? htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') : ($status ? 'HTTP ' . $status : 'no answer');
    }

    /**
     * Method to send data about spammer or to check if user is blacklisted in stopforumspam database
     *
     * @param   array   $data  With username, ip, email, api key, evidence
     * @param   string  $type  Add ou just call api
     *
     * @return  boolean|Response  The answer of the service (check its code), false if the type is unknown.
     *
     * @since   Kunena 6
     *
     * @throws Exception
     */
    public static function storeCheckStopforumspam(array $data, string $type)
    {
        $options = [];

        try {
            $transport = new StreamTransport($options);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }

        // Create a 'stream' transport.
        $http = new Http($options, $transport);

        // A private, local or reserved address (a test site, a proxy which hides the address of the visitor) tells the service
        // nothing about a spammer: a report with it is refused (and would report the network of the site), a check leaves it out.
        // In the debug mode of Kunena it is sent, to test the reports on a local site.
        $public = filter_var((string) ($data['ip'] ?? ''), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            || KunenaFactory::getConfig()->debug;

        if ($type == 'add') {
            if (!$public) {
                throw new Exception(Text::_('COM_KUNENA_REPORTSPAM_PRIVATE_IP'));
            }

            $datatosend = ['username' => $data['username'], 'ip_addr' => $data['ip'], 'email' => $data['email'], 'api_key' => $data['stopForumSpamKey'], 'evidence' => $data['evidence']];

            $response = $http->post('https://www.stopforumspam.com/add', $datatosend);
        } elseif ($type == 'api') {
            $datatosend = ['username' => $data['username'], 'ip_addr' => $data['ip'], 'email' => $data['email']];

            if (!$public) {
                unset($datatosend['ip_addr']);
            }

            $response = $http->post('https://www.stopforumspam.com/api', $datatosend);
        } else {
            return false;
        }

        if ($response->getStatusCode() == 200) {
            if (KunenaFactory::getConfig()->logModeration) {
                $log = KunenaLog::LOG_USER_REPORT_STOPFORUMSPAM;

                KunenaLog::log(
                    KunenaLog::TYPE_ACTION,
                    $log,
                    [
                        'user_ip_reported'  => $data['ip'],
                        'username_reported' => $data['username'],
                        'email_reported'    => $data['email'],
                    ],
                    null,
                    null,
                    // Whom the entry is of: the removal of his data (the privacy tools) deletes it.
                    empty($data['userid']) ? null : self::get((int) $data['userid'])
                );
            }
        }

        // Return the answer also when it is not a success, so the caller can show the reason.
        return $response;
    }
}
