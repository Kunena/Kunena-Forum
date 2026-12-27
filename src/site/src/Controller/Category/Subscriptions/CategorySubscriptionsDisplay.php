<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.Category
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\Category\Subscriptions;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Model\CategoryModel;

/**
 * Class ComponentCategoryControllerSubscriptionsDisplay
 *
 * @since   Kunena 4.0
 */
class CategorySubscriptionsDisplay extends KunenaControllerDisplay
{
    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $total = null;

    /**
     * @var     KunenaPagination|null
     * @since   Kunena 6.0
     */
    public mixed $pagination = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $categories = [];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Category/List';

    public mixed $model = null;

    public mixed $state = null;

    public mixed $actions = null;

    /**
     * Prepare category subscriptions display.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $this->model = new CategoryModel([]);
        $this->model->initialize($this->getOptions(), $this->getOptions()->get('embedded', false));
        $this->state = $this->model->getState();

        $me = KunenaUserHelper::getMyself();

        if (!$me->exists()) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 401);
        }

        $this->user = KunenaUserHelper::get($this->state->get('user'));

        // The subscriptions of a user are for him and for the moderators (the id of the user comes from the request), as the
        // subscribed topics in TopicListingUserDisplay.
        if ($this->user->userid != $me->userid && !$me->isModerator()) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        $limit = $this->input->getInt('limit', 0);

        if ($limit < 1 || $limit > 100) {
            $limit = 20;
        }

        $limitstart = $this->input->getInt('limitstart', 0);

        if ($limitstart < 0) {
            $limitstart = 0;
        }

        // From the start of a page, as the pagination counts: with another start the list left out categories of the page which it named.
        $limitstart -= $limitstart % $limit;

        // The page of the list: without the start and the limit every page showed the first categories again.
        list($total, $this->categories) = KunenaCategoryHelper::getLatestSubscriptions($this->state->get('user'), $limitstart, $limit);

        $topicIds = [];
        $userIds  = [];
        $postIds  = [];

        foreach ($this->categories as $category) {
            // Get list of topics.
            if ($category->last_topic_id) {
                $topicIds[$category->last_topic_id] = $category->last_topic_id;
            }
        }

        // Pre-fetch topics (also display unauthorized topics as they are in allowed categories).
        $topics = KunenaTopicHelper::getTopics($topicIds, 'none');

        // Pre-fetch users (and get last post ids for moderators).
        foreach ($topics as $topic) {
            $userIds[$topic->last_post_userid] = $topic->last_post_userid;
            $postIds[$topic->id]               = $topic->last_post_id;
        }

        KunenaUserHelper::loadUsers($userIds);
        KunenaMessageHelper::getMessages($postIds);

        // Pre-fetch user related stuff.
        if ($me->exists() && !$me->isBanned()) {
            // Load new topic counts.
            KunenaCategoryHelper::getNewTopics(array_keys($this->categories));
        }

        $this->actions = $this->getActions();

        // The pagination of the forum: its links keep the address of the list (Joomla's lost the user and the layout).
        $this->pagination = new KunenaPagination($total, $limitstart, $limit);

        // In the tab of a profile the pages are the ones of the list of the subscriptions of that user: the links had the address
        // of the profile, which shows the first page of the tab again. With the length of the pages of the tab, the one of the list is another.
        if ($this->getOptions()->get('embedded', false)) {
            $this->pagination->setUri(new Uri('index.php?option=com_kunena&view=category&layout=user&userid=' . (int) $this->user->userid . '&limit=' . $limit));
        }

        $this->headerText = Text::_('COM_KUNENA_CATEGORY_SUBSCRIPTIONS');
    }

    /**
     * Get topic action option list.
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getActions()
    {
        $options   = [];
        $options[] = HTMLHelper::_('select.option', 'none', Text::_('COM_KUNENA_BULK_CHOOSE_ACTION'));
        $options[] = HTMLHelper::_('select.option', 'unsubscribe', Text::_('COM_KUNENA_UNSUBSCRIBE_SELECTED'));

        return $options;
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
                $title = $params->get('page_title');
                $this->setTitle($title);
            } else {
                $title = Text::_('COM_KUNENA_VIEW_CATEGORIES_USER');
                $this->setTitle($title);
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description');
                $this->setDescription($description);
            } else {
                $description = Text::_('COM_KUNENA_CATEGORY_SUBSCRIPTIONS') . ' - ' . $this->config->boardTitle;
                $this->setDescription($description);
            }

            if (!empty($params_robots)) {
                $robots = $params->get('robots');
                $this->setMetaData('robots', $robots);
            }
        }
    }
}
