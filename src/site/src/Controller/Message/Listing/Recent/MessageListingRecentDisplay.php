<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Message
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Message\Listing\Recent;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageBookmarks;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageFinder;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use Kunena\Forum\Site\Controller\Topic\Listing\ListDisplay;
use Kunena\Forum\Site\Layout\Widget\WidgetModule;
use Kunena\Forum\Site\Model\TopicsModel;

/**
 * Class ComponentKunenaControllerMessageListRecentDisplay
 *
 * @since   Kunena 4.0
 */
class MessageListingRecentDisplay extends ListDisplay
{
    /**
     * @var     array|KunenaMessage[]
     * @since   Kunena 6.0
     */
    public mixed $messages = null;

    public mixed $model = null;

    public mixed $state = null;

    public mixed $moreUri = null;

    public mixed $embedded = null;

    public mixed $view = null;

    public mixed $messagemore = null;

    public mixed $actions = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Message/List';

    /**
     * Prepare category list display.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $this->model = new TopicsModel([]);
        $this->model->initialize($this->getOptions(), $this->getOptions()->get('embedded', false));
        $this->state   = $this->model->getState();
        $this->me      = KunenaUserHelper::getMyself();
        $this->moreUri = null;

        $this->embedded = $this->getOptions()->get('embedded', false);

        if ($this->embedded) {
            $this->moreUri = $this->getMoreUri();
            $this->moreUri->setVar('Itemid', KunenaRoute::getItemID($this->moreUri));
        }

        $start      = $this->state->get('list.start');
        $limit      = $this->state->get('list.limit');
        $this->view = $this->state->get('view');

        // Handle &sel=x parameter.
        $time = $this->state->get('list.time');

        if ($time < 0) {
            $time = null;
        } elseif ($time == 0) {
            $time = new Date(KunenaFactory::getSession()->lasttime);
        } else {
            $time = new Date(Factory::getDate()->toUnix() - ($time * 3600));
        }

        $userid = $this->state->get('user');

        if ($userid == '*') {
            $userid = null;
        }

        // The user 0 is everybody (a menu item without a user, as the feeds): it was the user of the guests, and the list had only
        // the posts of the guests.
        $user = is_numeric($userid) && (int) $userid > 0 ? KunenaUserHelper::get($userid) : null;

        // Get categories for the filter.
        $categoryIds = $this->state->get('list.categories');
        $reverse     = !$this->state->get('list.categories.in');
        $authorise   = 'read';
        $order       = 'time';

        $finder = new KunenaMessageFinder();
        $finder->filterByTime($time);

        switch ($this->state->get('list.mode')) {
            case 'unapproved':
                $authorise = 'topic.post.approve';
                $finder
                    ->filterByUser(null, 'author')
                    ->filterByHold([1])
                    ->filterNotScheduled();
                break;
            case 'deleted':
                $authorise = 'topic.post.undelete';
                $finder
                    ->filterByUser($user, 'author')
                    ->filterByHold([2, 3]);
                break;
            case 'mythanks':
            case 'thankyou':
                // Not when the thank-yous are off: their buttons and the tab of the profile are hidden then, and the lists still
                // opened by their address, with the thank-yous stored before (who thanked whom), also for the guests.
                if (!$this->config->showThankYou) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 404);
                }

                // The thank-yous of one user, without a choice those of the visitor: for a guest, who has none, no user was a list of
                // all the posts of the forum.
                $user ??= KunenaUserHelper::getMyself();

                if (!$user->exists()) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 401);
                }

                $finder
                    ->filterByUser($user, $this->state->get('list.mode') === 'mythanks' ? 'thanker' : 'thankee')
                    ->filterByHold([0]);
                break;
            case 'bookmarks':
                // The bookmarks are private: always the ones of the user who is logged in, whatever the request asks.
                $me = KunenaUserHelper::getMyself();

                if (!KunenaMessageBookmarks::mayBookmark($me, !isset($this->config->bookmarks) || (bool) $this->config->bookmarks)) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), $me->exists() ? 404 : 401);
                }

                $finder
                    ->filterByUser($me, 'bookmarker')
                    ->filterByHold([0]);
                break;
            default:
                $finder
                    ->filterByUser($user, 'author')
                    ->filterByHold([0]);

                // The recent posts of all the users: not those of the users whom the visitor ignores ("the messages and the topics of
                // this user are hidden for you", as the topic lists leave them out). The posts of one user stay when he is chosen.
                if (!$user) {
                    $finder->filterOutAuthors(KunenaUserIgnore::getIgnored((int) KunenaUserHelper::getMyself()->userid));
                }

                // The option "Deleted Topics" of the menu item, which nothing read.
                if ($this->getOptions()->get('topics_deletedtopics')) {
                    $finder->filterBySeenDeleted(KunenaUserHelper::getMyself());
                }
                break;
        }

        $categories = KunenaCategoryHelper::getCategories($categoryIds, $reverse, $authorise);

        // The deleted ones of the categories where the user sees them ("Show deleted messages").
        if ($this->state->get('list.mode') === 'deleted') {
            $categories = KunenaAccess::getInstance()->filterSeeDeleted($categories, $this->me);
        }

        $finder->filterByCategories($categories);

        // Only the posts which the visitor may read are counted: in the categories with "own topics only" the count had the posts
        // in the topics of others, which the list then left out.
        $finder->filterByUserAccess(KunenaUserHelper::getMyself());

        $this->pagination = new KunenaPagination($finder->count(), $start, $limit);

        $doc = $this->app->getDocument();

        if (!$start) {
            foreach ($doc->_links as $key => $value) {
                if (\is_array($value)) {
                    if (\array_key_exists('relation', $value)) {
                        if ($value['relation'] == 'canonical') {
                            $canonicalUrl               = KunenaRoute::_();
                            $doc->_links[$canonicalUrl] = $value;
                            unset($doc->_links[$key]);
                            break;
                        }
                    }
                }
            }
        }

        $pagdata = $this->pagination->getData();

        if ($pagdata->previous->link) {
            $pagdata->previous->link = str_replace('limitstart=0', '', $pagdata->previous->link);
            $doc->addHeadLink($pagdata->previous->link, 'prev');
        }

        if ($pagdata->next->link) {
            $doc->addHeadLink($pagdata->next->link, 'next');
        }

        $page = $this->pagination->pagesCurrent;

        if ($page > 1) {
            foreach ($doc->_links as $key => $value) {
                if (\is_array($value)) {
                    if (\array_key_exists('relation', $value)) {
                        if ($value['relation'] == 'canonical') {
                            $canonicalUrl               = KunenaRoute::_();
                            $doc->_links[$canonicalUrl] = $value;
                            unset($doc->_links[$key]);
                            break;
                        }
                    }
                }
            }
        }

        if ($this->moreUri) {
            $this->pagination->setUri($this->moreUri);
        }

        $this->messages = $finder
            ->order($order, -1)
            // The id last: rows of the same second had no order of their own, so one could be on two pages and another on none.
            ->order('id', -1)
            ->start($this->pagination->limitstart)
            ->limit($this->pagination->limit)
            ->find();

        // The Joomla content plugins of the modules between the posts (the system plugin of Kunena chooses the targets): the position of
        // a row is the number of that row in the list (Message/Row).
        foreach (array_keys((array) $this->messages) as $row) {
            WidgetModule::prepareWith((string) $row, 'message_list_rows');
        }

        // Load topics...
        $topicIds = [];

        foreach ($this->messages as $message) {
            $topicIds[(int) $message->thread] = (int) $message->thread;
        }

        $this->topics = KunenaTopicHelper::getTopics($topicIds, 'none');

        $userIds = $mesIds = [];

        foreach ($this->messages as $message) {
            $userIds[(int) $message->userid] = (int) $message->userid;
            $mesIds[(int) $message->id]      = (int) $message->id;
        }

        if ($this->topics) {
            $this->prepareTopics($userIds, $mesIds);
        }

        switch ($this->state->get('list.mode')) {
            case 'unapproved':
                $this->headerText  = Text::_('COM_KUNENA_VIEW_TOPICS_POSTS_MODE_UNAPPROVED');
                $this->messagemore = 'COM_KUNENA_X_MESSAGES_MORE';
                $actions           = ['approve', 'delete', 'move', 'permdelete'];
                break;
            case 'deleted':
                $this->headerText  = Text::_('COM_KUNENA_VIEW_TOPICS_POSTS_MODE_DELETED');
                $this->messagemore = 'COM_KUNENA_X_MESSAGES_MORE';
                $actions           = ['undelete', 'delete', 'move', 'permdelete'];
                break;
            case 'mythanks':
                $this->headerText  = Text::_('COM_KUNENA_VIEW_TOPICS_POSTS_MODE_MYTHANKS');
                $this->messagemore = 'COM_KUNENA_X_MESSAGES_MORE';
                $actions           = ['approve', 'delete', 'permdelete'];
                break;
            case 'thankyou':
                $this->headerText  = Text::_('COM_KUNENA_VIEW_TOPICS_POSTS_MODE_THANKYOU');
                // The total of the list is a number of posts (a post with five thank yous is one): "3 times" for five thank yous.
                $this->messagemore = 'COM_KUNENA_X_MESSAGES_MORE';
                $actions           = ['approve', 'delete', 'permdelete'];
                break;
            case 'bookmarks':
                $this->headerText  = Text::_('COM_KUNENA_VIEW_TOPICS_POSTS_MODE_BOOKMARKS');
                $this->messagemore = 'COM_KUNENA_X_MESSAGES_MORE';
                $actions           = [];
                break;
            case 'recent':
            default:
                $this->headerText  = Text::_('COM_KUNENA_VIEW_TOPICS_POSTS_MODE_DEFAULT');
                $this->messagemore = 'COM_KUNENA_X_MESSAGES_MORE';

                $view = $this->input->get('view');

                if ($view == 'user') {
                    // The name as text: the layout escapes the header.
                    $this->headerText = $this->getMemberHeader($user->getName('', false));
                }

                $actions = ['approve', 'delete', 'move', 'permdelete'];
        }

        $this->actions = $this->getMessageActions($this->messages, $actions);
    }

    /**
     * The title of the recent posts of one member. Each language has its own way to say whose posts they are ("John's", "von John"):
     * it is in the language text, not here.
     *
     * @param   string  $name  The name of the member, as text
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function getMemberHeader(string $name): string
    {
        // The empty value is for a language override of a site from before 8.0 ("%s%s recent posts"): without it PHP throws an error.
        return Text::sprintf('COM_KUNENA_VIEW_TOPICS_POSTS_MODE_DEFAULT_NEW', $name, '');
    }

    /**
     * The URI of the page links of an embedded list, with the time selection of the list.
     *
     * @return  Uri
     *
     * @since   Kunena 8.0
     */
    protected function getMoreUri(): Uri
    {
        return new Uri(
            'index.php?option=com_kunena&view=topics&layout=posts&mode=' . $this->state->get('list.mode')
            . '&userid=' . $this->state->get('user') . '&limit=' . $this->state->get('list.limit')
            . '&sel=' . $this->state->get('list.time')
        );
    }

