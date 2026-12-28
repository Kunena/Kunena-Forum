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
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\QueryInterface;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Model\KunenaListModelTrait;
use Kunena\Forum\Libraries\Tools\KunenaSizeFilter;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Attachments Model for Kunena
 *
 * @since   Kunena 2.0
 */
class AttachmentsModel extends ListModel
{
    // The errors of the database are thrown (ListModel keeps them with the deprecated setError()).
    use KunenaListModelTrait;

    /**
     * The component of the model. Joomla reads it from the namespace of the class (what follows "\Component\"), which the namespace
     * of Kunena has not: it made "com_m" of it.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $option = 'com_kunena';

    /**
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct($config = [])
    {
        if (empty($config['filter_fields'])) {
            $config['filter_fields'] = [
                'id',
                'post',
                'username',
                'size',
                'folder',
                'filetype',
                'filename',
            ];
        }

        parent::__construct($config);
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
     * @since   Kunena 1.6
     */
    protected function populateState($ordering = 'filename', $direction = 'asc')
    {
        $app = Factory::getApplication();

        // Adjust the context to support modal layouts.
        $layout        = $app->getInput()->get('layout');
        $this->context = 'com_kunena.admin.attachments';

        if ($layout) {
            $this->context .= '.' . $layout;
        }

        $search = $this->getUserStateFromRequest($this->context . '.filter.search', 'filter_search');
        $this->setState('filter.search', $search);

        $filename = $this->getUserStateFromRequest($this->context . '.filter.filename', 'filter_filename', '');
        $this->setState('filter.filename', $filename);

        $filetype = $this->getUserStateFromRequest($this->context . '.filter.filetype', 'filter_filetype', '');
        $this->setState('filter.filetype', $filetype);

        $size = $this->getUserStateFromRequest($this->context . '.filter.size', 'filter_size', '');
        $this->setState('filter.size', $size);

        $username = $this->getUserStateFromRequest($this->context . '.filter.username', 'filter_username', '');
        $this->setState('filter.username', $username);

        $post = $this->getUserStateFromRequest($this->context . '.filter.post', 'filter_post', '');
        $this->setState('filter.post', $post);

        // List state information.
        parent::populateState($ordering, $direction);
    }

    /**
     * @param   string  $id  id
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    protected function getStoreId($id = ''): string
    {
        // Compile the store id.
        $id .= ':' . $this->getState('filter.search');
        $id .= ':' . $this->getState('filter.filename');
        $id .= ':' . $this->getState('filter.filetype');
        $id .= ':' . $this->getState('filter.size');
        $id .= ':' . $this->getState('filter.username');
        $id .= ':' . $this->getState('filter.post');

        return parent::getStoreId($id);
    }

    /**
     * Retrieve the KunenaAttachment objects associated with user information and message information
     *
     * @param   string   $query       The query.
     * @param   integer  $limitstart  Offset.
     * @param   integer  $limit       The number of records.
     *
     * @return  KunenaAttachment[]
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function _getList($query, $limitstart = 0, $limit = 0)
    {
        $db      = $this->getDatabase();
        $db->setQuery($query, $limitstart, $limit);
        $ids     = $db->loadColumn();
        // Every file of the page, as the total counts them: the right to read a file of the site left out the uploads of the
        // others which wait for their message and the files of a message which is gone (a page of 20 had fewer rows).
        $results = KunenaAttachmentHelper::getById($ids, 'none');
        $userids = [];
        $mesids  = [];

        foreach ($results as $result) {
            $userids[$result->userid] = $result->userid;
            $mesids[$result->mesid]   = $result->mesid;
        }

        KunenaUserHelper::loadUsers($userids);
        KunenaMessageHelper::getMessages($mesids);

        return $results;
    }

    /**
     * @return  QueryInterface
     *
     * @since   Kunena 6.0
     */
    protected function getListQuery(): QueryInterface
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery();

        $query->select(
            $this->getState(
                'list.select',
                'a.id'
            )
        );

        $query->from('#__kunena_attachments AS a');

        $query->select('m.subject AS post_title');
        $query->select('m.name AS user_title');
        $query->join('LEFT', '#__kunena_messages AS m ON m.id = a.mesid');

