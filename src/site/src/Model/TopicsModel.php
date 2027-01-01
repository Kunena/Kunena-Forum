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

use DateTime;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Event\KunenaGetTopicsEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Model\KunenaModel;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;

/**
 * Topics Model for Kunena
 *
 * @since   Kunena 2.0
 */
class TopicsModel extends KunenaModel
{
    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $topics = false;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $messages = false;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected mixed $total = 0;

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
     * @return  array|boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getMessages()
    {
        if ($this->topics === false) {
            $this->getPosts();
        }

        return $this->messages;
    }

    /**
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function getPosts(): void
    {
        $this->topics = [];

        $start = $this->getState('list.start');
        $limit = $this->listLimit();

        // Time will be calculated inside KunenaForumMessageHelper::getLatestMessages() else if we are displaying RSS it should follow setting rssTimeLimit
        if (Factory::getApplication()->getDocument()->getType() != 'feed') {
            $time = $this->getState('list.time');
        } else {
            if ($this->config->rssTimeLimit == '1 week') {
                $time = '168';
            } elseif ($this->config->rssTimeLimit == '1 month') {
                $time = '720;';
            } else {
                $time = '8760';
            }
        }

        $params                             = [];
        $params['mode']                     = $this->getState('list.mode');
        $params['reverse']                  = !$this->getState('list.categories.in');
        $params['starttime']                = $time;
        $params['user']                     = $this->getState('user');

        // The posts of all the users: not those of the users whom the visitor ignores, as the page of the recent posts.
        if (!$params['user'] && !\in_array($params['mode'], ['unapproved', 'deleted'], true)) {
            $params['where'] = $this->withoutIgnored('m.userid');
        }

        // Only the deleted posts which the user sees in their topics ("Show deleted messages"), as the page of the list.
        $params['seeDeleted']           = true;
        [$this->total, $this->messages] = KunenaMessageHelper::getLatestMessages($this->getState('list.categories'), $start, $limit, $params);

        $topicids = [];

        foreach ($this->messages as $message) {
            $topicids[$message->thread] = $message->thread;
        }

        $authorise = 'read';

        switch ($params['mode']) {
            case 'unapproved':
                $authorise = 'approve';
                break;
            case 'deleted':
                $authorise = 'undelete';
                break;
        }

        $this->topics = KunenaTopicHelper::getTopics($topicids, $authorise);

        $userlist = [];
        $postlist = [];

        foreach ($this->messages as $message) {
            $userlist[\intval($message->userid)] = \intval($message->userid);
            $postlist[\intval($message->id)]     = \intval($message->id);
        }

        $this->_common($userlist, $postlist);
    }

    /**
     * The condition which leaves out the users whom the visitor ignores.
     *
     * @param   string  $column  The column with the id of the author.
     *
     * @return  string  Empty when he ignores nobody.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function withoutIgnored(string $column): string
    {
        $ignored = array_filter(array_map(intval(...), KunenaUserIgnore::getIgnored((int) $this->me->userid)));

        return $ignored !== [] ? Factory::getContainer()->get('DatabaseDriver')->quoteName($column) . ' NOT IN (' . implode(',', $ignored) . ')' : '';
    }

    /**
     * @param   array  $userlist  userlist
     * @param   array  $postlist  postlist
     *
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function _common(array $userlist = [], array $postlist = []): void
    {
        if ($this->total > 0) {
            // Collect user ids for avatar prefetch when integrated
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

            KunenaTopicHelper::getUserTopics(array_keys($this->topics));
            $lastreadlist = KunenaTopicHelper::fetchNewStatus($this->topics);

            // Fetch last / new post positions when user can see unapproved or deleted posts
            if ($postlist || $lastreadlist || ($this->me->userid && ($this->me->isAdmin() || KunenaAccess::getInstance()->getModeratorStatus()))) {
                KunenaMessageHelper::loadLocation($postlist + $lastpostlist + $lastreadlist);
            }
        }
    }

    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getTotal()
    {
        if ($this->topics === false) {
            $this->getTopics();
        }

        return $this->total;
    }

    /**
     * @return  array|boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getTopics()
    {
        if ($this->topics === false) {
            $layout = $this->getState('layout');
            $mode   = $this->getState('list.mode');

            if ($mode == 'plugin') {
                $pluginmode = $this->getState('list.modetype');

                if (!empty($pluginmode)) {
                    $total  = 0;
                    $topics = false;

                    PluginHelper::importPlugin('kunena');
                    $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
                    $dispatcher->dispatch('onKunenaGetTopics', new KunenaGetTopicsEvent('onKunenaGetTopics', [$layout, $pluginmode, &$topics, &$total, $this]));

                    if (!empty($topics)) {
                        $this->topics = $topics;
                        $this->total  = $total;
                        $this->_common();
                    }
                }
            }

            if ($this->topics === false) {
                switch ($layout) {
                    case 'user':
                        $this->getUserTopics();
                        break;
                    default:
                        $this->getRecentTopics();
                }
            }
        }

        return $this->topics;
    }

    /**
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function getUserTopics(): void
    {
        $limitstart = $this->getState('list.start');
        $limit      = $this->listLimit();

        $latestCategory   = $this->getState('list.categories');
        $latestCategoryIn = $this->getState('list.categories.in');

        $started       = false;
        $posts         = false;
        $favorites     = false;
        $subscriptions = false;

        // Set order by
        $orderby = "tt.last_post_time DESC";

        switch ($this->getState('list.mode')) {
            case 'posted':
                $posts   = true;
                $orderby = "ut.last_post_id DESC";
                break;
            case 'started':
                $started = true;
                break;
            case 'favorites':
                $favorites = true;
                break;
            case 'subscriptions':
                $subscriptions = true;
                break;
            default:
                $posts         = true;
                $favorites     = true;
                $subscriptions = true;
                $orderby       = "ut.favorite DESC, tt.last_post_time DESC";
                break;
        }

        $params = [
            'reverse'    => !$latestCategoryIn,
            'orderby'    => $orderby,
            'hold'       => 0,
            'user'       => $this->getState('user'),
            'started'    => $started,
            'posted'     => $posts,
            'favorited'  => $favorites,
            'subscribed' => $subscriptions,
        ];

        [$this->total, $this->topics] = KunenaTopicHelper::getLatestTopics($latestCategory, $limitstart, $limit, $params);

        $this->_common();
    }

    /**
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function getRecentTopics(): void
    {
        $limitstart = $this->getState('list.start');
        $limit      = $this->listLimit();
        $time       = $this->getState('list.time');

        if (Factory::getApplication()->getDocument()->getType() != 'feed') {
            if ($time < 0) {
                $time = 0;
            } elseif ($time == 0) {
                $time = KunenaFactory::getSession()->lasttime;
            } else {
                $time = Factory::getDate()->toUnix() - ((int) $time * 3600);
            }
        } else {
            $time = new DateTime($time . ' ago');
            $time = $time->getTimestamp();
        }

        $latestCategory   = $this->getState('list.categories');
        $latestCategoryIn = $this->getState('list.categories.in');

        $hold     = 0;
        $where    = '';
        $lastpost = true;

        // Reset topics.
        $this->total  = 0;
        $this->topics = [];

        switch ($this->getState('list.mode')) {
            case 'topics':
                $lastpost = false;
                break;
            case 'sticky':
                $where = 'AND tt.ordering>0';
                break;
            case 'locked':
                $where = 'AND tt.locked>0';
                break;
            case 'noreplies':
                $where = 'AND tt.posts=1';
                break;
            case 'unapproved':
                $allowed = KunenaCategoryHelper::getCategories(false, false, 'topic.approve');

                if ($allowed === []) {
                    return;
                }

                $allowed = implode(',', array_keys($allowed));
                $hold    = '1';
                $where   = "AND tt.category_id IN ({$allowed})";
                break;
            case 'deleted':
                // The categories where the user sees the deleted topics ("Show deleted messages").
                $allowed = KunenaAccess::getInstance()->filterSeeDeleted(KunenaCategoryHelper::getCategories(false, false, 'topic.undelete'), KunenaUserHelper::getMyself());

                if ($allowed === []) {
                    return;
                }

                $allowed = implode(',', array_keys($allowed));
                // The topics deleted in the backend (2) and in the forum (3, the delete of a topic), as the page of the list: the feed
                // of the deleted topics had the first ones only.
                $hold    = '2,3';
                $where   = "AND tt.category_id IN ({$allowed})";
                break;
            case 'replies':
            default:
                break;
        }

        // Not the topics of the users whom the visitor ignores, as the pages of the lists: a module showed them, with their text.
        if ($hold === 0 && ($others = $this->withoutIgnored('tt.first_post_userid')) !== '') {
            $where .= ' AND ' . $others;
        }

        $params = [
            'reverse'   => !$latestCategoryIn,
            'exclude'   => $this->setState('list.categories.exclude', 0),
            'orderby'   => $lastpost ? 'tt.last_post_time DESC' : 'tt.first_post_time DESC',
            'starttime' => $time,
            'hold'      => $hold,
            'where'     => $where,
        ];

        [$this->total, $this->topics] = KunenaTopicHelper::getLatestTopics($latestCategory, $limitstart, $limit, $params);

        $this->_common();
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

            if ($delete && $approve && $undelete && $move && $permdelete) {
                break;
            }
        }

        $actionDropdown[] = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));

        if ($this->getState('list.mode') == 'subscriptions') {
            $actionDropdown[] = HTMLHelper::_('select.option', 'unsubscribe', Text::_('COM_KUNENA_UNSUBSCRIBE_SELECTED'));
        }

        if ($this->getState('list.mode') == 'favorites') {
            $actionDropdown[] = HTMLHelper::_('select.option', 'unfavorite', Text::_('COM_KUNENA_UNFAVORITE_SELECTED'));
        }

        if ($move) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'move', Text::_('COM_KUNENA_MOVE_SELECTED'));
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
     * @return  array|null
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getPostActions()
    {
        if ($this->messages === false) {
            $this->getPosts();
        }

        $delete     = false;
        $approve    = false;
        $undelete   = false;
        $permdelete = false;

        foreach ($this->messages as $message) {
            if (!$delete && $message->isAuthorised('delete')) {
                $delete = true;
            }

            if (!$approve && $message->isAuthorised('approve')) {
                $approve = true;
            }

            if (!$undelete && $message->isAuthorised('undelete')) {
                $undelete = true;
            }

            if (!$permdelete && $message->isAuthorised('permdelete')) {
                $permdelete = true;
            }

            if ($delete && $approve && $undelete && $permdelete) {
                break;
            }
        }

        $actionDropdown[] = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));

        if ($approve) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'approve_posts', Text::_('COM_KUNENA_APPROVE_SELECTED'));
        }

        if ($delete) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'delete_posts', Text::_('COM_KUNENA_DELETE_SELECTED'));
        }

        if ($permdelete) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'permdel_posts', Text::_('COM_KUNENA_BUTTON_PERMDELETE_LONG'));
        }

        if ($undelete) {
            $actionDropdown[] = HTMLHelper::_('select.option', 'restore_posts', Text::_('COM_KUNENA_BUTTON_UNDELETE_LONG'));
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
     * Method to populate the model state automatically.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param   string|null  $ordering
     * @param   string|null  $direction
     *
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        $params = $this->getParameters();
        $this->setState('params', $params);

        $format = $this->getWord('format', 'html');
        $this->setState('format', $format);

        $active = $this->app->getMenu()->getActive();
        $active = $active ? (int) $active->id : 0;
        $layout = $this->getWord('layout', 'default');
        $this->setState('layout', $layout);

        $display = $this->getUserStateFromRequest('com_kunena.users_display', 'display', 'topics');
        $this->setState('display', $display);

        // Without a userid the lists are the ones of the logged-in user ("my posts"), but a feed is the one of everybody: the posts
        // feed of a logged-in member had only his own posts.
        $userid = $this->getInt('userid', $format === 'feed' ? 0 : -1);

        if ($userid < 0) {
            $userid = $this->me->userid;
        } elseif ($userid > 0) {
            $userid = KunenaFactory::getUser($userid)->userid;
        } else {
            $userid = 0;
        }

        // The posts and the topics of a member, and who thanked whom, are the tabs of the profile: a guest who may not see the profiles got
        // them with the id in the address. Not the user of the menu item, whom the site shows to everybody.
        $menuUser = (int) ($this->app->getMenu()->getActive()->query['userid'] ?? 0);

        if ($userid > 0 && !$this->embedded && !$this->me->exists() && !$this->config->pubProfile && $menuUser !== (int) $userid) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_PROFILEPAGE_NOT_ALLOWED_FOR_GUESTS'), 403);
        }

        $this->setState('user', $userid);

        $mode = $this->getWord('mode', 'default');
        $this->setState('list.mode', $mode);

        $modetype = $this->getWord('modetype', '');
        $this->setState('list.modetype', $modetype);

        $catid = $this->getInt('catid');
        $this->setState('list.categories.exclude', 0);

        if ($catid) {
            $latestCategory   = [$catid];
            $latestCategoryIn = true;

            // Check if the category is in excluded list: of the feeds only. On a page (the filter of the recent topics, the link to the
            // posts which wait for approval of a category) the category which the RSS leaves out was the list of all the others.
            if (
                Factory::getApplication()->getDocument()->getType() == 'feed'
                && \is_array($this->config->rssExcludedCategories) && $this->config->rssExcludedCategories[0] != 0
            ) {
                if (\in_array($catid, $this->config->rssExcludedCategories)) {
                    // No topic, as the feed of the category itself (-1 is no category, an empty list is every category): the feed of
                    // this category had the topics of all the other ones.
                    $latestCategory = [-1];
                }
            }
        } else {
            if (Factory::getApplication()->getDocument()->getType() != 'feed') {
                // Get configuration the categories selected from kunena latest module params when installed
                $klatestCategory    = $params->get('topics_categories_klatest', []);
                $klatestCategorySel = $params->get('topics_catselection_klatest', -1);
                $klatestContext     = $params->get('modlastestcontext', false);
                // Get configuration the categories selected from the active menu item
                $latestCategory   = $params->get('topics_categories', []);
                $latestCategoryIn = $params->get('topics_catselection', -1);

                if (\is_array($klatestCategory)) {
                    if (\count($klatestCategory) === 1) {
                        if ($klatestCategory[0] == '-1') {
                            $klatestCategory = [];
                        }
                    }
                } else {
                    $klatestCategory = [];
                }

                // "Show" with the list of the menu item on "Use Global": its value is no category, and the page was empty.
                if (!$klatestContext && (int) $latestCategoryIn === 1 && $latestCategory === ['']) {
                    $latestCategoryIn = -1;
                }

                /*
                 * Check if topics_catselection is set on "Use Global"=empty, "Show Categories"=1 or "Hide Categories"=0 then if selected "Show Categories" or "Hide Categories",
                 * get the list of categories from the menu item with topics_categories.
                 * From Kunena 6.1 in Kunena menus the default value of topics_catselection for option "Use Global" should be set to 2 instead of empty
                 */
                if (($latestCategoryIn == -1 && !$klatestContext) || ($klatestCategorySel == -1 && $klatestContext)) {
                    if (\is_array($this->config->latestCategory) && $this->config->latestCategory[0] == 0) {
                        $latestCategory = false;
                    } else {
                        // Without the categories which were deleted: when the only chosen one was gone, the recent topics were empty for everybody. None
                        // left: all of them, as without a choice ("Hide": none is left out; with false it is every one).
                        $latestCategory = array_values(array_filter(
                            (array) $this->config->latestCategory,
                            static fn (mixed $id): bool => KunenaCategoryHelper::get((int) $id)->exists(),
                        )) ?: ($this->config->latestCategoryIn ? false : []);
                    }

                    $latestCategoryIn = $this->config->latestCategoryIn;
                } elseif ($klatestCategorySel && $klatestContext) {
                    if ($klatestCategorySel == 1) {
                        // Show categories in the category list selected. None selected: all of them, also for the posts, whose list was empty.
                        $latestCategory = $klatestCategory ?: false;
                    } elseif ($klatestCategorySel == 2) {
                        // Hide categories in the category list selected
                        $latestCategory   = $klatestCategory;
                        $latestCategoryIn = 0;
                    } else {
                        // Use global setting
                        $latestCategory = $klatestCategory;
                    }
                } elseif ($latestCategoryIn && !$klatestContext) {
                    // A single category or a list in a text (the posts of a profile give 0: all the categories).
                    if (!\is_array($latestCategory)) {
                        $latestCategory = explode(',', (string) $latestCategory);
                    }

                    // "Show" without a chosen one: all of them, as in the module above.
                    if ((int) $latestCategoryIn === 1 && $latestCategory === []) {
                        $latestCategory = false;
                    }

                    // Check if it selected show all, else show only the category(ies) selected in the list are shown
                    if (\is_array($latestCategory) && \count($latestCategory) === 1 && $latestCategory[0] == 0) {
                        $latestCategory = false;
                    }

                    // "Hide the categories" of the menu item is 2 (1 is "Show"): the list is "in" when the value is true, so the
                    // chosen categories were shown instead of left out.
                    if ((int) $latestCategoryIn === 2) {
                        $latestCategoryIn = 0;
                    }
                } else {
                    // Make sure that category list is an array when it's different to zero.
                    if ($latestCategory != 0 || !empty($latestCategory)) {
                        if (!\is_array($latestCategory)) {
                            $latestCategory = explode(',', $latestCategory);
                        }
                    } else {
                        $latestCategory = [];
                    }
                }
            } else {
                // Use RSS configuration. The category 0 of the settings means "all categories" and "none" (the empty selection of the field).
                $positive = static fn (mixed $ids): array => array_values(array_filter(array_map(intval(...), (array) $ids), static fn (int $id): bool => $id > 0));
                $excluded = $positive($this->config->rssExcludedCategories);
                $included = $positive($this->config->rssIncludedCategories);

                if ($included !== []) {
                    // Only these, without the excluded ones: with an excluded category the included ones were not looked at, and the
                    // feeds had the topics of all the other categories. None left: no topic (-1 is no category).
                    $latestCategory   = array_values(array_diff($included, $excluded)) ?: [-1];
                    $latestCategoryIn = 1;
                } else {
                    // All the categories which the user may read, without the excluded ones.
                    $latestCategory   = $excluded;
                    $latestCategoryIn = 0;
                }
            }
        }

        $this->setState('list.categories', $latestCategory);
        $this->setState('list.categories.in', $latestCategoryIn);

        // Selection time.
        if (Factory::getApplication()->getDocument()->getType() != 'feed') {
            // Selection time from user state / menu item / url parameter / configuration.
            // At most 100 years, in hours: a larger number is no date any more, and as the session keeps it, every list of topics was an
            // error page until the member logged out.
            // "My bookmarks" has all of them: it had only the ones of posts of the last month (the period is of the post, not of the
            // bookmark).
            $bookmarks = $layout === 'posts' && $mode === 'bookmarks';

            // The period of a module is the one of its settings: the one of the profile is "for pages".
            $own = $this->me->exists() && $this->me->userListtime != -2 && !($this->embedded && $params->get('modlastestcontext', false));

            if (!$own) {
                $value = $this->getUserStateFromRequest(
                    "com_kunena.topics_{$active}_{$layout}_{$mode}_{$userid}_{$catid}_list_time",
                    'sel',
                    $params->get('topics_time', $bookmarks ? -1 : $this->config->showListTime),
                    'int',
                );
                $this->setState('list.time', min((int) $value, 876000));
            } else {
                $value = $this->getUserStateFromRequest("com_kunena.topics_{$active}_{$layout}_{$mode}_{$userid}_{$catid}_list_time", 'sel', $bookmarks ? -1 : $this->me->userListtime, 'int');
                $this->setState('list.time', min((int) $value, 876000));
            }
        } else {
            // Selection time.
            // Only a period of the setting: the value goes to new DateTime("<value> ago"), another text of the address (sel=abc)
            // gave an error page.
            $value = $this->getString('sel', $this->config->rssTimeLimit);

            if (!\in_array($value, ['1 week', '1 month', '1 year'], true)) {
                $value = $this->config->rssTimeLimit;
            }

            $this->setState('list.time', $value);
        }

        // List state information
        $value        = $this->getUserStateFromRequest("com_kunena.topics_{$active}_{$layout}_{$mode}_{$userid}_{$catid}_list_limit", 'limit', 0, 'int');
        $defaultlimit = $format != 'feed' ? $this->config->threadsPerPage : $this->config->rssLimit;

        if ($value < 1 || $value > 100) {
            $value = $defaultlimit;
        }

        $this->setState('list.limit', $value);

        $value = $this->getUserStateFromRequest("com_kunena.topics_{$active}_{$layout}_{$mode}_{$userid}_{$catid}_list_ordering", 'filter_order', 'id', 'cmd');
        $this->setState('list.ordering', $value);

        // The page of the address, the first one without a start: the page which the user opened last (kept in the session) came
        // back when he opened the list again (from the menu, the tabs of the forum, a filter of the list, which leaves out the start).
        $value = max(0, $this->getInt('limitstart', 0));
        $this->setState('list.start', $value);

        $value = $this->getUserStateFromRequest("com_kunena.topics_{$active}_{$layout}_{$mode}_{$userid}_{$catid}_list_direction", 'filter_order_Dir', 'desc', 'word');

        if ($value != 'asc') {
            $value = 'desc';
        }

        $this->setState('list.direction', $value);
    }
}
