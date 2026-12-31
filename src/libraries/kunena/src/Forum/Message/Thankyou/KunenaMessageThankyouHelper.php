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
    protected static $_instances = [];

    /**
     * The answers of claimReward() in this request, by user and message.
     *
     * @var     array
     * @since   Kunena 7.1
     */
    protected static $rewards = [];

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
     * @return \Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyou
     *
     * @since   Kunena 6.0
     *
     * @throws \Exception
     */
    public static function get(int $identifier, $reload = false): KunenaMessageThankyou
    {
        if ($identifier instanceof KunenaMessageThankyou) {
            return $identifier;
        }

        $id = \intval($identifier);

        if ($id < 1) {
            return new KunenaMessageThankyou;
        }

        if ($reload || empty(self::$_instances [$id])) {
            unset(self::$_instances [$id]);
            self::loadMessages([$id]);
        }

        return self::$_instances [$id];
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
                self::$_instances [$result->postid]->_add($result->userid, $result->time);
                $userids[(int) $result->userid] = (int) $result->userid;
            }

            if (!empty($userids)) {
                KunenaUserHelper::loadUsers($userids);
            }
        }

        unset($results);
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
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $where = [];

        if (!empty($starttime)) {
            $where [] = $db->quoteName('time') . ' >= UNIX_TIMESTAMP(' . $db->quote(\intval($starttime)) . ')';
        }

        if (!empty($endtime)) {
            $where [] = $db->quoteName('time') . ' <= UNIX_TIMESTAMP({' . $db->quote(\intval($endtime)) . ')';
        }

        $query = $db->createQuery();
        $query->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_thankyou'));

        if (!empty($where)) {
            $query .= " WHERE " . implode(" AND ", $where);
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

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select(array($db->quoteName('s.userid'), 'COUNT(' . $db->quoteName('s.' . $field) . ') AS countid', $db->quoteName('u.username')))
            ->from($db->quoteName('#__kunena_thankyou', 's'))
            ->innerJoin($db->quoteName('#__users', 'u'))
            ->where($db->quoteName('s.' . $field) . ' = u.id')
            ->group($db->quoteName('s.' . $field))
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
        $query->select(array($db->quoteName('s.postid'), 'COUNT(*) AS countid', $db->quoteName('m.catid'), $db->quoteName('m.thread'), $db->quoteName('m.id'), $db->quoteName('m.subject')))
            ->from($db->quoteName('#__kunena_thankyou', 's'))
            ->innerJoin($db->quoteName('#__kunena_kunena_messages', 'm') . ' ON ' . $db->quoteName('s.postid') . ' = ' . $db->quoteName('m.id'))
            ->innerJoin($db->quoteName('#__kunena_kunena_topics', 'tt') . ' ON ' . $db->quoteName('m.thread') . ' = ' . $db->quoteName('tt.id'))
            ->where($db->quoteName('m.catid') . ' IN (' . $catlist . ')')
            ->andWhere($db->quoteName('m.hold') . ' = 0')
            ->andWhere($db->quoteName('tt.hold') . ' = 0')
            ->group('s.postid')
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
        $query->select($db->quoteName(array('m.catid', 'm.thread', 'm.id')))
            ->from($db->quoteName('#__kunena_thankyou', 't'))
            ->innerJoin($db->quoteName('#__kunena_kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.postid'))
            ->innerJoin($db->quoteName('#__kunena_kunena_topics', 'tt') . ' ON ' . $db->quoteName('m.thread') . ' = ' . $db->quoteName('tt.id'))
            ->where($db->quoteName('m.catid') . ' IN (' . $catlist . ')')
            ->where($db->quoteName('m.hold') . ' = 0')
            ->where($db->quoteName('tt.hold') . ' = 0')
            ->where($db->quoteName('t.' . $field) . ' = ' . $db->quote(\intval($userid)));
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
        $db = Factory::getContainer()->get('DatabaseDriver');

        // Users who have no thank yous, set thankyou count to 0
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_users', 'u'))
            ->leftJoin($db->quoteName('#__kunena_thankyou', 't') . ' ON ' . $db->quoteName('t.targetuserid') . ' = ' . $db->quoteName('u.userid'))
            ->set($db->quoteName('u.thankyou') . ' = 0')
            ->where($db->quoteName('t.targetuserid') . ' IS NULL');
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

        // Update user thankyou count
        $query    = $db->createQuery();
        $subquery = $db->createQuery();

        $subquery->select($db->quoteName('targetuserid') . ' AS userid, COUNT(*) AS thankyou')
            ->from($db->quoteName('#__kunena_thankyou'))
            ->group($db->quoteName('targetuserid'));

        $query->insert($db->quoteName('#__kunena_users') . ' (userid, thankyou) ' . $subquery . ' ON DUPLICATE KEY UPDATE thankyou = VALUES(thankyou)');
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
     * May an integration reward this thank you (points, a notification)? Once per user and message: the record stays when the thank you is
     * taken back, so giving it again is not rewarded a second time. Every integration of the request gets the same answer.
     *
     * @param   int  $userid     The user who thanks.
     * @param   int  $messageId  The message.
     *
     * @return  boolean  True in the request of the first thank you only.
     *
     * @throws  Exception
     * @since   Kunena 7.1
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
        } catch (\RuntimeException $e) {
            // Not recorded: no reward, as it could be given without end. The thank you itself is saved.
            return false;
        }

        return self::$rewards[$key] = $db->getAffectedRows() > 0;
    }

    /**
     * Remove the record of the rewarded thank yous of messages that are deleted, before the messages themselves go.
     *
     * The table is new: right after an update it can still be missing. That must not stop the deletion.
     *
     * @param   string  $column  Column of the messages: id, thread or catid
     * @param   array   $ids     Values of the column
     *
     * @return  void
     *
     * @since   Kunena 7.1.5
     */
    public static function forgetRewards(string $column, array $ids): void
    {
        $ids = array_filter(array_map('intval', $ids));

        if (!$ids || !\in_array($column, ['id', 'thread', 'catid'], true)) {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $list  = implode(',', $ids);
        $table = $db->quoteName('#__kunena_thankyou_rewards');

        $where = $column === 'id' ? 'IN (' . $list . ')'
            : 'IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages')
            . ' WHERE ' . $db->quoteName($column) . ' IN (' . $list . '))';

        try {
            $db->setQuery('DELETE FROM ' . $table . ' WHERE ' . $db->quoteName('message_id') . ' ' . $where)->execute();
        } catch (\RuntimeException $e) {
            // Rows that stay behind do no harm: the ids of messages are never used again.
        }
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
}
