<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Message.Thankyou
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Message\Thankyou;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena Forum Message Thank You Helper Class
 *
 * @since 2.0
 */
abstract class KunenaMessageThankyouHelper
{
    /**
     * @var     KunenaMessageThankyou[]
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * The answers of claimReward() in this request, by user and message.
     *
     * @var     array<string, bool>
     * @since   Kunena 8.0
     */
    protected static array $rewards = [];

    /**
     * Cleanup
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public static function cleanup(): void
    {
        self::$_instances = [];
        self::$rewards    = [];
    }

    /**
     * @param   int   $identifier  The message to load - Can be only an integer.
     * @param   bool  $reload      reload
     *
     * @return KunenaMessageThankyou
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function get(int $identifier, $reload = false): KunenaMessageThankyou
    {
        $id = \intval($identifier);

        if ($id < 1) {
            return new KunenaMessageThankyou(0);
        }

        if ($reload || empty(self::$_instances [$id])) {
            unset(self::$_instances [$id]);
            self::loadMessages([$id]);
        }

        return self::$_instances [$id];
    }

    /**
     * Return thank yous for the given messages.
     *
     * @param   bool|array|int  $ids  ids
     *
     * @return  KunenaMessageThankyou[]
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getByMessage($ids = false): array
    {
        if ($ids === false) {
            return self::$_instances;
        }

        if (\is_array($ids)) {
            $ids2 = [];

            foreach ($ids as $id) {
                if ($id instanceof KunenaMessage) {
                    $id = $id->id;
                }

                $ids2[(int) $id] = (int) $id;
            }

            $ids = $ids2;
        } else {
            $ids = [$ids];
        }

        self::loadMessages($ids);

        $list = [];

        foreach ($ids as $id) {
            if (!empty(self::$_instances [$id])) {
                $list[$id] = self::$_instances [$id];
            }
        }

        return $list;
    }

    /**
     * Get messages with most thank yous given.
     *
     * @param   int  $limitstart  limitstart
     * @param   int  $limit       limit
     *
     * @return  array
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getTopMessages($limitstart = 0, $limit = 10): array
    {
        $db         = Factory::getContainer()->get('DatabaseDriver');
        $categories = KunenaCategoryHelper::getCategories();
        $catlist    = implode(',', array_keys($categories));
        $query      = $db->createQuery();
        $query->select([$db->quoteName('s.postid'), 'COUNT(*) AS countid', $db->quoteName('m.catid'), $db->quoteName('m.thread'), $db->quoteName('m.id'), $db->quoteName('m.subject')])
            ->from($db->quoteName('#__kunena_thankyou', 's'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('s.postid') . ' = ' . $db->quoteName('m.id'))
            ->innerJoin($db->quoteName('#__kunena_topics', 'tt') . ' ON ' . $db->quoteName('m.thread') . ' = ' . $db->quoteName('tt.id'))
            ->where($db->quoteName('m.catid') . ' IN (' . $catlist . ')')
            ->andWhere($db->quoteName('m.hold') . ' = 0')
            ->andWhere($db->quoteName('tt.hold') . ' = 0')
            ->group('s.postid')
            ->order($db->quoteName('countid') . ' DESC');
        $query->setLimit($limit, $limitstart);
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $results;
    }

    /**
     * Get users with most thank yous received / given.
     *
     * @param   bool  $target      target
     * @param   int   $limitstart  limitstart
     * @param   int   $limit       limit
     *
     * @return  array
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getTopUsers($target = true, $limitstart = 0, $limit = 10): array
    {
        $field = 'targetuserid';

        if (!$target) {
            $field = 'userid';
        }

        $db      = Factory::getContainer()->get('DatabaseDriver');
        $results = [];
        $query   = $db->createQuery();
        $query->select([$db->quoteName('s.' . $field, 'userid'), 'COUNT(' . $db->quoteName('s.' . $field) . ') AS countid', $db->quoteName('u.username')])
            ->from($db->quoteName('#__kunena_thankyou', 's'))
            ->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('s.' . $field) . ' = ' . $db->quoteName('u.id'))
            ->group($db->quoteName(['s.' . $field, 'u.username']))
            ->order($db->quoteName('countid') . ' DESC');
        $query->setLimit($limit, $limitstart);
        $db->setQuery($query);

        try {
            $results = (array) $db->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $results;
    }

    /**
     * Get total number of Thank yous.
     *
     * @param   int  $starttime  Starting time as unix timestamp.
     * @param   int  $endtime    Ending time as unix timestamp.
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getTotal($starttime = null, $endtime = null): int
    {
        $db      = Factory::getContainer()->get('DatabaseDriver');
        $results = 0;

        $query = $db->createQuery();
        $query->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_thankyou'));

        if (!empty($starttime)) {
            $query->where($db->quoteName('time') . ' >= UNIX_TIMESTAMP(' . $db->quote(\intval($starttime)) . ')');
        }

        if (!empty($endtime)) {
            $query->where($db->quoteName('time') . ' <= UNIX_TIMESTAMP(' . $db->quote(\intval($endtime)) . ')');
        }

        $db->setQuery($query);

        try {
            $results = (int) $db->loadResult();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $results;
    }

    /**
     * Get messages where a user received / gave thank you.
     *
     * @param   int   $userid      userid
     * @param   bool  $target      target
     * @param   int   $limitstart  limitstart
     * @param   int   $limit       limit
     *
     * @return  array
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function getUserMessages(int $userid, $target = true, $limitstart = 0, $limit = 10): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $field = 'targetuserid';

        if (!$target) {
            $field = 'userid';
        }

        $categories = KunenaCategoryHelper::getCategories();
        $catlist    = implode(',', array_keys($categories));
        $query      = $db->createQuery();
        $query->select($db->quoteName(['m.catid', 'm.thread', 'm.id']))
            ->from($db->quoteName('#__kunena_thankyou', 't'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.postid'))
            ->innerJoin($db->quoteName('#__kunena_topics', 'tt') . ' ON ' . $db->quoteName('m.thread') . ' = ' . $db->quoteName('tt.id'))
            ->where($db->quoteName('m.catid') . ' IN (' . $catlist . ')')
            ->where($db->quoteName('m.hold') . ' = 0')
            ->where($db->quoteName('tt.hold') . ' = 0')
            ->where($db->quoteName('t.' . $field) . ' = ' . $db->quote(\intval($userid)));
        $query->setLimit($limit, $limitstart);
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $results;
    }

    /**
     * Load users who have given thank you to listed messages.
     *
     * @param   array  $ids  ids
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected static function loadMessages(array $ids): void
    {
        foreach ($ids as $i => $id) {
            $id = \intval($id);

            if (!$id || isset(self::$_instances [$id])) {
                unset($ids[$i]);
            }
        }

        if (empty($ids)) {
            return;
        }

        $idlist = implode(',', $ids);

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_thankyou'))
            ->where($db->quoteName('postid') . ' IN (' . $idlist . ')');
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        foreach ($ids as $id) {
            self::$_instances [$id] = new KunenaMessageThankyou($id);
        }

        if (!empty($results)) {
            $userids = [];

            foreach ($results as $result) {
                self::$_instances [$result->postid]->addUser($result->userid, $result->time);
                $userids[(int) $result->userid] = (int) $result->userid;
            }

            if (!empty($userids)) {
                KunenaUserHelper::loadUsers($userids);
            }
        }

        unset($results);
    }

    /**
     * Recount thank you's.
     *
     * @return  boolean|integer  Number of rows is successful, false on error.
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public static function recount()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        // Update user thankyou count. A user who has no thanks any more (the last ones were on a message which is removed) gets 0:
        // the count below sets only the users with thanks left. Only users of Joomla get a row of the forum.
        $reset = $db->createQuery()
            ->update($db->quoteName('#__kunena_users'))
            ->set($db->quoteName('thankyou') . ' = 0')
            ->where($db->quoteName('thankyou') . ' <> 0');

        try {
            $db->setQuery($reset)->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $query    = $db->createQuery();
        $subquery = $db->createQuery();

        $subquery->select($db->quoteName('t.targetuserid') . ' AS userid, COUNT(*) AS thankyou, ' . KunenaUser::getDefaultBirthdateChoice() . ' AS displayAgeBirthdate')
            ->from($db->quoteName('#__kunena_thankyou', 't'))
            ->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('t.targetuserid'))
            ->group($db->quoteName('t.targetuserid'));

        $query->insert($db->quoteName('#__kunena_users') . ' (userid, thankyou, displayAgeBirthdate) ' . $subquery . ' ON DUPLICATE KEY UPDATE thankyou = VALUES(thankyou)');
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $affected = $db->getAffectedRows();

        // Without the class no user is loaded.
        if (class_exists(KunenaUserHelper::class, false)) {
            KunenaUserHelper::refreshThankyou();
        }

        return $affected;
    }

    /**
     * May an integration reward this thank you (points, a notification)? Once per user and message: the record stays when the thank
     * you is taken back, so giving it again is not rewarded a second time. Every integration of the request gets the same answer (a
     * site can have more than one).
     *
     * @param   int  $userid     The user who thanks.
     * @param   int  $messageId  The message.
     *
     * @return  boolean  True in the request of the first thank you only.
     *
     * @since   Kunena 8.0
     */
    public static function claimReward(int $userid, int $messageId): bool
    {
        if ($userid <= 0 || $messageId <= 0) {
            return false;
        }

        $key = $userid . '.' . $messageId;

        if (isset(self::$rewards[$key])) {
            return self::$rewards[$key];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        // One statement: of two requests at once, the key lets only one add the row.
        $query = 'INSERT IGNORE INTO ' . $db->quoteName('#__kunena_thankyou_rewards')
            . ' (' . $db->quoteName('message_id') . ', ' . $db->quoteName('user_id') . ') VALUES (' . $messageId . ', ' . $userid . ')';

        try {
            $db->setQuery($query)->execute();
        } catch (ExecutionFailureException) {
            // Not recorded: no reward, as it could be given without end. The thank you itself is saved.
            return false;
        }

        return self::$rewards[$key] = $db->getAffectedRows() > 0;
    }

    /**
     * Recount thank yous is null.
     *
     * @return  boolean|integer  Number of rows is successful, false on error.
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public static function recountThankyou()
    {
        // The whole count (the recount of the users in the Tools): only the users without any thank you were set to 0, so a count
        // which was wrong (two "unthank" requests at once took 2 off) was never repaired.
        return self::recount();
    }
}
