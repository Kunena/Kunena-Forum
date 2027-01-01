<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Model;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Administrator\Model\CategoriesModel;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Category Model for Kunena
 *
 * @since   Kunena 2.0
 */
class CategoryModel extends CategoriesModel
{
    /**
     * @var     boolean|array
     * @since   Kunena 6.0
     */
    protected mixed $topics = false;

    /**
     * @since   Kunena 6.0
     */
    protected array $pending = [];

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected $items = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $topicActions = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    protected mixed $actionMove = false;

    /**
     * @var     KunenaTopic
     * @since   Kunena 6.0
     */
    protected mixed $total = null;

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getLastestCategories()
    {
        if ($this->items === false) {
            $this->items    = [];
            $user           = KunenaFactory::getUser();
            [, $categories] = KunenaCategoryHelper::getLatestSubscriptions($user->userid);
            $this->items    = $categories;
        }

        return $this->items;
    }

    /**
     * @return  array|boolean|KunenaCategory[]
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getCategories()
    {
        if ($this->items === false) {
            $this->items = [];
            $catid       = $this->getState('item.id');
            $layout      = $this->getState('layout');
            $flat        = false;

            if ($layout == 'user') {
                $categories[0] = KunenaCategoryHelper::getSubscriptions();
                $flat          = true;
            } elseif ($catid) {
                $categories[0] = KunenaCategoryHelper::getCategories($catid);

                if (empty($categories[0])) {
                    return [];
                }
            } else {
                $categories[0] = KunenaCategoryHelper::getChildren();
            }

            if ($flat) {
                $allsubcats = $categories[0];
            } else {
                $allsubcats = KunenaCategoryHelper::getChildren(array_keys($categories [0]), 1);
            }

            if ($allsubcats === []) {
                return [];
            }

            KunenaCategoryHelper::getNewTopics(array_keys($allsubcats));

            $access             = KunenaAccess::getInstance();
            $hasModeratorStatus = !empty($access->getModeratorStatus());

            // Pre-build moderator map for all subcategories in one pass (avoids N singleton + method calls in loop)
            $catModeratorMap = [];

            if ($this->config->listCatShowModerators) {
                foreach ($allsubcats as $subcat) {
                    // Not a moderator who is banned (he may moderate no more).
                    $modUserids                   = array_keys(KunenaAccess::withoutBanned($access->getModerators($subcat->id)));
                    $catModeratorMap[$subcat->id] = $modUserids !== [] ? array_combine($modUserids, $modUserids) : [];
                }
            }

            $modcats      = [];
            $lastpostlist = [];
            $userlist     = [];
            $topiclist    = [];

            foreach ($allsubcats as $subcat) {
                if ($flat || isset($categories [0] [$subcat->parentid])) {
                    $last = $subcat->getLastCategory()->getShownLastTopicId();

                    if ($last !== 0) {
                        // Get list of topics
                        $topiclist[$last] = $last;
                    }

                    if ($this->config->listCatShowModerators) {
                        // Assign from pre-built map instead of calling getModerators() per category
                        $subcat->moderators = $catModeratorMap[$subcat->id] ?? [];
                        $userlist += $subcat->moderators;
                    }

                    if ($this->me->isModerator($subcat)) {
                        $modcats [] = $subcat->id;
                    }
                }

                $categories [$subcat->parentid] [] = $subcat;
            }

            // Prefetch topics
            $topics = KunenaTopicHelper::getTopics($topiclist);

            foreach ($topics as $topic) {
                // Prefetch users
                $userlist [$topic->last_post_userid] = $topic->last_post_userid;
                $lastpostlist [$topic->id]           = $topic->last_post_id;
            }

            if ($this->me->ordering != 0) {
                $topicOrdering = $this->me->ordering == 1;
            } else {
                $topicOrdering = $this->config->defaultSort != 'asc';
            }

            $this->pending = [];

            if ($this->me->userid && \count($modcats)) {
                $catlist = implode(',', $modcats);
                $db      = $this->getDatabase();
                $query   = $db->createQuery();
                $query->select('catid, COUNT(*) AS count')
                    ->from($db->quoteName('#__kunena_messages'))
                    ->where('catid IN (' . $catlist . ') AND hold=1');
                $db->setQuery($query);

                $pending = [];

                try {
                    $pending = $db->loadAssocList();
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);
                }

                foreach ($pending as $item) {
                    if ($item ['count']) {
                        $this->pending [$item ['catid']] = $item ['count'];
                    }
                }
            }

            // Fix last post position when user can see unapproved or deleted posts
            if ($lastpostlist && !$topicOrdering && ($this->me->isAdmin() || $hasModeratorStatus)) {
                KunenaMessageHelper::getMessages($lastpostlist);
                KunenaMessageHelper::loadLocation($lastpostlist);
            }

            // Prefetch all users/avatars to avoid user by user queries during template iterations
            KunenaUserHelper::loadUsers($userlist);

            if ($flat) {
                $this->items = $allsubcats;
            } else {
                $this->items = $categories;
            }
        }

        return $this->items;
    }

    /**
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getUnapprovedCount()
    {
        return $this->pending;
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getTotal()
    {
        if ($this->total === false) {
            $this->getTopics();
        }

        return $this->total;
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getTopics()
    {
        if ($this->topics === false) {
            $catid      = $this->getState('item.id');
            $limitstart = $this->getState('list.start');
            $limit      = $this->listLimit();
            $format     = $this->getState('format');

            $topicOrdering = $this->getCategory()->topicOrdering;

            $access             = KunenaAccess::getInstance();
            $hold               = $format == 'feed' ? 0 : $access->getAllowedHold($this->me, $catid);
            $moved              = $format == 'feed' ? 0 : 1;
            $hasModeratorStatus = !empty($access->getModeratorStatus());
            /** @var array<string, mixed> $params */
            $params             = [
                'hold'  => $hold,
                'moved' => $moved, ];

