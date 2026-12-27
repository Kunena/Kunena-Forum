<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Administrator
 * @subpackage    Models
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Model;

\defined('_JEXEC') or die();

use DateTime;
use DateTimeZone;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\QueryInterface;
use Throwable;

/**
 * Logs Model for Kunena
 *
 * @since 5.0
 */
class LogsModel extends ListModel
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
     * Constructor.
     *
     * @param   array  $config  An optional associative array of configuration settings.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id',
                'type',
                'user',
                'category',
                'topic',
                'target_user',
                'ip',
                'time',
                'time_start',
                'time_stop',
                'operation',
            ];
        }

        $app      = Factory::getApplication();
        $this->me = $app->getIdentity();

        parent::__construct($config);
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
        $id .= ':' . $this->getState('filter.id');
        $id .= ':' . $this->getState('filter.type');
        $id .= ':' . $this->getState('filter.user');
        $id .= ':' . $this->getState('filter.category');
        $id .= ':' . $this->getState('filter.topic');
        $id .= ':' . $this->getState('filter.target_user');
        $id .= ':' . $this->getState('filter.ip');
        $id .= ':' . $this->getState('filter.time_start');
        $id .= ':' . $this->getState('filter.time_stop');
        $id .= ':' . $this->getState('filter.operation');
        $id .= ':' . $this->getState('filter.usertypes');
        $id .= ':' . json_encode($this->getState('group'));

        return parent::getStoreId($id);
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
    protected function populateState($ordering = 'id', $direction = 'desc')
    {
        $app = Factory::getApplication();

        // Adjust the context to support modal layouts.
        $layout        = $app->getInput()->get('layout');
        $this->context = 'com_kunena.admin.logs';

        if ($layout) {
            $this->context .= '.' . $layout;
        }

        $search = $this->getUserStateFromRequest($this->context . '.filter.search', 'filter_search');
        $this->setState('filter.search', $search);

        $id = $this->getUserStateFromRequest($this->context . '.filter.id', 'filter_id', '');
        $this->setState('filter.id', $id);

        $type = $this->getUserStateFromRequest($this->context . '.filter.type', 'filter_type', '');
        $this->setState('filter.type', $type);

        $user = $this->getUserStateFromRequest($this->context . '.filter.user', 'filter_user', '');
        $this->setState('filter.user', $user);

        $category = $this->getUserStateFromRequest($this->context . '.filter.category', 'filter_category', '');
        $this->setState('filter.category', $category);

        $topic = $this->getUserStateFromRequest($this->context . '.filter.topic', 'filter_topic', '');
        $this->setState('filter.topic', $topic);

        $target_user = $this->getUserStateFromRequest($this->context . '.filter.target_user', 'filter_target_user', '');
        $this->setState('filter.target_user', $target_user);

        $ip = $this->getUserStateFromRequest($this->context . '.filter.ip', 'filter_ip', '');
        $this->setState('filter.ip', $ip);

        $time_start = $this->getUserStateFromRequest($this->context . '.filter.time_start', 'filter_time_start', '');
        $this->setState('filter.time_start', $time_start);

        $time_stop = $this->getUserStateFromRequest($this->context . '.filter.time_stop', 'filter_time_stop', '');
        $this->setState('filter.time_stop', $time_stop);

        $operation = $this->getUserStateFromRequest($this->context . '.filter.operation', 'filter_operation', '');
        $this->setState('filter.operation', $operation);

        $usertypes = $this->getUserStateFromRequest($this->context . '.filter.usertypes', 'filter_usertypes', '');
        $this->setState('filter.usertypes', $usertypes);

        $userfields = $this->getUserStateFromRequest($this->context . '.filter.userfields', 'filter_userfields', '');
        $this->setState('filter.userfields', $userfields);

        $group = [];

        if ($this->getUserStateFromRequest($this->context . '.group.type', 'group_type', false, 'bool')) {
            $group['type'] = 'kl.type';
        }

        if ($this->getUserStateFromRequest($this->context . '.group.user', 'group_user', false, 'bool')) {
            $group['user'] = 'kl.user_id';
        }

        if ($this->getUserStateFromRequest($this->context . '.group.category', 'group_category', false, 'bool')) {
            $group['category'] = 'kl.category_id';
        }

        if ($this->getUserStateFromRequest($this->context . '.group.topic', 'group_topic', false, 'bool')) {
            $group['topic'] = 'kl.topic_id';
        }

        if ($this->getUserStateFromRequest($this->context . '.group.target_user', 'group_target_user', false, 'bool')) {
            $group['target_user'] = 'kl.target_user';
        }

        if ($this->getUserStateFromRequest($this->context . '.group.ip', 'group_ip', false, 'bool')) {
            $group['ip'] = 'kl.ip';
        }

        if ($this->getUserStateFromRequest($this->context . '.group.operation', 'group_operation', false, 'bool')) {
            $group['operation'] = 'kl.operation';
        }

        $this->setState('group', $group);

        // List state information.
        parent::populateState($ordering, $direction);

        // A time which is no date is no filter. The filters are kept in the session, and the calendar field of the filter form
        // stopped on such a value ("Failed to parse time string"): every visit of the list ended in an error page until the
        // session ended.
        $stored  = $app->getUserState($this->context . '.filter');
        $changed = false;

        foreach (['time_start', 'time_stop'] as $name) {
            $this->setState('filter.' . $name, self::filterTime($this->state->get('filter.' . $name, '')));

            if (\is_array($stored) && isset($stored[$name]) && self::filterTime($stored[$name]) !== $stored[$name]) {
                $stored[$name] = '';
                $changed       = true;
            }
        }

        if ($changed) {
            $app->setUserState($this->context . '.filter', $stored);
        }
    }

    /**
     * The time of a filter: the value when it is a date, an empty text (no filter) when it is not.
     *
     * @param   mixed  $value  The value of the filter, as the request or the session gave it.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function filterTime(mixed $value): string
    {
        // A date as the calendar of the filter gives it (year-month-day, with or without a time): one letter is a time too for
        // PHP (a time zone).
        if (!\is_string($value) || preg_match('/^\d{4}-\d{1,2}-\d{1,2}(?:[ T]\d{1,2}:\d{2}(?::\d{2})?)?$/D', $value) !== 1) {
            return '';
        }

        try {
            new DateTime($value, new DateTimeZone('UTC'));
        } catch (Throwable) {
            return '';
        }

        return strtotime($value) === false ? '' : $value;
    }

    /**
     * Build an SQL query to load the list data.
     *
     * @return  QueryInterface
     *
     * @since   Kunena 6.3.0-BETA3
     */
    protected function getListQuery(): QueryInterface
    {
        // Create a new query object.
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        // Select the required fields from the table.
        $query->select(
            $this->getState(
                'list.select',
                'kl.*, u.name AS user_name, u.username AS user_username, tu.name AS targetuser_name, tu.username AS targetuser_username,
                kc.name AS category_name, kt.subject AS topic_subject'
            )
        );
        $query->from($db->quoteName('#__kunena_logs', 'kl'));

        // Join over the users for the linked user.
        $query->join('LEFT', $db->quoteName('#__users', 'u') . ' ON u.id = kl.user_id');

        // Join over the users for the linked target_user.
        $query->join('LEFT', $db->quoteName('#__users', 'tu') . ' ON tu.id = kl.target_user');

        // Join over the categories for the linked category
        $query->join('LEFT', $db->quoteName('#__kunena_categories', 'kc') . ' ON kc.id = kl.category_id');

        // Join over the topics for the linked topic
        $query->join('LEFT', $db->quoteName('#__kunena_topics', 'kt') . ' ON kt.id = kl.topic_id');

        // Grouped by the chosen columns, with the number of the entries of each group (the template shows the count and those
        // columns): the choice was kept but the list was not grouped, so the count was 0 and every other column empty.
        $group = (array) $this->getState('group');

        if ($group) {
            $query->select('COUNT(*) AS ' . $db->quoteName('count'))->group(array_values($group));
        }

        // Filter by search.
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('kl.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->quote('%' . $db->escape($search, true) . '%');
                $query->where('(u.username LIKE ' . $search
                    . ' OR u.name LIKE ' . $search
                    . ' OR tu.name LIKE ' . $search
                    . ' OR tu.username LIKE ' . $search
                    . ' OR kc.name LIKE ' . $search
                    . ' OR kt.subject LIKE ' . $search
                    . ' OR kl.ip LIKE ' . $search
                    . ')');
            }
        }

        // Filter by type (0 is a change of the settings).
        $type = $this->getState('filter.type');

        if (is_numeric($type)) {
            $query->where($db->quoteName('kl.type') . ' = ' . (int) $type);
        }

        // Filter by operation.
        $operation = $this->getState('filter.operation');

        if (!empty($operation)) {
            $operation = $db->quote('%' . $db->escape($operation, true) . '%');
            $query->where('kl.operation LIKE ' . $operation);
        }

        // Filter by user.
        $user = $this->getState('filter.user');

        if ($user !== '') {
            $query->where('kl.user_id = ' . (int) $user);
        }

        // Filter by target_user.
        $target_user = $this->getState('filter.target_user');

        if ($target_user !== '') {
            $query->where('kl.target_user = ' . (int) $target_user);
        }

        // Filter by category.
        $category = $this->getState('filter.category');

        if ($category !== '') {
            $query->where('kl.category_id = ' . (int) $category);
        }

        // Filter by topic.
        $topic = $this->getState('filter.topic');

        if ($topic !== '') {
            $query->where('kl.topic_id = ' . (int) $topic);
        }

        // Filter by the days, in the time zone of the admin as the list shows the times: from the start of the first day to the end
        // of the last one. strtotime() read them in the time zone of the server, and the stop was the start of its day, so the
        // entries of that day were left out (a start and a stop on the same day gave an empty list).
        // The time zone of the admin, else the one of the site (an empty choice of the profile is the one of the site).
        try {
            $timezone = new DateTimeZone((string) Factory::getApplication()->getIdentity()->getParam('timezone') ?: (string) Factory::getApplication()->get('offset') ?: 'UTC');
        } catch (Throwable) {
            $timezone = new DateTimeZone('UTC');
        }

        $dayStart = static function ($date) use ($timezone): ?int {
            try {
                return $date === '' || $date === null ? null : (new DateTime((string) $date, $timezone))->setTime(0, 0)->getTimestamp();
            } catch (Throwable) {
                return null;
            }
        };

        $start = $dayStart($this->getState('filter.time_start'));

        if ($start !== null) {
            $query->where('kl.time >= ' . (int) $start);
        }

        $stop = $dayStart($this->getState('filter.time_stop'));

        if ($stop !== null) {
            $query->where('kl.time < ' . (int) (new DateTime('@' . $stop))->setTimezone($timezone)->modify('+1 day')->getTimestamp());
        }
        // Add the list ordering clause.
        $direction = strtoupper((string) $this->state->get('list.direction'));
        $direction = \in_array($direction, ['ASC', 'DESC'], true) ? $direction : 'ASC';

        switch ($this->state->get('list.ordering')) {
            case 'id':
                $query->order($db->escape('kl.id ' . $direction));
                break;
            case 'time':
                $query->order($db->escape('kl.time ' . $direction));
                break;
            case 'type':
                $query->order($db->escape('kl.type ' . $direction));
                break;
            case 'operation':
                $query->order($db->escape('kl.operation ' . $direction));
                break;
            case 'user':
                $query->order($db->escape('user_username ' . $direction));
                break;
            case 'category':
                $query->order($db->escape('category_name ' . $direction));
                break;
            case 'topic':
                $query->order($db->escape('topic_subject ' . $direction));
                break;
            case 'target_user':
                $query->order($db->escape('targetuser_username ' . $direction));
                break;
            case 'ip':
                $query->order($db->escape('kl.ip ' . $direction));
                break;
        }

        // The id last: rows with the same value had no order of their own, so one could be on two pages of the list and another on none.
        // (A row of grouped entries has no id of its own.)
        if (!$group) {
            $query->order($db->escape('kl.id ' . $direction));
        }

        return $query;
    }
}