    /**
     * Prepare document.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument()
    {
        $page  = $this->pagination->pagesCurrent;
        $total = $this->pagination->pagesTotal;
        $user  = KunenaUserHelper::get($this->state->get('user'));

        // The name as text: the title and the description of the page are escaped by Joomla (it had &amp; for a &).
        $headerText = $this->headerText . ' ' . Text::_('COM_KUNENA_FROM') . ' ' . $user->getName('', false) . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
        $menu_item  = $this->app->getMenu()->getActive();
        $robots     = $this->app->get('robots');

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

            if ($this->state->get('list.mode') == 'latest' && !empty($this->state->get('user'))) {
                $this->setTitle($headerText);
            } elseif (!empty($params_title)) {
                // The "Browser Page Title" of the menu item (menu-title, which was read, is no parameter: the title was empty).
                $this->setTitle($params_title);
            } else {
                $title = $this->headerText . ' ' . Text::_('COM_KUNENA_ON') . ' ' . $menu_item->title;
                $this->setTitle($title);
            }

            if ($this->state->get('list.mode') == 'latest' && !empty($this->state->get('user'))) {
                $this->setDescription($headerText);
            } elseif (!empty($params_description)) {
                $description = $params->get('menu-meta_description') . ' ' . Text::_('COM_KUNENA_ON') . ' ' . $menu_item->title . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
                $this->setDescription($description);
            } else {
                $description = $this->headerText . ' ' . Text::_('COM_KUNENA_ON') . ' ' . $menu_item->title . ': ' . $this->config->boardTitle . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
                $this->setDescription($description);
            }

            if (!empty($params_robots)) {
                $robots = $params->get('robots');
                $this->setMetaData('robots', $robots);
            }
        }
    }
}