            switch ($topicOrdering) {
                case 'alpha':
                    $params['orderby'] = 'tt.ordering DESC, tt.subject ASC ';
                    break;
                case 'creation':
                    $params['orderby'] = 'tt.ordering DESC, tt.first_post_time ' . strtoupper($this->getState('list.direction'));
                    break;
                case 'views':
                    $params['orderby'] = 'tt.ordering DESC, tt.hits ' . strtoupper($this->getState('list.direction'));
                    break;
                case 'posts':
                    $params['orderby'] = 'tt.ordering DESC, tt.posts ' . strtoupper($this->getState('list.direction'));
                    break;
                case 'lastpost':
                default:
                    $params['orderby'] = 'tt.ordering DESC, tt.last_post_time ' . strtoupper($this->getState('list.direction'));
            }

            if ($format == 'feed') {
                $catid = array_keys(KunenaCategoryHelper::getChildren($catid, 100) + [$catid => 1]);

                // Without the categories which the RSS settings exclude from all the feeds: the feed of a category had them (the
                // category itself and its subcategories), the feeds of the topics leave them out.
                $excluded = array_filter(array_map(intval(...), (array) $this->config->rssExcludedCategories));
                $catid    = array_values(array_diff(array_map(intval(...), $catid), $excluded));

                // None left: no topic (an empty list is every category).
                if ($catid === []) {
                    $this->total  = 0;
                    $this->topics = [];

                    return $this->topics;
                }

                // The newest posts first (the date of the items): the order of the page of the category (sticky topics first, then
                // by name, views, posts) gave a feed without the newest topics.
                $params['orderby'] = 'tt.last_post_time DESC';
            }

            // The list has the topics of the channels of the category too (other categories): the topics which wait for the
            // approval or were deleted are listed only for the categories where the user may see them, not by his rights in this
            // category (as the page of the category does; the list in JSON gave them to a moderator of this category only).
            if ($format != 'feed') {
                $holds = [];

                foreach ($this->getCategory()->getChannels() as $channel) {
                    $holds[] = '(tt.category_id = ' . (int) $channel->id . ' AND tt.hold IN (' . $access->getAllowedHold($this->me, (int) $channel->id) . '))';
                }

                if ($holds !== []) {
                    $params['where'] = ($params['where'] ?? '') . ' AND (' . implode(' OR ', $holds) . ')';
                }
            }

            [$this->total, $this->topics] = KunenaTopicHelper::getLatestTopics($catid, $limitstart, $limit, $params);

