<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Topic.User.Read
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Topic\User\Read;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class \Kunena\Forum\Libraries\Forum\Topic\User\Read\ReadHelper
 *
 * @since   Kunena 6.0
 */
abstract class KunenaTopicUserReadHelper
{
    /**
     * @var     array<array<KunenaRead|null>>
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * @var     array|KunenaRead[]
     * @since   Kunena 6.0
     */
    protected static mixed $_topics = [];

    /**
     * Returns \Kunena\Forum\Libraries\Forum\Topic\User\Read\Read object.
     *
     * @param   mixed  $topic   User topic to load.
     * @param   mixed  $user    user
     * @param   bool   $reload  reload
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function get($topic = null, $user = null, $reload = false): KunenaRead
    {
        if ($topic instanceof KunenaTopic) {
            $topic = $topic->id;
        }

        $topic = \intval($topic);
        $user  = KunenaUserHelper::get($user);

        if ($topic < 1) {
            return new KunenaRead(null, $user);
        }

        if (!$user->userid) {
            return new KunenaRead($topic, 0);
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
     * @param   array|bool|int  $ids   ids
     * @param   mixed           $user  user
     *
     * @return  KunenaRead[]
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getTopics($ids = false, $user = null)
    {
        $user = KunenaUserHelper::get($user);

        if ($ids === false) {
            return array_filter(self::$_instances[$user->userid] ?? []);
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
     * @param   array       $ids   ids
     * @param   KunenaUser  $user  user
     *
     * @since   Kunena 6.0
     *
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

        if ($ids === []) {
            return;
        }

        $idlist = implode(',', $ids);
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_user_read'))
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
                $instance = new KunenaRead();
                $instance->bind($results[$id]);
                $instance->exists(true);
                self::$_instances [$user->userid][$id] = self::$_topics [$id][$user->userid] = $instance;
            } else {
                self::$_instances [$user->userid][$id] = self::$_topics [$id][$user->userid] = new KunenaRead($id, $user->userid);
            }
        }

        unset($results);
    }

    /**
     * The read marks of a topic whose messages were split into a new topic: what a user has read stays read. The new topic had no marks, so its
     * messages were new again to everybody.
     *
     * @param   KunenaTopic  $old  The topic which was split.
     * @param   KunenaTopic  $new  The new topic with some of its messages.
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public static function copy(KunenaTopic $old, KunenaTopic $new): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        try {
            $db->setQuery(
                'INSERT IGNORE INTO ' . $db->quoteName('#__kunena_user_read')
                . ' (' . implode(', ', $db->quoteName(['user_id', 'topic_id', 'category_id', 'message_id', 'time'])) . ')'
                . ' SELECT ' . $db->quoteName('user_id') . ', ' . (int) $new->id . ', ' . (int) $new->category_id . ', '
                . $db->quoteName('message_id') . ', ' . $db->quoteName('time')
                . ' FROM ' . $db->quoteName('#__kunena_user_read') . ' WHERE ' . $db->quoteName('topic_id') . ' = ' . (int) $old->id,
            )->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        self::reloadTopic($new->id);

        return true;
    }

    /**
     * The read marks of a topic which is merged into another one.
     *
     * A user who read only one of the two topics has not read the messages of the other one: his mark is put before the oldest of
     * them (it was kept, and it made the messages of the other topic which are older than it read, so its "new" marker went).
     *
     * @param   KunenaTopic  $old           The topic which is merged.
     * @param   KunenaTopic  $new           The topic which it is merged into.
     * @param   int          $newFirstTime  The time of the first message of $new before the merge (its first post can be one of
     *                                      $old after it); 0 when it is not known.
     * @param   bool         $shown         The messages of $old are shown in $new. Those of a topic which waits for approval or is deleted are not:
     *                                      they are not new to the readers of $new, whose marks stay.
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function merge(KunenaTopic $old, KunenaTopic $new, int $newFirstTime = 0, bool $shown = true): bool
    {
        $db       = Factory::getContainer()->get('DatabaseDriver');
        $oldFirst = (int) $old->first_post_time;

        // The users who read only the topic into which the other one is merged: the messages of the other one are new to them.
        if ($shown && $oldFirst > 0) {
            $query0 = $db->createQuery();
            $query0->update($db->quoteName('#__kunena_user_read', 'ur'))
                ->leftJoin($db->quoteName('#__kunena_user_read', 'o') . ' ON ' . $db->quoteName('o.user_id') . ' = ' . $db->quoteName('ur.user_id') . ' AND ' . $db->quoteName('o.topic_id') . ' = ' . $db->quote($old->id))
                ->set($db->quoteName('ur.time') . ' = LEAST(' . $db->quoteName('ur.time') . ', ' . ($oldFirst - 1) . ')')
                ->where($db->quoteName('ur.topic_id') . ' = ' . $db->quote($new->id))
                ->where($db->quoteName('o.user_id') . ' IS NULL');
            $queries[] = $query0;
        }

        // Move all user topics which do not exist in new topic: the messages of the new topic are new to these users.
        $query1 = $db->createQuery();
        $query1->update($db->quoteName('#__kunena_user_read', 'ur'))
            ->leftJoin($db->quoteName('#__kunena_user_read', 'n') . ' ON ' . $db->quoteName('n.user_id') . ' = ' . $db->quoteName('ur.user_id') . ' AND ' . $db->quoteName('n.topic_id') . ' = ' . $db->quote($new->id))
            ->set($db->quoteName('ur.topic_id') . ' = ' . $db->quote($new->id))
            ->set($db->quoteName('ur.category_id') . ' = ' . $db->quote($new->category_id))
            ->where($db->quoteName('ur.topic_id') . ' = ' . $db->quote($old->id))
            ->where($db->quoteName('n.user_id') . ' IS NULL');

        if ($newFirstTime > 0) {
            $query1->set($db->quoteName('ur.time') . ' = LEAST(' . $db->quoteName('ur.time') . ', ' . ($newFirstTime - 1) . ')');
        }

        $queries[] = $query1;

        // Merge user topics information that exists in both topics
        $query2 = $db->createQuery();
        $query2->update($db->quoteName('#__kunena_user_read', 'ur'))
            ->innerJoin($db->quoteName('#__kunena_user_read', 'o') . ' ON ' . $db->quoteName('o.user_id') . ' = ' . $db->quoteName('ur.user_id'))
            ->set($db->quoteName('ur.message_id') . ' = LEAST(o.message_id, ur.message_id)')
            ->set($db->quoteName('ur.time') . ' = LEAST(o.time, ur.time)')
            ->where($db->quoteName('ur.topic_id') . ' = ' . $db->quote($new->id))
            ->where($db->quoteName('o.topic_id') . ' = ' . $db->quote($old->id));

        if ($shown) {
            $queries[] = $query2;
        }

        // Delete all user topics from the shadow topic
        $query3 = $db->createQuery();
        $query3->delete($db->quoteName('#__kunena_user_read'))
            ->where($db->quoteName('topic_id') . ' = ' . $db->quote($old->id));
        $queries[] = $query3;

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
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function move(KunenaTopic $old, KunenaTopic $new): bool
    {
        // Update database
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_user_read'))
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
     * A move gives a message of the same second as the one before it the next second: the mark of who has read it goes with it, else the
     * message is new again.
     *
     * @param   int  $topicId  The topic which has the messages now.
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public static function followMessages(int $topicId): bool
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_user_read', 'ur'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('ur.message_id'))
            ->set($db->quoteName('ur.time') . ' = ' . $db->quoteName('m.time'))
            ->where($db->quoteName('ur.topic_id') . ' = ' . $topicId)
            ->where($db->quoteName('m.thread') . ' = ' . $topicId)
            ->where($db->quoteName('m.time') . ' > ' . $db->quoteName('ur.time'));

        try {
            $db->setQuery($query)->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        self::reloadTopic($topicId);

        return true;
    }

    /**
     * @param   int  $days  days
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function purge($days = 365): bool
    {
        // Purge items that are older than x days (defaulting to a year)
        $db        = Factory::getContainer()->get('DatabaseDriver');
        $timestamp = Factory::getDate()->toUnix() - 60 * 60 * 24 * $days;
        $query     = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_user_read'))
            ->where($db->quoteName('time') . ' < ' . $db->quote($timestamp));
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return true;
    }

    /**
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function recount(): bool
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_user_read', 'ur'))
            ->innerJoin($db->quoteName('#__kunena_topics', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('ur.topic_id'))
            ->set($db->quoteName('ur.category_id') . ' = ' . $db->quoteName('t.category_id'));
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return true;
    }

    /**
     * @param   int  $id  id
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function reloadTopic(int $id): void
    {
        if (empty(self::$_topics [$id])) {
            return;
        }

        $idlist = implode(',', array_keys(self::$_topics [$id]));
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_user_read'))
            ->where($db->quoteName('user_id') . ' IN (' . $idlist . ')')
            ->andWhere($db->quoteName('topic_id') . ' = ' . $db->quote($id));
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadAssocList('user_id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        // The rows of the users which are loaded; a user without a row (he has no row for the topic any more) gets an empty one.
        foreach (self::$_topics [$id] as $instance) {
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