        // The list shows the present name of the author, the message has the name at the time of the post: a member who changed his name was not
        // found by the name in the list, and the order by name was the one of the old names.
        $query->join('LEFT', '#__users AS u ON u.id = m.userid');

        // Filter by search.
        $search = $this->getState('filter.search');

        if (!empty($search)) {
            if (stripos($search, 'id:') === 0) {
                $query->where('a.id = ' . (int) substr($search, 3));
            } else {
                $search = $db->quote('%' . $db->escape($search, true) . '%');
                $query->where('(a.filename LIKE ' . $search . ' OR a.filename_real LIKE ' . $search . ' OR a.filetype LIKE ' . $search . ' OR m.name LIKE ' . $search . ' OR u.name LIKE ' . $search . ' OR u.username LIKE ' . $search . ' OR m.subject LIKE ' . $search . ' OR a.id LIKE ' . $search . ')');
            }
        }

        $filter = $this->getState('filter.filename');

        if (!empty($filter)) {
            $filename = $db->quote('%' . $db->escape($filter, true) . '%');
            $query->where('(a.filename LIKE ' . $filename . ' OR a.filename_real LIKE ' . $filename . ')');
        }

        $filter = $this->getState('filter.filetype');

        if (!empty($filter)) {
            $filetype = $db->quote('%' . $db->escape($filter, true) . '%');
            $query->where('(a.filetype LIKE ' . $filetype . ')');
        }

        // The size: "500k", ">2MB", "<= 100kB", "1M-5M" (KunenaSizeFilter); a filter which is no size finds nothing.
        $filter = trim((string) $this->getState('filter.size'));

        if ($filter !== '') {
            $range = KunenaSizeFilter::range($filter);

            if ($range === null) {
                $query->where('0 = 1');
            } else {
                if ($range[0] !== null) {
                    $query->where($db->quoteName('a.size') . ' >= ' . (int) $range[0]);
                }

                if ($range[1] !== null) {
                    $query->where($db->quoteName('a.size') . ' <= ' . (int) $range[1]);
                }
            }
        }

        $filter = $this->getState('filter.username');

        if (!empty($filter)) {
            $username = $db->quote('%' . $db->escape($filter, true) . '%');
            $query->where('(m.name LIKE ' . $username . ' OR u.name LIKE ' . $username . ' OR u.username LIKE ' . $username . ')');
        }

        $filter = $this->getState('filter.post');

        if (!empty($filter)) {
            $post = $db->quote('%' . $db->escape($filter, true) . '%');
            $query->where('(m.subject LIKE ' . $post . ')');
        }

        // Add the list ordering clause.
        $direction = strtoupper((string) $this->state->get('list.direction'));
        $direction = \in_array($direction, ['ASC', 'DESC'], true) ? $direction : 'ASC';

        // The name which the list shows (KunenaAttachment::getFilename()): a protected file and the one of an anonymous message have a random name on the
        // disk, and were in the order of that name.
        if ($this->state->get('list.ordering') === 'filename') {
            $query->order(
                'CASE WHEN ' . $db->quoteName('a.protected') . ' > 0 OR (' . $db->quoteName('a.filename_real') . " <> '' AND " . $db->quoteName('a.filename') . " REGEXP '^[0-9a-f]{32}$')"
                . ' THEN ' . $db->quoteName('a.filename_real') . ' ELSE ' . $db->quoteName('a.filename') . ' END ' . $direction
            );
        }

        // The column of the ordering, else the id. The clause is given through escape(), as in the components of Joomla: a text of
        // SQL with the direction in it ('a.size ' . $direction) is "ORDER BY a.size ?" to PhpStorm, an error.
        $columns = [
            'filetype' => 'a.filetype',
            'size'     => 'a.size',
            'username' => KunenaFactory::getConfig()->username ? 'COALESCE(u.username, m.name)' : 'COALESCE(u.name, m.name)',
            'post'     => 'm.subject',
        ];
        $column  = $columns[$this->state->get('list.ordering')] ?? 'a.id';

        $query->order($db->escape($column . ' ' . $direction));

        // The id last: rows with the same value had no order of their own, so one could be on two pages of the list and another on none.
        $query->order($db->escape('a.id ' . $direction));

        return $query;
    }
}