            if ($this->total > 0) {
                // Collect user ids for avatar prefetch when integrated
                $userlist     = [];
                $lastpostlist = [];

                foreach ($this->topics as $topic) {
                    $userlist[\intval($topic->first_post_userid)] = \intval($topic->first_post_userid);
                    $userlist[\intval($topic->last_post_userid)]  = \intval($topic->last_post_userid);
                    $lastpostlist[\intval($topic->last_post_id)]  = \intval($topic->last_post_id);
                }

                // Prefetch all users/avatars to avoid user by user queries during template iterations
                if ($userlist !== []) {
                    KunenaUserHelper::loadUsers($userlist);
                }

                // Load the last posts with one query: the links of the topics need them to find the page of the last post.
                KunenaMessageHelper::getMessages($lastpostlist);

                KunenaTopicHelper::getUserTopics(array_keys($this->topics));
                $lastreadlist = KunenaTopicHelper::fetchNewStatus($this->topics);

                // Fetch last / new post positions when user can see unapproved or deleted posts
                if ($lastreadlist || $this->me->isAdmin() || $hasModeratorStatus) {
                    KunenaMessageHelper::loadLocation($lastpostlist + $lastreadlist);
                }
            }
        }

        return $this->topics;
    }

    /**
     * Give the model the topics which the controller loaded already (with the same parameters), so that getTopics() and
     * getTopicActions() do not run the queries of the topic list a second time.
     *
     * @param   int    $total   Total number of topics of the list.
     * @param   array  $topics  The topics of the page.
     *
     * @since   Kunena 8.0
     */
    public function setTopics(int $total, array $topics): void
    {
        $this->total  = $total;
        $this->topics = $topics;
    }

    /**
     * @return  KunenaCategory
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getCategory()
    {
        return KunenaCategoryHelper::get($this->getState('item.id'));
    }

    /**
     * @return  array|null
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getTopicActions()
    {
        if ($this->topics === false) {
            $this->getTopics();
        }

        $delete     = false;
        $approve    = false;
        $undelete   = false;
        $move       = false;
        $permdelete = false;
        $status     = false;

        foreach ($this->topics as $topic) {
            if (!$delete && $topic->isAuthorised('delete')) {
                $delete = true;
            }

            if (!$approve && $topic->isAuthorised('approve')) {
                $approve = true;
            }

            if (!$undelete && $topic->isAuthorised('undelete')) {
                $undelete = true;
            }

            if (!$move && $topic->isAuthorised('move')) {
                $move             = true;
                $this->actionMove = true;
            }

            if (!$permdelete && $topic->isAuthorised('permdelete')) {
                $permdelete = true;
            }

            if (!$status && $topic->isAuthorised('status')) {
                $status = true;
            }

            if ($delete && $approve && $undelete && $move && $permdelete && $status) {
                break;
            }
        }

        $actionDropdown[] = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));

        if ($move) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'move', Text::_('COM_KUNENA_MOVE_SELECTED'));
        }

        if ($status) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'status', Text::_('COM_KUNENA_BULK_SET_STATUS'));
        }

        if ($approve) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'approve', Text::_('COM_KUNENA_APPROVE_SELECTED'));
        }

        if ($delete) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'delete', Text::_('COM_KUNENA_DELETE_SELECTED'));
        }

        if ($permdelete) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'permdel', Text::_('COM_KUNENA_BUTTON_PERMDELETE_LONG'));
        }

        if ($undelete) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'restore', Text::_('COM_KUNENA_BUTTON_UNDELETE_LONG'));
        }

        if (\count($actionDropdown) === 1) {
            return null;
        }

        return $actionDropdown;
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function getActionMove()
    {
        return $this->actionMove;
    }

    /**
     * @return  array
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getModerators()
    {
        // Not a moderator who is banned (he may moderate no more): the page still named him under "Moderators".
        return KunenaAccess::withoutBanned($this->getCategory()->getModerators(false));
    }

    /**
     * @return  array|null
     *
     * @since   Kunena 6.0
     */
    public function getCategoryActions()
    {
        $actionDropdown[] = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));
        $actionDropdown[] = HTMLHelper::_('select.option', 'unsubscribe', Text::_('COM_KUNENA_UNSUBSCRIBE_SELECTED'));

        if (\count($actionDropdown) === 1) {
            return null;
        }

        return $actionDropdown;
    }

    /**
     * Method to populate the model state automatically.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param   string|null  $ordering
     * @param   string|null  $direction
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        $layout = $this->getCmd('layout', 'default');
        $this->setState('layout', $layout);

        $params = $this->getParameters();
        $this->setState('params', $params);

        $userid   = $this->getInt('userid', -1);

        if ($userid < 0) {
            $userid = $this->me->userid;
        } elseif ($userid > 0) {
            $userid = KunenaFactory::getUser($userid)->userid;
        } else {
            $userid = 0;
        }

        $this->setState('user', $userid);

        // Administrator state
        if (\in_array($layout, ['manage', 'create', 'edit'])) {
            parent::populateState();

            return;
        }

        $active = $this->app->getMenu()->getActive();
        $active = $active ? (int) $active->id : 0;
        $catid  = $this->getInt('catid', 0);
        $this->setState('item.id', $catid);

        $format = $this->getWord('format', 'html');
        $this->setState('format', $format);

        // List state information
        $value        = $this->getUserStateFromRequest("com_kunena.category{$catid}_{$format}_list_limit", 'limit', 0, 'int');
        $defaultlimit = $format != 'feed' ? $this->config->threadsPerPage : $this->config->rssLimit;

        if ($value < 1 || $value > 100) {
            $value = $defaultlimit;
        }

        $this->setState('list.limit', $value);

        // $value = $this->getUserStateFromRequest ( "com_kunena.category{$catid}_{$format}_{$active}_list_ordering", 'filter_order', 'time', 'cmd' );
        // $this->setState ( 'list.ordering', $value );

        // The start of the address, as the lists of topics: the one of an earlier request (kept in the session) left out the newest topics.
        $value = max(0, $this->getInt('limitstart', 0));
        $this->setState('list.start', $value);

        $value = $this->getUserStateFromRequest("com_kunena.category{$catid}_{$format}_{$active}_list_direction", 'filter_order_Dir', 'desc', 'word');

        if ($value != 'asc') {
            $value = 'desc';
        }

        $this->setState('list.direction', $value);
    }
}
