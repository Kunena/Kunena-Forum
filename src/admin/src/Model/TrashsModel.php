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
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Trash Model for Kunena
 *
 * @since   Kunena 2.0
 */
class TrashsModel extends ListModel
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
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected bool $internalItems = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected bool $internalItemsOrder = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected bool $internalObject = false;

    /**
     * @param   array                $config   An array of configuration options (name, state, dbo, table_path, ignore_request).
     * @param   MVCFactoryInterface  $factory  The factory.
     *
     * @since   Kunena 6.3.0-BETA3
     * @throws  Exception
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id',
                'title',
                'topic',
                'category',
                'author',
                'ip',
                'time',
            ];
        }

        parent::__construct($config, $factory);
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
        $id .= ':' . $this->getState('filter.title');
        $id .= ':' . $this->getState('filter.topic');
        $id .= ':' . $this->getState('filter.category');
        $id .= ':' . $this->getState('filter.author');
        $id .= ':' . $this->getState('filter.ip');
        $id .= ':' . $this->getState('filter.time');
        $id .= ':' . $this->context;

        return parent::getStoreId($id);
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
    protected function populateState($ordering = 'id', $direction = 'asc')
    {
        $app = Factory::getApplication();

        // Adjust the context to support modal layouts.
        $layout        = $app->getInput()->get('layout', 'messages');
        $this->context = 'com_kunena.admin.trashs';

        if ($layout) {
            $this->context .= '.' . $layout;
        }

        // Set the filtername to get the correct filter layout on the view
        $this->filterFormName = 'filter_trashs_' . $layout;

        $this->context .= '.' . $layout;
        // $this->setState('com_kunena.admin.trashs.layout', $layout);

        $search = $this->getUserStateFromRequest($this->context . '.filter.search', 'filter_search');
        $this->setState('filter.search', $search);

        // List state information.
        parent::populateState($ordering, $direction);
    }

    /**
     * Build an SQL query to load the list data.
     *
     * @since   Kunena 6.0
     */
    protected function getListQuery(): QueryInterface
    {
        // Create a new query object.
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $app    = Factory::getApplication();
        $layout = $app->getInput()->get('layout', 'messages');

        if ($layout == 'messages') {
            // Select the required fields from the table.
            $query->select(
                $this->getState(
                    'list.select',
                    'km.id AS id, km.subject AS title, kt.subject AS topic, kc.name AS category, COALESCE(u.name, km.name) AS author, km.ip AS ip, km.time AS time,
                    km.catid AS category_id, km.thread AS topic_id, km.deleted_time as deleted_time'
                )
            );
            $query->from($db->quoteName('#__kunena_messages', 'km'));

            // Join over the users for the linked user.
            $query->join('LEFT', $db->quoteName('#__users', 'u') . ' ON km.userid = u.id');

            // Join over the topics.
            $query->join('LEFT', $db->quoteName('#__kunena_topics', 'kt') . ' ON km.thread = kt.id');

            // Join over the category.
            $query->join('LEFT', $db->quoteName('#__kunena_categories', 'kc') . ' ON km.catid = kc.id');

            // Only deleted messages
            $query->where($db->quoteName('km.hold') . ' IN (2,3)');
        } else {
            // Select the required fields from the table.
            $query->select(
                $this->getState(
                    'list.select',
                    'kt.id AS id, kt.subject AS title, kc.name AS category, COALESCE(u.name, km.name) AS author, km.ip AS ip, kt.first_post_time AS time,
                    kt.category_id AS category_id, kt.id AS topic_id'
                )
            );
            $query->from($db->quoteName('#__kunena_topics', 'kt'));

            // Join over the users for the linked user.
            $query->join('LEFT', $db->quoteName('#__users', 'u') . ' ON kt.first_post_userid = u.id');

            // Join over the messages.
            $query->join('LEFT', $db->quoteName('#__kunena_messages', 'km') . ' ON kt.first_post_id = km.id');

            // Join over the category.
            $query->join('LEFT', $db->quoteName('#__kunena_categories', 'kc') . ' ON kt.category_id = kc.id');

            // Only deleted messages
            self::onlyTopicsOfTheTrash($query, $db);
        }

        // Filter by search.
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            $search = $db->quote('%' . $db->escape($search, true) . '%');
            // The name of the forum is the user name by default: a search for it found nothing when the real name is another one.
            $query->where('(km.subject LIKE ' . $search . ' OR kt.subject LIKE ' . $search . ' OR kc.name LIKE ' . $search . ' OR COALESCE(u.name, km.name) LIKE ' . $search . ' OR u.username LIKE ' . $search . ' OR km.ip LIKE ' . $search . ')');
        }

        // Add the list ordering clause.
        // A list[] in the request without ordering (list[limit] only) leaves both empty: "ORDER BY  " broke the query.
        $direction = strtoupper((string) $this->getState('list.direction'));
        $direction = \in_array($direction, ['ASC', 'DESC'], true) ? $direction : 'ASC';
        $ordering  = strtoupper((string) $this->getState('list.ordering')) ?: 'ID';
        $query->order($db->escape($ordering . ' ' . $direction));

        // The id last: rows with the same value had no order of their own, so one could be on two pages of the list and another on none.
        $query->order($db->escape('ID ' . $direction));

        return $query;
    }

    /**
     * The topics which the trash shows.
     *
     * @param   QueryInterface     $query  A query on the topics (kt).
     * @param   DatabaseInterface  $db     The database.
     *
     * @since   Kunena 8.0
     */
    private static function onlyTopicsOfTheTrash(QueryInterface $query, DatabaseInterface $db): void
    {
        $query->where($db->quoteName('kt.hold') . ' IN (2,3)');

        // The link of a moved topic only when it was deleted on its own (state 2 with the mark of KunenaTopic::publish(), or 3 before): the one of a deleted
        // topic goes with it, and a move back, a merge of topics and one of categories hide links (state 2 too) of topics which nobody deleted.
        $query->join('LEFT', $db->quoteName('#__kunena_topics', 'target') . ' ON ' . $db->quoteName('target.id') . ' = ' . $db->quoteName('kt.moved_id'))
            ->where('(' . $db->quoteName('kt.moved_id') . ' = 0 OR (' . $db->quoteName('target.hold') . ' < 2 AND ('
                . $db->quoteName('kt.hold') . ' = 3 OR ' . $db->quoteName('kt.params') . ' LIKE ' . $db->quote('%deletedLink%') . ')))');
    }

    /**
     * The number of topics which the trash shows, for the dashboard.
     *
     * @param   DatabaseInterface  $db  The database.
     *
     * @since   Kunena 8.0
     */
    public static function countTopics(DatabaseInterface $db): int
    {
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_topics', 'kt'));
        self::onlyTopicsOfTheTrash($query, $db);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * Function to purge Topics in trashbin
     *
     * @param   array $cid  The topics to purge
     *
     * @since  Kunena 7.0.0
     */
    public function purgeTopics(array $cid): bool
    {
        $app        = Factory::getApplication();
        $topics     = KunenaTopicHelper::getTopics($cid, 'none');
        $topicIds   = [];
        $categories = [];
        $success    = \true;

        foreach ($topics as $topic) {
            // Only a topic of the trash is deleted for good: the ids come from the request, and any live topic went.
            if ((int) $topic->hold < KunenaForum::DELETED) {
                continue;
            }

            $topicIds[]                      = $topic->id;
            $categories[$topic->category_id] = $topic->category_id;

            // One which cannot be deleted does not stop the others, and what was deleted is counted below.
            try {
                // The posts and the thanks of the users are counted once, below: for each topic it read all users of the forum.
                if (!$topic->delete(false)) {
                    throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                }
            } catch (Exception $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
                $success = \false;
            }
        }

        if ($topicIds) {
            KunenaTopicHelper::recount($topicIds);
            KunenaCategoryHelper::recountBatch(array_values($categories));
            KunenaUserHelper::recount();
            KunenaMessageThankyouHelper::recount();
        }

        return $success;
    }

    /**
     * Function to purge messages in trashbin
     *
     * @param   array $cid  The messages to purge
     * @param   int   $age  The minimum age to delete the messages for
     *
     * @since  Kunena 7.0.0
     */
    public function purgeMessages(array $cid, $age = 0): bool
    {
        $app        = Factory::getApplication();
        $messages   = KunenaMessageHelper::getMessages($cid, 'none');
        $date       = (new Date('now - ' . $age . ' days'))->toUnix();
        $processed  = \false;
        $success    = \true;
        $topicIds   = [];
        $categories = [];

        foreach ($messages as $message) {
            // Only a message of the trash is deleted for good: the ids come from the request, and any live message went.
            if ((int) $message->hold < KunenaForum::DELETED) {
                continue;
            }

            if ($message->deleted_time < $date || $age === 0) {
                // One which cannot be deleted does not stop the others (the purge task takes the oldest first: it never came past that
                // one), and what was deleted is counted below.
                try {
                    if (!$message->delete()) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }
                } catch (Exception $e) {
                    $app->enqueueMessage($e->getMessage(), 'error');
                    $success = \false;
                }

                $processed = \true;
                $target    = KunenaMessageHelper::get($message->id);
                $topic     = KunenaTopicHelper::get($target->getTopic());

                // The count of the files of the topic comes from the recount below. It was lowered here for every message and the
                // topic saved: after the purge of its last message the topic was deleted already, and the save wrote it back as a
                // topic without a message.
                $topicIds[$topic->id]            = $topic->id;
                $categories[$topic->category_id] = $topic->category_id;
            }
        }

        if ($processed) {
            KunenaTopicHelper::recount(array_values($topicIds));
            KunenaCategoryHelper::recountBatch(array_values($categories));
        }

        return $success;
    }
}
