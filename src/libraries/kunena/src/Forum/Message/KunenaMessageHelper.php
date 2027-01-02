<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Message
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Message;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Database\KunenaTransaction;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaAfterSaveEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Tables\TableKunenaMessages;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use stdClass;

/**
 * Kunena Forum Message Helper Class
 *
 * @since   Kunena 6.0
 */
abstract class KunenaMessageHelper
{
    /**
     * @var     array<KunenaMessage|null>
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * @since   Kunena 6.0
     */
    protected static array $_location = [];

    /**
     * @var     array  ip => [userid => number of messages].
     * @since   Kunena 8.0
     */
    protected static array $_usersByIp = [];

    /**
     * Free up memory by cleaning up all cached items.
     *
     * @since   Kunena 6.0
     */
    public static function cleanup(): void
    {
        self::$_instances = [];
        self::$_location  = [];
        self::$_usersByIp = [];
    }

    /**
     * Tell the plugins (Smart Search) of messages which were changed in the database directly, not saved one by one.
     *
     * @param   int[]  $ids  The ids of the messages.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function indexAgain(array $ids): void
    {
        // Not in the middle of a transaction: the index empties tables, which stores the changes made so far.
        if (KunenaTransaction::isOpen()) {
            KunenaTransaction::after(static fn () => self::indexAgain($ids));

            return;
        }

        PluginHelper::importPlugin('kunena');

        $db         = Factory::getContainer()->get('DatabaseDriver');
        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);

        // No plugin wants to know it: all messages of a large category were read for nothing.
        if (!$dispatcher->countListeners('onKunenaAfterSave')) {
            return;
        }

        foreach (array_map(intval(...), $ids) as $id) {
            $known = \array_key_exists($id, self::$_instances);

            // The message as it is in the database now (its object of this request is the one before the change).
            self::get($id, true);

            $table = new TableKunenaMessages($db);
            $table->load($id);
            $dispatcher->dispatch('onKunenaAfterSave', new KunenaAfterSaveEvent('onKunenaAfterSave', ['com_kunena.message', &$table, false]));

            // The messages which are read for the plugins only are not kept: a large category used all the memory of the page.
            if (!$known) {
                unset(self::$_instances[$id]);
            }
        }
    }

    /**
     * Returns \Kunena\Forum\Libraries\Forum\Message\Message object.
     *
     * @param   KunenaMessage|int|null  $identifier  The message to load - Can be only an integer.
     * @param   bool                    $reload      reload
     *
     * @return  KunenaMessage  The message object.
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function get($identifier = null, $reload = false): KunenaMessage
    {
        if ($identifier instanceof KunenaMessage) {
            return $identifier;
        }

        $id = (int) $identifier;

        if ($id < 1) {
            return new KunenaMessage();
        }

        if (empty(self::$_instances[$id])) {
            $instance = new KunenaMessage();

            // Only load messages which haven't been preloaded before (including missing ones).
            $instance->load(!\array_key_exists($id, self::$_instances) ? $id : null);
            $instance->id          = $id;
            self::$_instances[$id] = $instance;
        } elseif ($reload) {
            self::$_instances[$id]->load();
        }

        return self::$_instances[$id];
    }

    /**
     * Get last IP address used by the user
     *
     * @param   int  $userid  userid
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function getLastUserIP(int $userid): string|false
    {
        if (!$userid) {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->createQuery();
        $query->select($db->quoteName('ip'))
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('userid') . ' = ' . $db->quote($userid))
            ->order($db->quoteName('time') . ' DESC');
        $query->setLimit(1);
        $db->setQuery($query);

        try {
            $ip = $db->loadResult();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return $ip ?: false;
    }

    /**
     * The registered users who posted messages from these IP addresses, whatever the state of the messages. The addresses
     * which are not in the cache of the request are looked up in one query.
     *
     * @param   DatabaseInterface  $db   The database.
     * @param   string[]           $ips  The IP addresses (the empty ones are ignored).
     *
     * @return  array  ip => [userid => number of messages], the most messages first, then by user id.
     *
     * @since   Kunena 8.0
     */
    public static function getUsersByIp(DatabaseInterface $db, array $ips): array
    {
        $ips     = array_unique(array_filter(array_map(strval(...), $ips), static fn (string $ip): bool => $ip !== ''));
        $missing = array_diff($ips, array_keys(self::$_usersByIp));

        if ($missing !== []) {
            foreach ($missing as $ip) {
                self::$_usersByIp[$ip] = [];
            }

            // The messages are counted first, in the key (ip, userid) alone, and the users are joined to the counts: joined to each
            // message, MySQL read every row of the address and sorted them (260 ms on a topic page for 60,000 messages of one
            // address, as on a site behind a proxy which does not pass the address of the visitor).
            $counts = $db->createQuery()
                ->select([$db->quoteName('m.ip'), $db->quoteName('m.userid'), 'COUNT(*) AS ' . $db->quoteName('posts')])
                ->from($db->quoteName('#__kunena_messages', 'm'))
                ->where($db->quoteName('m.userid') . ' > 0')
                ->where($db->quoteName('m.ip') . ' IN (' . implode(',', array_map([$db, 'quote'], $missing)) . ')')
                ->group([$db->quoteName('m.ip'), $db->quoteName('m.userid')])
                ->alias('c');

            $query = $db->createQuery()
                ->select([$db->quoteName('c.ip'), $db->quoteName('c.userid'), $db->quoteName('c.posts')])
                ->from($counts)
                ->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('c.userid'))
                ->order([$db->quoteName('c.posts') . ' DESC', $db->quoteName('c.userid') . ' ASC']);

            foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
                if (isset(self::$_usersByIp[$row->ip])) {
                    self::$_usersByIp[$row->ip][(int) $row->userid] = (int) $row->posts;
                }
            }
        }

        $result = [];

        foreach ($ips as $ip) {
            $result[$ip] = self::$_usersByIp[$ip];
        }

        return $result;
    }

    /**
     * @param   bool|array|int  $categories  categories
     * @param   int             $limitstart  limitstart
     * @param   int             $limit       limit
     * @param   array           $params      params
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getLatestMessages($categories = false, $limitstart = 0, $limit = 0, $params = []): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');

        $reverse     = isset($params['reverse']) ? (int) $params['reverse'] : 0;
        $orderby     = isset($params['orderby']) ? (string) $params['orderby'] : $db->quoteName('m.time') . ' DESC';
        $starttime   = isset($params['starttime']) ? (int) $params['starttime'] : 0;
        $mode        = $params['mode'] ?? 'recent';
        $user        = $params['user'] ?? false;
        $where       = isset($params['where']) ? (string) $params['where'] : '';
        $childforums = isset($params['childforums']) && (bool) $params['childforums'];

        // On a multilingual site the messages of the topics of another language are left out.
        if (KunenaMultilanguage::isEnabled() && ($params['language'] ?? '') !== 'all') {
            $language = isset(KunenaMultilanguage::getLanguages()[$params['language'] ?? '']) ? $params['language'] : KunenaMultilanguage::getCurrent();
            $where    = ($where ? $where . ' AND ' : '') . $db->quoteName('m.thread') . ' NOT IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_topics')
                . ' WHERE ' . $db->quoteName('language') . ' NOT IN (' . $db->quote('*') . ', ' . $db->quote($language) . '))';
        }
        $view        = Factory::getApplication()->getInput()->getCmd('view');

        if ($limit < 1 && empty($params['nolimit'])) {
            if ($view == 'search') {
                $limit = KunenaFactory::getConfig()->messagesPerPageSearch;
            } elseif ($view == 'topics') {
                $limit = KunenaFactory::getConfig()->threadsPerPage;
            } else {
                $limit = KunenaFactory::getConfig()->messagesPerPage;
            }
        }

        $query = $db->createQuery();
        $query->select('m.*')
            ->select($db->quoteName('t.message'))
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.mesid'))
            ->order($orderby);

        $authorise = 'read';
        $hold      = 'm.hold = 0';
        $userfield = 'm.userid';

        switch ($mode) {
            case 'unapproved':
                $authorise = 'approve';
                // Not a reply which waits for its date only: no moderator has to approve it (as in the queue of the moderation).
                // Nor one of a topic in the trash: it can not be approved before the topic is restored.
                $hold = $db->quoteName('m.hold') . ' = 1 AND (' . $db->quoteName('m.scheduled_time') . ' = 0 OR ' . $db->quoteName('m.scheduled_review') . ' <> 0)'
                    . ' AND ' . $db->quoteName('m.thread') . ' NOT IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_topics')
                    . ' WHERE ' . $db->quoteName('hold') . ' >= ' . KunenaForum::DELETED . ')';
                break;
            case 'deleted':
                $authorise = 'undelete';
                $hold      = $db->quoteName('m.hold') . ' >= 2';
                break;
            case 'mythanks':
                $userfield = 'th.userid';
                $query->innerJoin($db->quoteName('#__kunena_thankyou', 'th') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('th.postid'));
                break;
            case 'thankyou':
                $userfield = 'th.targetuserid';
                $query->innerJoin($db->quoteName('#__kunena_thankyou', 'th') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('th.postid'));
                break;
            case 'recent':
            default:
        }

        if (\is_array($categories) && \in_array(0, $categories)) {
            $categories = false;
        }

        // With the subcategories: the chosen section only has to be readable. Its moderator of one subcategory may approve nothing in the section
        // itself, and the posts which wait in his subcategory were not found. The right is checked for each category below.
        $right      = $childforums && !$reverse && $authorise !== 'read' ? 'read' : 'topic.' . $authorise;
        $categories = KunenaCategoryHelper::getCategories($categories, $reverse, $right);

        if ($childforums) {
            $categories += KunenaCategoryHelper::getChildren($categories, -1, ['action' => 'topic.' . $authorise]);
        }

        $catlist = [];

        // The channels of a category are searched with the right which the category needed: the unapproved or deleted messages of a
        // channel only for who may approve or undelete them there.
        $channelAction = $authorise === 'read' ? 'read' : 'topic.' . $authorise;

        foreach ($categories as $category) {
            if ($view == 'search') {
                if ($category->isAuthorised('read')) {
                    $catlist += $category->getChannels($channelAction);
                }
            } else {
                $catlist += $category->getChannels($channelAction);
            }
        }

        // The deleted messages of the categories where the user sees them ("Show deleted messages"), when the caller asks for it (the
        // search): the right to restore is that of every moderator, and the search showed the text of the deleted posts which the
        // topic refuses him (the lists of the deleted topics and messages filter them so already).
        if ($mode === 'deleted' && !empty($params['seeDeleted'])) {
            $catlist = KunenaAccess::getInstance()->filterSeeDeleted($catlist, KunenaUserHelper::getMyself());
        }

        if (\count($catlist) > 0) {
            $allowed = implode(',', array_map(intval(...), array_keys($catlist)));
            $query->where($db->quoteName('m.catid') . ' IN (' . $allowed . ')');
        } else {
            // No readable category: the messages of other categories must not be listed.
            return [0, []];
        }

        $query->where($hold);

        // Categories where the users only see their own topics.
        $own = KunenaCategoryHelper::getOwnTopicsOnlyWhere(null, $db->quoteName('m.catid'), $db->quoteName('m.thread'), true);

        if ($own) {
            $query->where($own);
        }

        if ($user) {
            $query->where($db->quoteName($userfield) . ' = ' . $db->quote($user));
        }

        // Negative time means no time
        if ($starttime === 0) {
            $starttime = KunenaFactory::getSession()->lasttime;
        } elseif ($starttime > 0) {
            $starttime = Factory::getDate()->toUnix() - ($starttime * 3600);
        }

        if ($starttime > 0) {
            $query->where('m.time > ' . $db->quote($starttime));
        }

        if ($where) {
            $query->where($where);
        }

        $cquery = clone $query;
        $cquery->clear('select')
            ->clear('order')
            ->select('COUNT(*)');
        $db->setQuery($cquery);

        try {
            $total = (int) $db->loadResult();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return [0, []];
        }

        if (!$total) {
            return [0, []];
        }

        // If out of range, use last page
        if ($limit && $total <= $limitstart) {
            $limitstart = max(0, (int) ceil($total / $limit) - 1) * $limit;
        }

        $query->setLimit($limit, $limitstart);
        $db->setQuery($query);

        try {
            $results = $db->loadAssocList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return [0, []];
        }

        $messages = [];

        if (!empty($results)) {
            foreach ($results as $result) {
                $instance = new KunenaMessage($result);
                $instance->exists(true);
                self::$_instances[$instance->id]  = $instance;
                $messages[$instance->id]          = $instance;
            }
        }

        unset($results);

        return [$total, $messages];
    }

    /**
     * @param   int          $mesid      mesid
     * @param   null|string  $direction  direction
     * @param   null|array   $hold       hold
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function getLocation(int $mesid, $direction = null, $hold = null): int
    {
        $direction ??= KunenaUserHelper::getMyself()->getMessageOrdering();

        // The own messages of the user which wait for approval: the page of the topic shows them to him (filterByHoldOrOwnUnapproved()),
        // so they are counted for him too. They were not, and the link of a message of a topic with one of them opened a page before
        // the page of the message (a topic which waits for approval: every message of its author was on the first page).
        $own = 0;

        if (!$hold) {
            $me           = KunenaUserHelper::getMyself();
            $mes_instance = self::get($mesid);

            if ($mes_instance->exists()) {
                $hold         = KunenaAccess::getInstance()->getAllowedHold($me->userid, $mes_instance->catid, false);
                $own          = $me->exists() && !isset($hold[1]) ? (int) $me->userid : 0;

                // Counted only in a topic where the user has such messages: the count joins every message of the topic to the
                // message, once for each message of the page of the topic, also when the user has none.
                if ($own > 0 && !KunenaTopicHelper::hasUnapprovedOf((int) $mes_instance->thread, $own)) {
                    $own = 0;
                }
            }
        }

        if (!isset(self::$_location[$mesid])) {
            self::loadLocation([$mesid]);
        }

        $location = self::$_location[$mesid];
        $count    = 0;

        foreach ($location->hold as $meshold => $values) {
            if (isset($hold[$meshold])) {
                $count += $values[$direction == 'asc' ? 'before' : 'after'];

                if ($direction == 'both') {
                    $count += $values['before'];
                }
            }
        }

        if ($own > 0) {
            $values = self::ownUnapprovedAround($mesid, $own);
            $count += $values[$direction == 'asc' ? 'before' : 'after'] + ($direction == 'both' ? $values['before'] : 0);
        }

        return $count;
    }

    /**
     * The messages of the user which wait for approval in the topic of the message, before it and after it (in the order of the
     * page of the topic: the time, then the id).
     *
     * @param   int  $mesid   The message.
     * @param   int  $userid  The user.
     *
     * @return  array{before: int, after: int}
     *
     * @since   Kunena 8.0
     */
    public static function ownUnapprovedAround(int $mesid, int $userid): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select(
                'SUM(mm.time < m.time OR (mm.time = m.time AND mm.id < m.id)) AS before_count,'
                . ' SUM(mm.time > m.time OR (mm.time = m.time AND mm.id > m.id)) AS after_count',
            )
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'mm') . ' ON ' . $db->quoteName('m.thread') . ' = ' . $db->quoteName('mm.thread'))
            ->where($db->quoteName('m.id') . ' = ' . $mesid)
            ->where($db->quoteName('mm.hold') . ' = 1')
            ->where($db->quoteName('mm.userid') . ' = ' . $userid);

        try {
            $row = $db->setQuery($query)->loadObject();
        } catch (ExecutionFailureException) {
            $row = null;
        }

        return ['before' => (int) ($row->before_count ?? 0), 'after' => (int) ($row->after_count ?? 0)];
    }

    /**
     * @param   bool|array|int  $ids        ids
     * @param   string          $authorise  authorise
     *
     * @return  KunenaMessage[]
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getMessages($ids = false, $authorise = 'read'): array
    {
        if ($ids === false) {
            return array_filter(self::$_instances);
        }

        if (\is_array($ids)) {
            $ids = array_unique($ids);
        } else {
            $ids = [$ids];
        }

        self::loadMessages($ids);

        // Preload topics once to avoid per-message topic hydration during isAuthorised().
        $topicids = [];

        foreach ($ids as $id) {
            if (!empty(self::$_instances[$id])) {
                $topicids[(int) self::$_instances[$id]->thread] = (int) self::$_instances[$id]->thread;
            }
        }

        if ($topicids !== []) {
            // Without a check: it kept the answer for the page (a category of another forum is refused), which a later question got too.
            KunenaTopicHelper::getTopics($topicids, 'none');
        }

        $list = [];

        foreach ($ids as $id) {
            if (!empty(self::$_instances[$id]) && self::$_instances[$id]->isAuthorised($authorise, null)) {
                $list[$id] = self::$_instances[$id];
            }
        }

        return $list;
    }

    /**
     * @param   mixed   $topic      topic
     * @param   int     $start      start
     * @param   int     $limit      limit
     * @param   string  $ordering   ordering
     * @param   int     $hold       hold
     * @param   bool    $orderbyid  orderbyid
     *
     * @return  KunenaMessage[]
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getMessagesByTopic($topic, $start = 0, $limit = 0, $ordering = 'ASC', $hold = 0, $orderbyid = false): array
    {
        $topic = KunenaTopicHelper::get($topic);

        if (!$topic->exists()) {
            return [];
        }

        $total = $topic->getTotal();

        if ($start < 0) {
            $start = 0;
        }

        if ($limit < 1) {
            $limit = KunenaFactory::getConfig()->messagesPerPage;
        }

        // If out of range, use last page
        if ($limit && $total <= $start) {
            $start = max(0, (int) ceil($total / $limit) - 1) * $limit;
        }

        $ordering = strtoupper($ordering);

        if ($ordering !== 'DESC') {
            $ordering = 'ASC';
        }

        return self::loadMessagesByTopic($topic->id, $start, $limit, $ordering, $hold, $orderbyid);
    }

    /**
     * @param   array  $ids  ids
     *
     * @return  array|boolean
     *
     * @since   Kunena 5.0.3
     *
     * @throws  Exception
     */
    public static function getMessagesByTopics(array $ids)
    {
        if ($ids === []) {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $idlist = implode(',', $ids);
        $query  = $db->createQuery();
        $query->select(['m.*', 't.message'])
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.mesid'))
            ->where($db->quoteName('m.thread') . ' IN (' . $idlist . ')')
            ->andWhere($db->quoteName('m.hold') . ' = 0');
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadAssocList('id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $results;
    }

    /**
     * Get the messages from users given
     *
     * @return  array  The topics of the posts of the users (objects with their thread).
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function getMessagesFromUsers(array $users)
    {
        $list = [];

        foreach ($users as $user) {
            if ($user instanceof KunenaUser) {
                $list[] = (int) $user->userid;
            } elseif ($user instanceof User) {
                $list[] = (int) $user->id;
            } else {
                $list[] = (int) $user;
            }
        }

        // No users: no topics (nothing was returned, and the list of the moderators went through null).
        if ($list === []) {
            return [];
        }

        $userlist = implode(',', $list);

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->createQuery();
        $query->select($db->quoteName('thread'))
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('userid') . ' IN (' . $userlist . ')')
            // A published post only: a topic whose answer was deleted, or still waits for its approval, has no answer anybody saw,
            // and it was left out of the topics which need the attention of the staff.
            ->where($db->quoteName('hold') . ' = ' . KunenaForum::PUBLISHED)
            ->group($db->quoteName('thread'));

        $db->setQuery($query);

        $threads = [];

        try {
            $threads = (array) $db->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $threads;
    }

    /**
     * @param   array|string  $mesids  mesid
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function loadLocation($mesids): void
    {
        // NOTE: if you already know the location using this code just takes resources
        if (!\is_array($mesids)) {
            $mesids = explode(',', $mesids);
        }

        $ids = [];

        foreach ($mesids as $id) {
            if ($id instanceof KunenaMessage) {
                $id = $id->id;
            } else {
                $id = (int) $id;
            }

            if (!isset(self::$_location[$id])) {
                $ids[$id]                    = $id;
                self::$_location[$id]        = new stdClass();
                self::$_location[$id]->hold  = ['before' => 0, 'after' => 0];
            }
        }

        if ($ids === []) {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        foreach (array_chunk($ids, 100) as $chunk) {
            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'catid', 'thread', 'time', 'hold']))
                ->from($db->quoteName('#__kunena_messages'))
                ->where($db->quoteName('id') . ' IN (' . implode(',', array_map(intval(...), $chunk)) . ')');

            try {
                $targets = (array) $db->setQuery($query)->loadObjectList('id');
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                continue;
            }

            $byThread = [];

            foreach ($targets as $target) {
                $instance              = self::$_location[(int) $target->id];
                $instance->id          = (int) $target->id;
                $instance->category_id = (int) $target->catid;
                $instance->topic_id    = (int) $target->thread;

                $byThread[(int) $target->thread][(int) $target->id] = $target;
            }

            $few = [];

            // A topic is read on its own from three messages on. A list of topics looks up two messages of each topic (the first or
            // the first unread one, and the last): they stay in one query for the whole list.
            foreach ($byThread as $thread => $messages) {
                if (\count($messages) < 3) {
                    $few += $messages;
                } else {
                    self::loadLocationOfTopic($db, $thread, $messages);
                }
            }

            if ($few !== []) {
                self::loadLocationOfMessages($db, $few);
            }
        }
    }

    /**
     * The places of messages of topics which have only one or two of them in the lookup (a list of topics), in two queries: the number
     * of the messages of each topic and state, then for each message the messages of its state on its nearer side (before or after
     * it), counted in the key of the topic. The link of the last message of a topic counts the few after it, the first unread one of a
     * long topic the few before it. (Each message was joined to every message of its topic: a list with a topic of 20,000 messages read
     * 20,000 rows for each of its messages.)
     *
     * @param   DatabaseInterface  $db        The database.
     * @param   object[]           $messages  The messages (id, thread, time, hold), by id.
     *
     * @since   Kunena 8.0
     */
    protected static function loadLocationOfMessages(DatabaseInterface $db, array $messages): void
    {
        $threads = [];

        foreach ($messages as $message) {
            $threads[(int) $message->thread] = (int) $message->thread;
        }

        $query = $db->createQuery()
            ->select([
                $db->quoteName('thread'),
                $db->quoteName('hold'),
                'COUNT(*) AS ' . $db->quoteName('total'),
                'MIN(' . $db->quoteName('time') . ') AS ' . $db->quoteName('first'),
                'MAX(' . $db->quoteName('time') . ') AS ' . $db->quoteName('last'),
            ])
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('thread') . ' IN (' . implode(',', $threads) . ')')
            ->group([$db->quoteName('thread'), $db->quoteName('hold')]);

        try {
            $states = (array) $db->setQuery($query)->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return;
        }

        $byThread = [];

        foreach ($states as $state) {
            $byThread[(int) $state->thread][(int) $state->hold] = $state;
        }

        // The messages of the same second are in the order of their ids, as on the page of the topic: they counted as neither before
        // nor after each other, so they had the same place, and the link of one of them opened the page of the other.
        $columns = [];
        $sides   = [];

        foreach ($messages as $id => $message) {
            $id   = (int) $id;
            $time = (int) $message->time;

            foreach ($byThread[(int) $message->thread] ?? [] as $hold => $state) {
                $before = $time - (int) $state->first <= (int) $state->last - $time;
                $sign   = $before ? '<' : '>';

                $sides[$id][$hold] = $before;
                $columns[]         = '(SELECT COUNT(*) FROM ' . $db->quoteName('#__kunena_messages')
                    . ' WHERE ' . $db->quoteName('thread') . ' = ' . (int) $message->thread . ' AND ' . $db->quoteName('hold') . ' = ' . $hold
                    . ' AND (' . $db->quoteName('time') . ' ' . $sign . ' ' . $time . ' OR (' . $db->quoteName('time') . ' = ' . $time . ' AND '
                    . $db->quoteName('id') . ' ' . $sign . ' ' . $id . '))) AS ' . $db->quoteName('side_' . $id . '_' . $hold);
            }
        }

        if ($columns === []) {
            return;
        }

        try {
            $counts = $db->setQuery($db->createQuery()->select($columns))->loadObject();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return;
        }

        foreach ($sides as $id => $holds) {
            foreach ($holds as $hold => $before) {
                $count = (int) $counts->{'side_' . $id . '_' . $hold};
                $other = (int) $byThread[(int) $messages[$id]->thread][$hold]->total - $count - ((int) $messages[$id]->hold === $hold ? 1 : 0);

                self::$_location[$id]->hold[$hold] = $before ? ['before' => $count, 'after' => $other] : ['before' => $other, 'after' => $count];
            }
        }
    }

    /**
     * The places of several messages of one topic: the topic is read once, and each row is compared with each message. (Joined to
     * every message of the topic once for each message, a page of search results in a topic of 20,000 messages read 300,000 rows.)
     *
     * @param   DatabaseInterface  $db        The database.
     * @param   int                $thread    The topic.
     * @param   object[]           $messages  The messages (id, time, hold), by id.
     *
     * @since   Kunena 8.0
     */
    protected static function loadLocationOfTopic(DatabaseInterface $db, int $thread, array $messages): void
    {
        $columns = [$db->quoteName('hold'), 'COUNT(*) AS ' . $db->quoteName('total')];

        foreach ($messages as $id => $message) {
            $time      = (int) $message->time;
            $columns[] = 'SUM(' . $db->quoteName('time') . ' < ' . $time . ' OR (' . $db->quoteName('time') . ' = ' . $time . ' AND '
                . $db->quoteName('id') . ' < ' . (int) $id . ')) AS ' . $db->quoteName('before_' . (int) $id);
        }

        $query = $db->createQuery()
            ->select($columns)
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('thread') . ' = ' . $thread)
            ->group($db->quoteName('hold'));

        try {
            $counts = (array) $db->setQuery($query)->loadObjectList();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return;
        }

        foreach ($messages as $id => $message) {
            foreach ($counts as $count) {
                $before = (int) $count->{'before_' . (int) $id};
                $self   = (int) $count->hold === (int) $message->hold ? 1 : 0;

                self::$_location[(int) $id]->hold[(int) $count->hold] = ['before' => $before, 'after' => (int) $count->total - $before - $self];
            }
        }
    }

    /**
     * @param   array  $ids  ids
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected static function loadMessages(array $ids): void
    {
        foreach ($ids as $i => $id) {
            $id = \intval($id);

            if (!$id || isset(self::$_instances[$id])) {
                unset($ids[$i]);
            }
        }

        if ($ids === []) {
            return;
        }

        $idlist = implode(',', $ids);
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('m.*, t.message')
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON m.id = t.mesid')
            ->where($db->quoteName('m.id') . ' IN (' . $idlist . ')');
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadAssocList('id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        foreach ($ids as $id) {
            if (isset($results[$id])) {
                $instance = new KunenaMessage($results[$id]);
                $instance->exists(true);
                self::$_instances[$id] = $instance;
            } else {
                self::$_instances[$id] = null;
            }
        }

        unset($results);
    }

    /**
     * @param   int     $topic_id   topic id
     * @param   int     $start      start
     * @param   int     $limit      limit
     * @param   string  $ordering   ordering
     * @param   int     $hold       hold
     * @param   bool    $orderbyid  orderbyid
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    protected static function loadMessagesByTopic(int $topic_id, $start = 0, $limit = 0, $ordering = 'ASC', $hold = 0, $orderbyid = false): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('m.*,t.message')
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.mesid'))
            ->where($db->quoteName('m.thread') . ' = ' . $db->quote($topic_id))
            ->andWhere($db->quoteName('m.hold') . ' IN (' . $hold . ')')
            // The id too, as getLocation() counts: messages of the same second (an import) came in any order, one on two pages and another on none.
            ->order($db->escape('m.time ' . $ordering . ', m.id ' . $ordering));
        $query->setLimit($limit, $start);
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadAssocList('id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        $location = ($orderbyid || $ordering == 'ASC') ? $start : KunenaTopicHelper::get($topic_id)->getTotal($hold) - $start - 1;
        $order    = ($ordering == 'ASC') ? 1 : -1;
        $list     = [];

        foreach ($results as $id => $result) {
            $instance = new KunenaMessage($result);
            $instance->exists(true);
            self::$_instances[$id]              = $instance;
            $list[$orderbyid ? $id : $location] = $instance;
            $location += $order;
        }

        unset($results);

        return $list;
    }

    /**
     * @param   bool|array|int  $topicids  topicids
     *
     * @return  boolean|integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function recount($topicids = false)
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if (\is_array($topicids)) {
            // An empty list means that there is nothing to recount (not "everything", and not an empty IN () clause).
            $topicids = array_values(array_filter(array_map(intval(...), $topicids)));

            if ($topicids === []) {
                return 0;
            }

            $where = $db->quoteName('m.thread') . ' IN (' . implode(',', $topicids) . ')';
        } elseif ((int) $topicids) {
            $where = $db->quoteName('m.thread') . ' = ' . $db->quote((int) $topicids);
        } else {
            $where = '';
        }

        // Update catid in all messages
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_topics', 'tt') . ' ON ' . $db->quoteName('tt.id') . ' = ' . $db->quoteName('m.thread'))
            ->set($db->quoteName('m.catid') . ' = ' . $db->quoteName('tt.category_id'));

        if ($where) {
            $query->where($where);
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
}
