<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Topic
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Topic;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaBeforeDeleteEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Tables\TableKunenaTopics;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class \Kunena\Forum\Libraries\Forum\Topic\TopicHelper
 *
 * @since   Kunena 6.0
 */
abstract class KunenaTopicHelper
{
    /**
     * @var     KunenaTopic[]
     * @since   Kunena 6.0
     */
    protected static $_instances = [];

    /**
     * Returns \Kunena\Forum\Libraries\Forum\Topic\Topic object.
     *
     * @param   int   $identifier  The topic to load - Can be only an integer.
     * @param   bool  $reload      reload
     *
     * @return  KunenaTopic
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function get($identifier = null, $reload = false)
    {
        if ($identifier instanceof KunenaTopic) {
            return $identifier;
        }

        $id = (int) $identifier;

        if ($id < 1) {
            return new KunenaTopic();
        }

        if (empty(self::$_instances[$id])) {
            $instance = new KunenaTopic();

            // Only load topics which haven't been preloaded before (including missing ones).
            $instance->load(!\array_key_exists($id, self::$_instances) ? $id : null);
            $instance->id          = $id;
            self::$_instances[$id] = $instance;
        } elseif ($reload) {
            self::$_instances[$id]->load();
        }

        return self::$_instances[$id];
    }

    /**
     * @param   mixed  $ids    ids
     * @param   bool   $value  value
     * @param   mixed  $user   user
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function subscribe($ids, $value = true, $user = null): int
    {
        // Pre-load all items
        // Codestyle fixes: use real url
        KunenaTopicUserHelper::getTopics($ids, $user);
        $count = 0;

        foreach ($ids as $id) {
            $usertopic = KunenaTopicUserHelper::get($id, $user);

            if ($usertopic->subscribed != (int) $value) {
                $count++;
            }

            $usertopic->subscribed = (int) $value;
            $usertopic->save();
        }

        return $count;
    }

    /**
     * @param   mixed  $ids    ids
     * @param   bool   $value  value
     * @param   mixed  $user   user
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function favorite($ids, $value = true, $user = null): int
    {
        // Pre-load all items
        KunenaTopicUserHelper::getTopics($ids, $user);
        $count = 0;

        foreach ($ids as $id) {
            $usertopic = KunenaTopicUserHelper::get($id, $user);

            if ($usertopic->favorite != (int) $value) {
                $count++;
            }

            $usertopic->favorite = (int) $value;
            $usertopic->save();
        }

        return $count;
    }

    /**
     * @param   mixed   $ids        ids
     * @param   string  $authorise  authorise
     *
     * @return  KunenaTopic[]
     *
     * @since   Kunena
     *
     * @throws  Exception
     * @throws  null
     */
    public static function getTopics($ids = false, $authorise = 'read'): array
    {
        KunenaProfiler::getInstance() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        if ($ids === false) {
            return self::$_instances;
        }

        if (\is_array($ids)) {
            $ids = array_unique($ids);
        } else {
            $ids = [$ids];
        }

        self::loadTopics($ids);

        $list = [];

        foreach ($ids as $id) {
            if (!empty(self::$_instances [$id]) && self::$_instances [$id]->isAuthorised($authorise, null)) {
                $list [$id] = self::$_instances [$id];
            }
        }

        KunenaProfiler::getInstance() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $list;
    }

