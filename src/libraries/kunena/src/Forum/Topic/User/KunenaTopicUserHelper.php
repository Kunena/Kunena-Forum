<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Topic.User
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Topic\User;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena Forum Topic User Helper Class
 *
 * @since   Kunena 6.0
 */
abstract class KunenaTopicUserHelper
{
    /**
     * @var     array|KunenaTopicUser[]
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * @var     array|KunenaTopicUser[]
     * @since   Kunena 6.0
     */
    protected static mixed $_topics = [];

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $subscribed = null;

    /**
     * Free up memory by cleaning up all cached items.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public static function cleanup(): void
    {
        self::$_instances = [];
        self::$_topics    = [];
    }

    /**
     * Returns \Kunena\Forum\Libraries\Forum\Topic\TopicUser object.
     *
     * @param   KunenaTopic|int|null  $topic   topic
     * @param   mixed                 $user    user
     * @param   bool                  $reload  reload
     *
     * @return  KunenaTopicUser
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function get($topic = null, $user = null, $reload = false): KunenaTopicUser
    {
        if ($topic instanceof KunenaTopic) {
            $topic = $topic->id;
        }

        $topic = \intval($topic);
        $user  = KunenaUserHelper::get($user);

        if ($topic < 1) {
            return new KunenaTopicUser(null, $user);
        }

        if ($reload || empty(self::$_instances [$user->userid][$topic])) {
            // loadTopics() skips the ids which are already loaded, so forget the old instance to really reload it.
            unset(self::$_instances [$user->userid][$topic]);

            $topics                                   = self::getTopics($topic, $user);
            self::$_instances [$user->userid][$topic] = self::$_topics [$topic][$user->userid] = array_pop($topics);
        }

        return self::$_instances [$user->userid][$topic];
    }

    /**
     * @param   bool|array  $ids   ids
     * @param   mixed       $user  user
     *
     * @return  KunenaTopicUser[]
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function getTopics($ids = false, $user = null)
    {
        $user = KunenaUserHelper::get($user);

        if ($ids === false) {
            return isset(self::$_instances[$user->userid]) ? self::$_instances[$user->userid] : [];
        }

        if (!\is_array($ids)) {
            $ids = [$ids];
        }

        // Convert topic objects into ids
        foreach ($ids as $i => $id) {
            if ($id instanceof KunenaTopic) {
                $ids[$i] = $id->id;
            }
        }

        $ids = array_unique($ids);
        self::loadTopics($ids, $user);

        $list = [];

        foreach ($ids as $id) {
            if (!empty(self::$_instances [$user->userid][$id])) {
                $list [$id] = self::$_instances [$user->userid][$id];
            }
        }

        return $list;
    }

    /**
     * Get all user ids who have participated in the given topics.
     *
     * @param   array|KunenaTopic[]  $topics  topics
     * @param   string               $value   Row to pick up as value.
     *
     * @return  array List of [topic][userid] = value.
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function getUserIds(array $topics, $value = 'user_id'): array
    {
        // Convert topic objects into ids
        $ids = [];

        foreach ($topics as $id) {
            if ($id instanceof KunenaTopic) {
                $ids[(int) $id->id] = (int) $id->id;
            } else {
                $ids[(int) $id] = (int) $id;
            }
        }

        $idlist = implode(',', $ids);

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('topic_id, user_id')
            ->from($db->quoteName('#__kunena_user_topics'))
            ->where($db->quoteName('topic_id') . ' IN (' . $idlist . ')')
            ->where($db->quoteName('posts') . ' > 0');

        $query->select($db->quoteName($value));

        $db->setQuery($query);

        $results = [];

        try {
            $results = $db->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        $list = [];

        if (!empty($results)) {
            foreach ($results as $key => $result) {
                $list[$key] = $result->user_id;
            }
        }

        return $list;
    }

    /**
     * @param   array       $ids   ids
     * @param   KunenaUser  $user  user
     *
     * @return  void
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected static function loadTopics(array $ids, KunenaUser $user): void
    {
        foreach ($ids as $i => $id) {
            $id = \intval($id);

            if (!$id || isset(self::$_instances [$user->userid][$id])) {
                unset($ids[$i]);
            }
        }

        if (empty($ids)) {
            return;
        }

        $idlist = implode(',', $ids);
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_user_topics'))
            ->where($db->quoteName('user_id') . ' = ' . $db->quote($user->userid))
            ->andWhere($db->quoteName('topic_id') . ' IN (' . $idlist . ')');
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadAssocList('topic_id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        foreach ($ids as $id) {
            if (isset($results[$id])) {
                $instance = new KunenaTopicUser();

                if (!empty($results)) {
                    $instance->bind($results[$id]);
                }

                $instance->exists(true);
                self::$_instances [$user->userid][$id] = self::$_topics [$id][$user->userid] = $instance;
            } else {
                self::$_instances [$user->userid][$id] = self::$_topics [$id][$user->userid] = new KunenaTopicUser($id, $user->userid);
            }
        }

        unset($results);
    }

    /**
     * @param   KunenaTopic  $old  old
     * @param   KunenaTopic  $new  new
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function merge(KunenaTopic $old, KunenaTopic $new): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        // Move all user topics which do not exist in new topic
        $query1 = $db->createQuery();
        $query1->update($db->quoteName('#__kunena_user_topics', 'ut'))
            ->leftJoin($db->quoteName('#__kunena_user_topics', 'n') . ' ON ' . $db->quoteName('n.user_id') . ' = ' . $db->quoteName('ut.user_id') . ' AND ' . $db->quoteName('n.topic_id') . ' = ' . $db->quote($new->id))
            ->set($db->quoteName('ut.topic_id') . ' = ' . $db->quote($new->id))
            ->set($db->quoteName('ut.category_id') . ' = ' . $db->quote($new->category_id))
            ->where($db->quoteName('ut.topic_id') . ' = ' . $db->quote($old->id))
            ->where($db->quoteName('n.user_id') . ' IS NULL');
        $queries[] = $query1;

        // Merge user topics information that exists in both topics
        $query2 = $db->createQuery();
        $query2->update($db->quoteName('#__kunena_user_topics', 'ut'))
            ->innerJoin($db->quoteName('#__kunena_user_topics', 'o') . ' ON ' . $db->quoteName('o.user_id') . ' = ' . $db->quoteName('ut.user_id'))
            ->set($db->quoteName('ut.posts') . ' = o.posts + ut.posts')
            ->set($db->quoteName('ut.last_post_id') . ' = GREATEST(o.last_post_id, ut.last_post_id)')
            ->set($db->quoteName('ut.owner') . ' = GREATEST(o.owner, ut.owner)')
            ->set($db->quoteName('ut.favorite') . ' = GREATEST(o.favorite, ut.favorite)')
            // A subscription which waits for its e-mail (1) wins over one which had it ("first new post only": 2 until the user
            // reads the topic): the larger number stopped the e-mails of a user who waited for one.
            ->set($db->quoteName('ut.subscribed') . ' = IF(o.subscribed = 1 OR ut.subscribed = 1, 1, GREATEST(o.subscribed, ut.subscribed))')
            ->where($db->quoteName('ut.topic_id') . ' = ' . $db->quote($new->id))
            ->where($db->quoteName('o.topic_id') . ' = ' . $db->quote($old->id));
        $queries[] = $query2;

        // Delete all user topics from the shadow topic
        $query3 = $db->createQuery();
        $query3->delete($db->quoteName('#__kunena_user_topics'))
            ->where($db->quoteName('topic_id') . ' = ' . $db->quote($old->id));
        $queries[] = $query3;

        // The owner of the merged topic is the author of its first post (the starter of the old topic is not, unless his post
        // became the first one): an owner may edit the poll and the topic.
        $query4 = $db->createQuery();
        $query4->update($db->quoteName('#__kunena_user_topics', 'ut'))
            ->innerJoin($db->quoteName('#__kunena_topics', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('ut.topic_id'))
            ->set($db->quoteName('ut.owner') . ' = IF(' . $db->quoteName('ut.user_id') . ' = ' . $db->quoteName('t.first_post_userid') . ', 1, 0)')
            ->where($db->quoteName('ut.topic_id') . ' = ' . $db->quote($new->id));
        $queries[] = $query4;

        foreach ($queries as $query) {
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }
        }

        // Update internal state
        self::reloadTopic($old->id);
        self::reloadTopic($new->id);

        return true;
    }

    /**
     * @param   KunenaTopic  $old  old
     * @param   KunenaTopic  $new  new
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function move(KunenaTopic $old, KunenaTopic $new): bool
    {
        // Update database
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_user_topics'))
            ->set($db->quoteName('topic_id') . ' = ' . $db->quote($new->id))
            ->set($db->quoteName('category_id') . ' = ' . $db->quote($new->category_id))
            ->where($db->quoteName('topic_id') . ' = ' . $db->quote($old->id));
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        // Update internal state
        if (isset(self::$_topics [$old->id])) {
            if ($new->id != $old->id) {
                self::$_topics [$new->id] = self::$_topics [$old->id];
                unset(self::$_topics [$old->id]);
            }

            foreach (self::$_topics [$new->id] as $instance) {
                $instance->topic_id    = $new->id;
                $instance->category_id = $new->category_id;
            }
        }

        return true;
    }

    /**
     * @param   bool|array|int  $topicids  topicids
     * @param   int             $start     start
     * @param   int             $end       end
     *
     * @return  boolean|integer
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function recount($topicids = false, $start = 0, $end = 0)
    {
        try {
            return self::recountRows(Factory::getContainer()->get('DatabaseDriver'), $topicids, (int) $start, (int) $end);
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }
    }

    /**
     * Recount the user topics of the topics: the posts, the last post and the owner of every user in them. A user topic whose last
     * post is no longer a visible post of the user in that topic (a message which was deleted, made anonymous or moved into another
     * topic by a split) is reset, and deleted when it has nothing else to keep.
     *
     * @param   DatabaseInterface  $db        The database.
     * @param   bool|array|int     $topicids  The topics (false: all of them).
     * @param   int                $start     The first topic id of a range (with $end).
     * @param   int                $end       The last topic id of a range (0: no range).
     *
     * @return  integer  The number of affected rows.
     *
     * @since   Kunena 8.0
     * @throws  ExecutionFailureException
     */
    public static function recountRows(DatabaseInterface $db, $topicids = false, int $start = 0, int $end = 0): int
    {
        if (\is_array($topicids)) {
            // An empty list means that there is nothing to recount (not "everything", and not an empty IN () clause).
            $topicids = array_values(array_filter(array_map('intval', $topicids)));

            if (!$topicids) {
                return 0;
            }

            $where  = [$db->quoteName('m.thread') . ' IN (' . implode(',', $topicids) . ')'];
            $where2 = [$db->quoteName('ut.topic_id') . ' IN (' . implode(',', $topicids) . ')'];
        } elseif ((int) $topicids) {
            $where  = [$db->quoteName('m.thread') . '=' . (int) $topicids];
            $where2 = [$db->quoteName('ut.topic_id') . '=' . (int) $topicids];
        } else {
            $where  = [];
            $where2 = [];
        }

        if ($end) {
            $where[]  = $db->quoteName('m.thread') . " BETWEEN {$start} AND {$end}";
            $where2[] = $db->quoteName('ut.topic_id') . " BETWEEN {$start} AND {$end}";
        }

        // Create missing user topics and update post count and last post if there are posts by that user
        $subQuery = $db->createQuery();
        $query    = $db->createQuery();

        // Create the base subQuery select statement.
        $subQuery->select($db->quoteName('m.userid') . ' AS ' . $db->quoteName('user_id') . ', ' .
                         $db->quoteName('m.thread') . ' AS ' . $db->quoteName('topic_id') . ', ' .
                         $db->quoteName('m.catid') . ' AS ' . $db->quoteName('category_id') . ', ' .
                         'SUM(' . $db->quoteName('m.hold') . '=0) AS ' . $db->quoteName('posts') . ', ' .
                         'MAX(IF(' . $db->quoteName('m.hold') . '=0,' . $db->quoteName('m.id') . ',0)) AS ' . $db->quoteName('last_post_id') . ', ' .
                         // The owner wrote the first post of the topic (a merged topic brings a message without a parent).
                         'MAX(IF(' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.first_post_id') . ',1,0)) AS ' . $db->quoteName('owner'))
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->leftJoin($db->quoteName('#__kunena_topics', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('m.thread'))
            // Only users of Joomla: a deleted user keeps his posts (with his id), and the recount made his rows again.
            ->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('m.userid'))
            ->where(array_merge([$db->quoteName('m.userid') . ' > 0', $db->quoteName('m.moved') . ' = 0'], $where))
            ->group($db->quoteName('m.userid') . ', ' . $db->quoteName('m.thread'));

