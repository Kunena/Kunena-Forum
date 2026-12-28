<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Topic
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Topic\Listing;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Event\KunenaPrepareEvent;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaStatistics;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicFinder;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicListPreload;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicTags;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use Kunena\Forum\Site\Layout\Widget\WidgetModule;

/**
 * Class ComponentTopicControllerListDisplay
 *
 * @since   Kunena 4.0
 */
abstract class ListDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    /**
     * @var     array|KunenaTopic[]
     * @since   Kunena 6.0
     */
    public mixed $topics = null;

    /**
     * @var     KunenaPagination
     * @since   Kunena 6.0
     */
    public mixed $pagination = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $headerText = null;

    public mixed $allowed = null;

    public mixed $cache = null;

    public mixed $catParams = null;

    public mixed $categorylist = null;

    public mixed $topic = null;

    public mixed $input = null;

    /**
     * Values of the filter bar: status, q (subject), author and language.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    public mixed $filters = ['status' => '', 'q' => '', 'author' => '', 'language' => ''];

    /**
     * Show the filter bar above the list.
     *
     * @var     boolean
     * @since   Kunena 8.0
     */
    public mixed $filterBar = false;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Topic/List';

    /**
     * Read the filters of the filter bar (status, subject, author, and the category when the list has none) and
     * apply them to the finder. Shows the filter bar above the list.
     *
     * @param   KunenaTopicFinder  $finder    The finder of the list.
     * @param   boolean            $category  True if the list does not filter on the category itself.
     * @param   boolean            $work      True for a list of the work of the moderators (approve, restore, topics without an answer).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function applyFilters(KunenaTopicFinder $finder, bool $category = false, bool $work = false): void
    {
        // The topics of the users whom the logged in user ignores are left out, but not of the work of a moderator: a topic which waits for
        // his approval was in no list of topics, and the one of the posts had it.
        if (!$work) {
            $finder->filterOutAuthors(KunenaUserIgnore::getIgnored(KunenaUserHelper::getMyself()->userid));
        }

        // On a multilingual site the topics are of the language of the page (and of all languages) unless another language, or all
        // languages, was chosen.
        $language = '';

        if (KunenaMultilanguage::isEnabled()) {
            $choice   = $this->input->getString('flang', '');
            $language = $choice === 'all' ? 'all' : (isset(KunenaMultilanguage::getLanguages()[$choice]) ? $choice : KunenaMultilanguage::getCurrent());

            if ($language !== 'all') {
                $finder->filterByLanguage($language);
            }
        }

        // Only a tag which the user can see filters: a filter by another tag would show which topics have it. The tag may be of another language: its
        // badge is at the topic, and the click on it gave the topics without the tag too.
        $tag = KunenaTopicTags::isEnabled() ? $this->input->getInt('ftag', 0) : 0;

        if ($tag && !isset(KunenaTopicTags::getAvailable(true)[$tag])) {
            $tag = 0;
        }

        // The category of the list is no filter of the bar either: without the bar the unread topics of one category were those of the forum.
        $catid = $this->input->getInt('catid', 0);

        if ($category && $catid) {
            $finder->filterByCategories(KunenaCategoryHelper::getCategories([$catid], false, 'read'));
        }

        // The filters need the reload in the background of the template: without it there is no filter bar, and the
        // filters in an old address do nothing. The tag is no filter of the bar only: the badge of a tag in every list links to
        // the list of its topics, which showed all the topics of the forum.
        if (!KunenaFactory::getTemplate()->params->get('ajaxTopicList', 1)) {
            $this->filterBar = false;
            $finder->filterByTag($tag);

            return;
        }

        // Not in a list which is shown inside another page (a module, the profile of a user).
        $this->filterBar = !$this->getOptions()->get('embedded', false);

        $this->filters   = [
            'tag'      => $tag,
            'status'   => $this->input->getCmd('fstatus', ''),
            'q'        => trim($this->input->getString('fq', '')),
            'author'   => trim($this->input->getString('fauthor', '')),
            'language' => $language,
        ];

        $finder
            ->filterByTag($this->filters['tag'])
            ->filterByStatus($this->filters['status'])
            ->filterBySubject($this->filters['q'])
            ->filterByAuthorName($this->filters['author']);
    }

    /**
     * The links to the other pages keep the filters of the list: the current address keeps only the values made of letters and digits,
     * so a language (en-GB), a subject or a name with another character was lost, and page 2 was a page of the whole list.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function keepFilters(): void
    {
        if ($this->getOptions()->get('embedded', false)) {
            return;
        }

        foreach ($this->filterBar ? ['fq', 'fauthor', 'flang'] : ['flang'] as $name) {
            $value = trim($this->input->getString($name, ''));

            if ($value !== '') {
                $this->pagination->setAdditionalUrlParam($name, $value);
            }
        }
    }

    /**
     * Prepare topics by preloading needed information.
     *
     * @param   array  $userIds  List of additional user Ids to be loaded.
     * @param   array  $mesIds   List of additional message Ids to be loaded.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function prepareTopics(array $userIds = [], array $mesIds = [])
    {
        // Collect user Ids for avatar prefetch when integrated.
        $lastIds = [];

        if (!$this->topics) {
            return;
        }

        foreach ($this->topics as $topic) {
            $userIds[(int) $topic->first_post_userid] = (int) $topic->first_post_userid;
            $userIds[(int) $topic->last_post_userid]  = (int) $topic->last_post_userid;
            $lastIds[(int) $topic->last_post_id]      = (int) $topic->last_post_id;
        }

        // The statistics widget of the page links to the latest member: load that user with the authors, not with an own query.
        if ($this->config->showStats) {
            $statistics = KunenaStatistics::getInstance();
            $statistics->loadLastUserId();

            if ($statistics->lastUserId) {
                $userIds[(int) $statistics->lastUserId] = (int) $statistics->lastUserId;
            }
        }

        // The positions of the last posts in the categories where the user sees the unapproved and deleted posts too (he moderates
        // them): the link to the last post counts them. It was all the last posts of the list as soon as he moderated any category.
        $moderatedLastIds = [];

        if ($this->me->exists() && ($this->me->isAdmin() || KunenaAccess::getInstance()->getModeratorStatus())) {
            foreach ($this->topics as $topic) {
                if ($this->me->isModerator($topic->getCategory())) {
                    $moderatedLastIds[(int) $topic->last_post_id] = (int) $topic->last_post_id;
                }
            }
        }

        // A page with several lists (the tabs of a profile) prepares all of them first: the list adds what it needs, and it is
        // loaded with what the other lists need (one query per kind for all the lists).
        if (KunenaTopicListPreload::isCollecting()) {
            KunenaTopicListPreload::add((array) $this->topics, $userIds, $lastIds, $mesIds + $moderatedLastIds);
        } else {
            // Prefetch all users/avatars to avoid user by user queries during template iterations.
            if (!empty($userIds)) {
                KunenaUserHelper::loadUsers($userIds);
            }

            $topicIds = array_values(array_map(static fn ($topic) => (int) $topic->id, (array) $this->topics));
            KunenaTopicHelper::getUserTopics($topicIds);
            KunenaTopicTags::preload($topicIds);

            // The last posts are needed one by one below: load them with one query.
            KunenaMessageHelper::getMessages($lastIds);

            $mesIds += KunenaTopicHelper::fetchNewStatus((array) $this->topics);

            $mesIds += $moderatedLastIds;

            // Load position information for all selected messages.
            if ($mesIds) {
                KunenaMessageHelper::loadLocation($mesIds);
            }
        }

        $this->allowed = md5(serialize(KunenaAccess::getInstance()->getAllowedCategories()));
        $options       = ['defaultgroup' => 'com_kunena'];
        $this->cache   = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', $options);

        /*
        if ($cache->start("{$this->ktemplate->name}.common.jump.{$allowed}", 'com_kunena.template'))
        {
            return;
        }*/

        // The forum jump: the sections and the categories which the user may read, loaded when it is used (Kunenaforum::jumplist()).
        // Nothing is chosen ("Forum top" shows): the first category of the forum was chosen, so "Go" jumped there.
        $this->catParams    = ['sections' => 1, 'catid' => 0, 'preselect' => false];
        $this->categorylist = HTMLHelper::_('kunenaforum.jumplist', 0, 'class="form-select fbs" size="1" aria-label="' . Text::_('COM_KUNENA_CATEGORY') . '"');

        $this->input = $this->app->getInput();

        // Run events.
        $params = new Registry();
        $params->set('ksource', 'kunena');
        $params->set('kunena_view', 'topic');
        $params->set('kunena_layout', 'list');
        PluginHelper::importPlugin('kunena');
        // The Joomla content plugins of the target topic_list_default (the system plugin of Kunena) run on the modules at the top of the list of topics (kunena_top).
        WidgetModule::prepareWith('kunena_top', 'topic_list_default');

        // The positions between the topics of the list: kunena_topic_<n>.
        WidgetModule::prepareWith('kunena_topic_*', 'topic_list_rows');

        // Each topic of the list for the plugins of Kunena, as the topic page does with its topic and its messages (kunena.topic,
        // kunena.messages): the event of the list had the topic of the page as its subject, which a list has not, so it was off.
        foreach ((array) $this->topics as $topic) {
            $prepareEvent = new KunenaPrepareEvent('onKunenaPrepare', [
                'context' => 'kunena.topic.list',
                'subject' => $topic,
                'params'  => $params,
                'page'    => 0,
            ]);
            $this->app->getDispatcher()->dispatch('onKunenaPrepare', $prepareEvent);
        }
    }

    /**
     * Prepare document.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function prepareDocument()
    {
        $page       = $this->pagination->pagesCurrent;
        $total      = $this->pagination->pagesTotal;
        $headerText = $this->headerText . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');

        $menu_item = $this->app->getMenu()->getActive();

        $robots = $this->app->get('robots');

        if ($robots == 'noindex, follow') {
            $this->setMetaData('robots', 'noindex, follow');
        } elseif ($robots == 'index, nofollow') {
            $this->setMetaData('robots', 'index, nofollow');
        } elseif ($robots == 'noindex, nofollow') {
            $this->setMetaData('robots', 'noindex, nofollow');
        } else {
            $this->setMetaData('robots', 'index, follow');
        }

        if ($menu_item) {
            $params             = $menu_item->getParams();
            $params_title       = $params->get('page_title');
            $params_description = $params->get('menu-meta_description');
            $params_robots      = $params->get('robots');

            if (!empty($params_title)) {
                $title = $params->get('page_title') . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
                $this->setTitle($title);
            } else {
                $this->setTitle($headerText);
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description') . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
                $this->setDescription($description);
            } else {
                $description = Text::_('COM_KUNENA_THREADS_IN_FORUM') . ': ' . $this->config->boardTitle . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
                $this->setDescription($description);
            }

            if (!empty($params_robots)) {
                $robots = $params->get('robots');
                $this->setMetaData('robots', $robots);
            }
        }
    }

    /**
     * Get Topic Actions.
     *
     * @param   array  $topics   topics
     * @param   array  $actions  actions
     *
     * @return  array|void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function getTopicActions(array $topics, $actions = ['delete', 'approve', 'undelete', 'move', 'status', 'permdelete'])
    {
        if (!$actions) {
            return;
        }

        $options                = [];
        $options['none']        = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));
        $options['unsubscribe'] = HTMLHelper::_('select.option', 'unsubscribe', Text::_('COM_KUNENA_UNSUBSCRIBE_SELECTED'));
        $options['unfavorite']  = HTMLHelper::_('select.option', 'unfavorite', Text::_('COM_KUNENA_UNFAVORITE_SELECTED'));
        $options['move']        = HTMLHelper::_('select.option', 'move', Text::_('COM_KUNENA_MOVE_SELECTED'));
        $options['approve']     = HTMLHelper::_('select.option', 'approve', Text::_('COM_KUNENA_APPROVE_SELECTED'));
        $options['delete']      = HTMLHelper::_('select.option', 'delete', Text::_('COM_KUNENA_DELETE_SELECTED'));
        $options['permdelete']  = HTMLHelper::_('select.option', 'permdel', Text::_('COM_KUNENA_BUTTON_PERMDELETE_LONG'));
        $options['undelete']    = HTMLHelper::_('select.option', 'restore', Text::_('COM_KUNENA_BUTTON_UNDELETE_LONG'));
        $options['status']      = HTMLHelper::_('select.option', 'status', Text::_('COM_KUNENA_BULK_SET_STATUS'));

        // Only display actions that are available to user.
        $actions = array_combine($actions, array_fill(0, \count($actions), false));
        array_unshift($actions, $options['none']);

        foreach ($topics as $topic) {
            foreach ($actions as $action => $value) {
                if ($value !== false) {
                    continue;
                }

                switch ($action) {
                    case 'unsubscribe':
                    case 'unfavorite':
                        $actions[$action] = isset($options[$action]) ? $options[$action] : false;
                        break;
                    default:
                        $actions[$action] = isset($options[$action]) && $topic->isAuthorised($action) ? $options[$action] : false;
                }
            }
        }

        $actions = array_filter($actions, function ($item) {
            return !empty($item);
        });

        if (\count($actions) == 1) {
            return;
        }

        return $actions;
    }

    /**
     * Get Message Actions.
     *
     * @param   array  $messages  messages
     * @param   array  $actions   actions
     *
     * @return  array|void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function getMessageActions(array $messages, $actions = ['approve', 'undelete', 'delete', 'move', 'permdelete'])
    {
        if (!$actions) {
            return;
        }

        $options               = [];
        $options['none']       = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));
        $options['approve']    = HTMLHelper::_('select.option', 'approve_posts', Text::_('COM_KUNENA_APPROVE_SELECTED'));
        $options['delete']     = HTMLHelper::_('select.option', 'delete_posts', Text::_('COM_KUNENA_DELETE_SELECTED'));
        $options['move']       = HTMLHelper::_('select.option', 'move', Text::_('COM_KUNENA_MOVE_SELECTED'));
        $options['permdelete'] = HTMLHelper::_('select.option', 'permdel_posts', Text::_('COM_KUNENA_BUTTON_PERMDELETE_LONG'));
        $options['undelete']   = HTMLHelper::_('select.option', 'restore_posts', Text::_('COM_KUNENA_BUTTON_UNDELETE_LONG'));

        // Only display actions that are available to user.
        $actions = array_combine($actions, array_fill(0, \count($actions), false));
        array_unshift($actions, $options['none']);

        foreach ($messages as $message) {
            foreach ($actions as $action => $value) {
                if ($value !== false) {
                    continue;
                }

                $actions[$action] = isset($options[$action]) && $message->isAuthorised($action) ? $options[$action] : false;
            }
        }

        $actions = array_filter($actions, function ($item) {
            return !empty($item);
        });

        if (\count($actions) == 1) {
            return;
        }

        return $actions;
    }
}