    /**
     * @param   array  $ids  ids
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected static function loadTopics(array $ids): void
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
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('id') . ' IN (' . $idlist . ')');
        $db->setQuery($query);

        try {
            $results = (array) $db->loadAssocList('id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        foreach ($ids as $id) {
            if (isset($results[$id])) {
                $instance = new KunenaTopic($results[$id]);
                $instance->exists(true);
                self::$_instances [$id] = $instance;
            } else {
                self::$_instances [$id] = null;
            }
        }

        unset($results);
    }

    /**
     * @param   mixed  $ids   ids
     * @param   mixed  $user  user
     *
     * @return User\KunenaTopicUser|User\KunenaTopicUser[]
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getUserTopics($ids = false, $user = null)
    {
        if ($ids === false) {
            $ids = array_keys(self::$_instances);
        }

        return KunenaTopicUserHelper::getTopics($ids, $user);
    }

    /**
     * @param   mixed  $categories  categories
     * @param   int    $limitstart  limitstart
     * @param   int    $limit       limit
     * @param   array  $params      params
     *
     * @return array
     *
     * @since   Kunena
     *
     * @throws \Exception
     */
    public static function getLatestTopics($categories = false, $limitstart = 0, $limit = 0, $params = []): array
    {
        KunenaProfiler::getInstance() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $config = KunenaFactory::getConfig();

        if ($limit < 1 && empty($params['nolimit'])) {
            $limit = $config->threadsPerPage;
        }

        $reverse   = isset($params['reverse']) ? (int) $params['reverse'] : 0;
        $exclude   = isset($params['exclude']) ? (int) $params['exclude'] : 0;
        $orderby   = isset($params['orderby']) ? (string) $params['orderby'] : 'tt.last_post_time DESC';
        $starttime = isset($params['starttime']) ? (int) $params['starttime'] : 0;
        $user      = isset($params['user']) ? KunenaUserHelper::get($params['user']) : KunenaUserHelper::getMyself();
        $hold      = isset($params['hold']) ? (string) $params['hold'] : 0;
        $moved     = isset($params['moved']) ? (string) $params['moved'] : 0;
        $where     = isset($params['where']) ? (string) $params['where'] : '';

        if (strstr('ut.last_', $orderby)) {
            $post_time_field = $db->quoteName('ut.last_post_time');
        } elseif (strstr('tt.first_', $orderby)) {
            $post_time_field = $db->quoteName('tt.first_post_time');
        } else {
            $post_time_field = $db->quoteName('tt.last_post_time');
        }
        
        // No category asked means all the readable ones (the RSS feed with no category set), not none.
        if (!$exclude && !$reverse && !array_filter((array) $categories)) {
            $categories = false;
        }

        if (!$exclude) {
            $categories = KunenaCategoryHelper::getCategories($categories, $reverse);
        } else {
            $categories = KunenaCategoryHelper::getCategories($categories, 0);
        }

        $catlist = [];

        foreach ($categories as $category) {
            $catlist += $category->getChannels();
        }

        if ($exclude) {
            // Everything the user may read except the given categories. A plain NOT IN would also let through the
            // categories which the user is not allowed to read.
            $readable = [];

            foreach (KunenaCategoryHelper::getCategories(false) as $category) {
                $readable += $category->getChannels();
            }

            $catlist = array_diff_key($readable, $catlist);
        }

        // No category the user may use: there is nothing to show. Without this, the query would have no category
        // restriction at all and return the topics of every category.
        if (!$catlist) {
            KunenaProfiler::getInstance() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return [0, []];
        }

        $catlist = 'AND ' . $db->quoteName('tt.category_id') . ' IN (' . implode(',', array_map('intval', array_keys($catlist))) . ')';

        $whereuser = [];

        if (!empty($params['started'])) {
            $whereuser[] = $db->quoteName('ut.owner') . '=1';
        }

        if (!empty($params['replied'])) {
            $whereuser[] = '(' . $db->quoteName('ut.owner') . '=0 AND ' . $db->quoteName('ut.posts') . '>0)';
        }

        if (!empty($params['posted'])) {
            $whereuser[] = $db->quoteName('ut.posts') . '>0';
        }

        if (!empty($params['favorited'])) {
            $whereuser[] = $db->quoteName('ut.favorite') . '=1';
        }

        if (!empty($params['subscribed'])) {
            $whereuser[] = $db->quoteName('ut.subscribed') . '=1';
        }

        $wheretime = ($starttime ? " AND {$post_time_field}>{$db->quote($starttime)}" : '');
        $whereuser = ($whereuser ? ' AND ' . $db->quoteName('ut.user_id') . ' = ' . $db->quote($user->userid) . ' AND (' . implode(' OR ', $whereuser) . ')' : '');

        if ($exclude) {
            $where = $db->quoteName('tt.hold') . " IN ({$hold}) {$catlist} {$whereuser} {$wheretime} {$where}";
        } else {
            $where = $db->quoteName('tt.hold') . " IN ({$hold}) {$catlist} {$whereuser} {$wheretime} {$where}";
        }

        if (!$moved) {
            $where .= ' AND ' . $db->quoteName('tt.moved_id') . ' =0';
        }

        // Get total count
        if ($whereuser) {
            $query = $db->createQuery();
            $query->select('COUNT(*)')
                ->from($db->quoteName('#__kunena_user_topics', 'ut'))
                ->innerJoin($db->quoteName('#__kunena_topics', 'tt') . ' ON ' . $db->quoteName('tt.id') . ' = ' . $db->quoteName('ut.topic_id'))
                ->where($where);
        } else {
            $query = $db->createQuery();
            $query->select('COUNT(*)')
                ->from($db->quoteName('#__kunena_topics', 'tt'))
                ->where($where);
        }

        $db->setQuery($query);

        try {
            $total = (int) $db->loadResult();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return [0, []];
        }

        if (!$total) {
            KunenaProfiler::getInstance() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return [0, []];
        }

        // If out of range, use last page
        if ($limit && $total < $limitstart) {
            $limitstart = \intval($total / $limit) * $limit;
        }

        // Get items
        if ($whereuser) {
            $query = $db->createQuery();
            $query->select($db->quoteName('tt') . '.*, ' . $db->quoteName('ut.posts') . ' AS ' . $db->quoteName('myposts') . ', ' .
                          $db->quoteName('ut.last_post_id') . ' AS ' . $db->quoteName('my_last_post_id') . ', ' .
                          $db->quoteName('ut.favorite') . ', ' . $db->quoteName('tt.last_post_id') . ' AS ' . $db->quoteName('lastread') . ', 0 AS ' . $db->quoteName('unread'))
                ->from($db->quoteName('#__kunena_user_topics', 'ut'))
                ->innerJoin($db->quoteName('#__kunena_topics', 'tt') . ' ON ' . $db->quoteName('tt.id') . ' = ' . $db->quoteName('ut.topic_id'))
                ->where($where)
                ->order($orderby);
        } else {
            $query = $db->createQuery();
            $query->select($db->quoteName('tt') . '.*, ' . $db->quoteName('ut.posts') . ' AS ' . $db->quoteName('myposts') . ', ' .
                          $db->quoteName('ut.last_post_id') . ' AS ' . $db->quoteName('my_last_post_id') . ', ' .
                          $db->quoteName('ut.favorite') . ', ' . $db->quoteName('tt.last_post_id') . ' AS ' . $db->quoteName('lastread') . ', 0 AS ' . $db->quoteName('unread'))
                ->from($db->quoteName('#__kunena_topics', 'tt'))
                ->leftJoin($db->quoteName('#__kunena_user_topics', 'ut') . ' ON ' . $db->quoteName('tt.id') . ' = ' . $db->quoteName('ut.topic_id') . ' AND ' . $db->quoteName('ut.user_id') . ' = ' . $db->quote($user->userid))
                ->where($where)
                ->order($orderby);
        }

        $query->setLimit($limit, $limitstart);
        $db->setQuery($query);

        try {
            $results = (array) $db->loadAssocList('id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            KunenaProfiler::getInstance() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return [0, []];
        }

        $topics = [];

        foreach ($results as $id => $result) {
            $instance = new KunenaTopic($result);
            $instance->exists(true);
            self::$_instances [$id] = $instance;
            $topics[$id]            = $instance;
        }

        unset($results);
        KunenaProfiler::getInstance() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return [$total, $topics];
    }

    /**
     * Method to delete selected topics.
     *
     * @param   array|int  $ids  ids
     *
     * @return  integer Count of deleted topics.
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function delete($ids)
    {
        if (empty($ids)) {
            return 0;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        if (\is_array($ids)) {
            // For array of IDs, we need to create a proper IN clause
            $placeholders = [];
            foreach ($ids as $id) {
                $placeholders[] = (int) $id;
            }
            $idlist = implode(',', $placeholders);
        } else {
            $idlist = (int) $ids;
        }

        self::unindexTopics((string) $idlist);

        $queries = [];

        $topicIds = self::withoutShadows($db, $db->quoteName('id') . ' IN (' . $idlist . ')');

        // Delete user topics
        $query = $db->createQuery();
        $query->delete('#__kunena_user_topics')
              ->where('topic_id IN (' . $idlist . ')');
        $queries [] = $query;

        // Delete user read
        $query = $db->createQuery();
        $query->delete('#__kunena_user_read')
              ->where('topic_id IN (' . $idlist . ')');
        $queries [] = $query;

        // Delete thank yous
        $query = $db->createQuery();
        $query->delete('t')
              ->from('#__kunena_thankyou AS t')
              ->join('INNER', '#__kunena_messages AS m ON m.id=t.postid')
              ->where('m.thread IN (' . $idlist . ')');
        $queries [] = $query;

        KunenaMessageThankyouHelper::forgetRewards('thread', (array) $ids);

        // Delete poll users (if not shadow)
        $query = $db->createQuery();
        $query->delete('p')
              ->from('#__kunena_polls_users AS p')
              ->join('INNER', '#__kunena_topics AS tt ON tt.poll_id=p.pollid')
              ->where('tt.id IN (' . $idlist . ')')
              ->where('tt.moved_id=0');
        $queries [] = $query;

        // Delete poll options (if not shadow)
        $query = $db->createQuery();
        $query->delete('p')
              ->from('#__kunena_polls_options AS p')
              ->join('INNER', '#__kunena_topics AS tt ON tt.poll_id=p.pollid')
              ->where('tt.id IN (' . $idlist . ')')
              ->where('tt.moved_id=0');
        $queries [] = $query;

        // Delete polls (if not shadow)
        $query = $db->createQuery();
        $query->delete('p')
              ->from('#__kunena_polls AS p')
              ->join('INNER', '#__kunena_topics AS tt ON tt.poll_id=p.id')
              ->where('tt.id IN (' . $idlist . ')')
              ->where('tt.moved_id=0');
        $queries [] = $query;

        // Delete messages
        $query = $db->createQuery();
        $query->delete('m, t')
              ->from('#__kunena_messages AS m')
              ->join('INNER', '#__kunena_messages_text AS t ON m.id=t.mesid')
              ->where('m.thread IN (' . $idlist . ')');
        $queries [] = $query;
              
        // TODO: delete attachments
        // Delete topics
        $query = $db->createQuery();
        $query->delete('#__kunena_topics')
              ->where('id IN (' . $idlist . ')');
        $queries [] = $query;
              
        foreach ($queries as $query) {
              $db->setQuery($query);
                  
              try {
                    $db->execute();
              } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);
                      
                    return false;
              }
        }

        $count = $db->getAffectedRows();

        self::tellDeleted($topicIds);

        return $count;
    }

    /**
     * The ids of topics, without the shadows of moved ones.
     *
     * @param   DatabaseInterface  $db     The database.
     * @param   string             $where  Which topics.
     *
     * @return  integer[]
     *
     * @since   Kunena 7.1
     */
    public static function withoutShadows(DatabaseInterface $db, string $where): array
    {
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__kunena_topics'))
            ->where($where)
            ->where($db->quoteName('moved_id') . ' = 0');

        return array_map('intval', $db->setQuery($query)->loadColumn());
    }

    /**
     * Tells the integrations that topics were deleted for good by a query, as KunenaTopic::delete() does for one topic: their entries stayed
     * in the activity streams.
     *
     * @param   integer[]  $ids  The ids of the topics.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public static function tellDeleted(array $ids): void
    {
        foreach ($ids as $id) {
            // The topic is gone: the integrations need its id only.
            $topic     = new KunenaTopic();
            $topic->id = $id;

            KunenaFactory::getActivityIntegration()->onAfterDeleteTopic($topic);
        }
    }

    /**
     * The messages of the topics leave the search of the site, as before the delete of one topic (onKunenaBeforeDelete, for the plugin
     * Kunena - Finder). The prune deletes and trashes topics with SQL: their posts stayed in the results. A trashed topic which is
     * restored is indexed again by its save.
     *
     * @param   string  $idlist  The ids of the topics, separated by commas.
     *
     * @return  void
     *
     * @since   Kunena 7.1.5
     */
    protected static function unindexTopics(string $idlist): void
    {
        $db         = Factory::getContainer()->get('DatabaseDriver');
        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);

        PluginHelper::importPlugin('kunena');

        foreach (array_filter(array_map('intval', explode(',', $idlist))) as $id) {
            $table = new TableKunenaTopics($db);

            if ($table->load($id)) {
                $dispatcher->dispatch('onKunenaBeforeDelete', new KunenaBeforeDeleteEvent('onKunenaBeforeDelete', ['com_kunena.topic', $table]));
            }
        }
    }