        // Create the base insert statement.
        $query->insert($db->quoteName('#__kunena_user_topics'))
            ->columns($db->quoteName(['user_id', 'topic_id', 'category_id', 'posts', 'last_post_id', 'owner']))
            ->values($subQuery);

        // Add ON DUPLICATE KEY UPDATE clause manually
        $query .= ' ON DUPLICATE KEY UPDATE ' .
                  $db->quoteName('category_id') . ' = VALUES(' . $db->quoteName('category_id') . '), ' .
                  $db->quoteName('posts') . ' = VALUES(' . $db->quoteName('posts') . '), ' .
                  $db->quoteName('last_post_id') . ' = VALUES(' . $db->quoteName('last_post_id') . '), ' .
                  $db->quoteName('owner') . ' = VALUES(' . $db->quoteName('owner') . ')';
        $db->setQuery($query);
        $db->execute();

        $rows = $db->getAffectedRows();

        // Find user topics where last post doesn't exist (or is no longer a post of the user: a message which was made anonymous, or
        // no longer in the topic: a message which a split moved into another topic) and reset values in it: the user has no post in
        // the topic, so he did not start it either.
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_user_topics', 'ut'))
            ->leftJoin(
                $db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('ut.last_post_id') . ' = ' . $db->quoteName('m.id')
                . ' AND ' . $db->quoteName('m.hold') . ' = 0 AND ' . $db->quoteName('m.userid') . ' = ' . $db->quoteName('ut.user_id')
                . ' AND ' . $db->quoteName('m.thread') . ' = ' . $db->quoteName('ut.topic_id')
            )
            ->set($db->quoteName('posts') . ' = 0')
            ->set($db->quoteName('last_post_id') . ' = 0')
            ->set($db->quoteName('owner') . ' = 0')
            ->where(array_merge([$db->quoteName('m.id') . ' IS NULL'], $where2));
        $db->setQuery($query);
        $db->execute();

        $rows += $db->getAffectedRows();

        // Delete entries that have default values. The values are compared as expressions (+0): MySQL intersected the keys of the
        // four columns, which have two or three values each, and read every row of the table which has one of them (29 ms instead of
        // 2 ms for one topic in 64,000 rows, growing with the table) instead of the rows of the topics in the key of the topic.
        // A row without settings has NULL in params (the recount above makes it so): params = '' never found it, and it stayed for ever.
        $deleted = implode(' AND ', array_merge(["ut.posts+0=0", "ut.owner+0=0", "ut.favorite+0=0", "ut.subscribed+0=0", "COALESCE(ut.params, '')=''"], $where2));
        $query   = "DELETE ut FROM #__kunena_user_topics AS ut WHERE {$deleted}";

        $db->setQuery($query);
        $db->execute();

        $rows += $db->getAffectedRows();

        return $rows;
    }

    /**
     * @param   int  $id  id
     *
     * @return  void
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    protected static function reloadTopic(int $id): void
    {
        if (empty(self::$_topics [$id])) {
            return;
        }

        $idlist = implode(',', array_keys(self::$_topics [$id]));
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_user_topics'))
            ->where($db->quoteName('user_id') . ' IN (' . $idlist . ')')
            ->where($db->quoteName('topic_id') . ' = ' . $db->quote($id));
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadAssocList('user_id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        // The rows of the users which are loaded; a user without a row (he has no row for the topic any more) gets an empty one.
        foreach (self::$_topics[$id] as $instance) {
            if (isset($results[$instance->user_id])) {
                $instance->bind($results[$instance->user_id]);
                $instance->exists(true);
            } else {
                $instance->reset();
            }
        }

        unset($results);
    }
}