    /**
     * Method to trash topics. They will be marked as deleted, but still exist in database.
     *
     * @param   array|int  $ids  ids
     *
     * @return  integer  Count of trashed topics.
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function trash($ids)
    {
        if (empty($ids)) {
            return 0;
        }

        if (\is_array($ids)) {
            $idlist = implode(',', $ids);
        } else {
            $idlist = (int) $ids;
        }

        $db        = Factory::getContainer()->get('DatabaseDriver');

        self::unindexTopics((string) $idlist);

        // Create prepared query for messages
        $query1 = $db->createQuery();
        $query1->update($db->quoteName('#__kunena_messages'))
               ->set($db->quoteName('hold') . ' = ' . $db->quote('2'))
               ->where($db->quoteName('thread') . ' IN (' . $idlist . ')');
        $queries[] = $query1;
        
        // Create prepared query for topics
        $query2 = $db->createQuery();
        $query2->update($db->quoteName('#__kunena_topics'))
               ->set($db->quoteName('hold') . ' = ' . $db->quote('2'))
               ->where($db->quoteName('id') . ' IN (' . $idlist . ')');
        $queries[] = $query2;

        foreach ($queries as $query) {
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }
        }

        return $db->getAffectedRows();
    }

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
    }

    /**
     * @param   mixed  $ids    ids
     * @param   int    $start  start
     * @param   int    $end    end
     *
     * @return  boolean|integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function recount($ids = false, $start = 0, $end = 0)
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if (\is_array($ids)) {
            $threads = 'AND ' . $db->quoteName('m.thread') . ' IN (' . implode(',', $ids) . ')';
        } elseif ((int) $ids) {
            $threads = 'AND ' . $db->quoteName('m.thread') . ' = ' . $db->quote((int) $ids);
        } else {
            $threads = '';
        }

        if ($end) {
            if ($start < 1) {
                $start = 1;
            }

            $topics = " AND (" . $db->quoteName('tt.id') . " BETWEEN {$start} AND {$end})";
        } else {
            $topics = '';
        }

        // Mark all empty topics as deleted
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_topics', 'tt'))
            ->leftJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.thread') . ' = ' . $db->quoteName('tt.id') . ' AND ' . $db->quoteName('tt.hold') . ' = ' . $db->quoteName('m.hold'))
            ->set($db->quoteName('tt.hold') . ' = 4')
            ->set($db->quoteName('tt.posts') . ' = 0')
            ->set($db->quoteName('tt.attachments') . ' = 0')
            ->set($db->quoteName('tt.first_post_id') . ' = 0')
            ->set($db->quoteName('tt.first_post_time') . ' = 0')
            ->set($db->quoteName('tt.first_post_userid') . ' = 0')
            ->set($db->quoteName('tt.first_post_message') . ' =  \'\'')
            ->set($db->quoteName('tt.first_post_guest_name') . ' =  \'\'')
            ->set($db->quoteName('tt.last_post_id') . ' = 0')
            ->set($db->quoteName('tt.last_post_time') . ' = 0')
            ->set($db->quoteName('tt.last_post_userid') . ' = 0')
            ->set($db->quoteName('tt.last_post_message') . ' =  \'\'')
            ->set($db->quoteName('tt.last_post_guest_name') . ' =  \'\'')
            ->where($db->quoteName('tt.moved_id') . '=0 AND ' . $db->quoteName('tt.hold') . '!=4 AND ' . $db->quoteName('m.id') . ' IS NULL ' . $topics . ' ' . $threads);
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $rows = $db->getAffectedRows();

        // Find out if there are deleted topics with visible replies.            
        $query = "UPDATE #__kunena_topics AS tt
			INNER JOIN (
				SELECT m.thread, MIN(m.hold) AS hold FROM #__kunena_messages AS m WHERE m.hold IN (0,1) {$threads} GROUP BY thread
			) AS c ON tt.id=c.thread
			SET tt.hold = c.hold
			WHERE tt.moved_id=0 {$topics}";
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $rows += $db->getAffectedRows();

        // Recount total posts, total attachments and update first & last post information (by time)
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_topics', 'tt'))
            ->join('INNER', '(' . 
                $db->quoteName('m.thread') . ', ' . 
                $db->quoteName('m.hold') . ', ' . 
                'COUNT(DISTINCT ' . $db->quoteName('m.id') . ') AS ' . $db->quoteName('posts') . ', ' . 
                'COUNT(' . $db->quoteName('a.id') . ') as ' . $db->quoteName('attachments') . ', ' . 
                'MIN(' . $db->quoteName('m.time') . ') AS ' . $db->quoteName('mintime') . ', ' . 
                'MAX(' . $db->quoteName('m.time') . ') AS ' . $db->quoteName('maxtime') . ' ' . 
                'FROM ' . $db->quoteName('#__kunena_messages', 'm') . ' ' . 
                'LEFT JOIN ' . $db->quoteName('#__kunena_attachments', 'a') . ' ON ' . $db->quoteName('m.id') . '=' . $db->quoteName('a.mesid') . ' ' . 
                'WHERE ' . $db->quoteName('m.moved') . '=0 ' . $threads . ' ' . 
                'GROUP BY ' . $db->quoteName('m.thread') . ', ' . $db->quoteName('m.hold') . 
            ') AS c ON ' . $db->quoteName('tt.id') . '=' . $db->quoteName('c.thread'))
            ->join('INNER', $db->quoteName('#__kunena_messages', 'mmin') . ' ON ' . $db->quoteName('c.thread') . '=' . $db->quoteName('mmin.thread') . ' AND ' . $db->quoteName('mmin.hold') . '=' . $db->quoteName('tt.hold') . ' AND ' . $db->quoteName('mmin.time') . '=' . $db->quoteName('c.mintime'))
            ->join('INNER', $db->quoteName('#__kunena_messages', 'mmax') . ' ON ' . $db->quoteName('c.thread') . '=' . $db->quoteName('mmax.thread') . ' AND ' . $db->quoteName('mmax.hold') . '=' . $db->quoteName('tt.hold') . ' AND ' . $db->quoteName('mmax.time') . '=' . $db->quoteName('c.maxtime'))
            ->join('INNER', $db->quoteName('#__kunena_messages_text', 'tmin') . ' ON ' . $db->quoteName('tmin.mesid') . '=' . $db->quoteName('mmin.id'))
            ->join('INNER', $db->quoteName('#__kunena_messages_text', 'tmax') . ' ON ' . $db->quoteName('tmax.mesid') . '=' . $db->quoteName('mmax.id'))
            ->set($db->quoteName('tt.posts') . '=' . $db->quoteName('c.posts'))
            ->set($db->quoteName('tt.attachments') . '=' . $db->quoteName('c.attachments'))
            ->set($db->quoteName('tt.first_post_id') . '=' . $db->quoteName('mmin.id'))
            ->set($db->quoteName('tt.first_post_time') . '=' . $db->quoteName('mmin.time'))
            ->set($db->quoteName('tt.first_post_userid') . '=' . $db->quoteName('mmin.userid'))
            ->set($db->quoteName('tt.first_post_message') . '=' . $db->quoteName('tmin.message'))
            ->set($db->quoteName('tt.first_post_guest_name') . '=' . $db->quoteName('mmin.name'))
            ->set($db->quoteName('tt.last_post_id') . '=' . $db->quoteName('mmax.id'))
            ->set($db->quoteName('tt.last_post_time') . '=' . $db->quoteName('mmax.time'))
            ->set($db->quoteName('tt.last_post_userid') . '=' . $db->quoteName('mmax.userid'))
            ->set($db->quoteName('tt.last_post_message') . '=' . $db->quoteName('tmax.message'))
            ->set($db->quoteName('tt.last_post_guest_name') . '=' . $db->quoteName('mmax.name'))
            ->where($db->quoteName('moved_id') . '=0 ' . $topics);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $rows += $db->getAffectedRows();

        return $rows;
    }

    /**
     * @param   array  $topics  Topics
     * @param   mixed  $user    User
     *
     * @return  array|boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function fetchNewStatus(array $topics, $user = null)
    {
        $user = KunenaUserHelper::get($user);

        if (!KunenaFactory::getConfig()->showNew || empty($topics) || !$user->exists()) {
            return [];
        }

        $session = KunenaFactory::getSession();

        $ids = [];

        foreach ($topics as $topic) {
            if ($topic->last_post_time < $session->getAllReadTime()) {
                continue;
            }

            $allreadtime = $topic->getCategory()->getUserInfo()->allreadtime;

            if ($allreadtime && $topic->last_post_time < $allreadtime) {
                continue;
            }

            $ids[] = $topic->id;
        }

        if ($ids) {
            $idstr = implode(",", $ids);

            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select($db->quoteName('m.thread') . ' AS ' . $db->quoteName('id') . ', MIN(' . $db->quoteName('m.id') . ') AS ' . $db->quoteName('lastread') . ', SUM(1) AS ' . $db->quoteName('unread'))
                ->from($db->quoteName('#__kunena_messages', 'm'))
                ->leftJoin($db->quoteName('#__kunena_user_read', 'ur') . ' ON ' . $db->quoteName('ur.topic_id') . ' = ' . $db->quoteName('m.thread') . ' AND ' . $db->quoteName('user_id') . ' = ' . $db->quote($user->userid))
                ->where($db->quoteName('m.hold') . ' = 0')
                ->andWhere($db->quoteName('m.moved') . ' = 0')
                ->andWhere($db->quoteName('m.thread') . ' IN (' . $idstr . ')')
                ->andWhere($db->quoteName('m.time') . ' > ' . $db->quote($session->getAllReadTime()))
                ->andWhere('(' . $db->quoteName('ur.time') . ' IS NULL OR ' . $db->quoteName('m.time') . ' > ' . $db->quoteName('ur.time') . ')')
                ->group($db->quoteName('thread'));
            $db->setQuery($query);

            try {
                $topiclist = (array) $db->loadObjectList('id');
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }
        }

        $list = [];

        foreach ($topics as $topic) {
            if (isset($topiclist[$topic->id])) {
                $topic->lastread = $topiclist[$topic->id]->lastread;
                $topic->unread   = $topiclist[$topic->id]->unread;
            } else {
                $topic->lastread = $topic->last_post_id;
                $topic->unread   = 0;
            }

            $list[$topic->id] = $topic->lastread;
        }

        return $list;
    }
}
