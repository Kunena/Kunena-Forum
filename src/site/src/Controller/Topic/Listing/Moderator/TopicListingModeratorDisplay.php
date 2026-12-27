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

namespace Kunena\Forum\Site\Controller\Topic\Listing\Moderator;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicFinder;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controller\Topic\Listing\ListDisplay;
use RuntimeException;

/**
 * Class ComponentTopicControllerListDisplay
 *
 * @since   Kunena 4.0
 */
class TopicListingModeratorDisplay extends ListDisplay
{
    public mixed $model = null;

    public mixed $state = null;

    public mixed $moreUri = null;

    public mixed $access = null;

    public mixed $params = null;

    public mixed $embedded = null;

    public mixed $mesIds = null;

    public mixed $actions = null;
    /**
     * Prepare topic list for moderators.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    protected function before()
    {
        parent::before();

        $this->me       = KunenaUserHelper::getMyself();
        $access         = KunenaAccess::getInstance();
        // Embedded only when the caller says so (the tabs of a profile), as the model reads it: a page of the list was taken as
        // embedded, without its forum jump.
        $this->embedded = (bool) $this->getOptions()->get('embedded', false);

        // The settings of the menu item of the page (the application merges them with the ones of the component): the ones of the
        // component only were read, so the categories chosen in the menu item were never used.
        $params = method_exists($this->app, 'getParams') ? $this->app->getParams('com_kunena') : ComponentHelper::getParams('com_kunena');
        $start  = $this->input->getInt('limitstart', 0);
        $limit  = $this->input->getInt('limit', 0);
        $Itemid = $this->input->getInt('Itemid');

        if (!$Itemid && $this->config->sefRedirect) {
            try {
                if ($this->config->moderatorsId) {
                    $itemid = $this->config->moderatorsId;
                } else {
                    $menu      = $this->app->getMenu();
                    $getid     = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=topics&layout=moderator"));
                    $itemid    = $getid?->id;
                }

                if (!$itemid) {
                    $itemid = KunenaRoute::fixMissingItemID();
                }

                // Not in $params: those of the page are read below, and without a menu item there is no redirect (a fatal error).
                $redirect = [
                    'option' => 'com_kunena',
                    'view'   => 'topics',
                    'layout' => 'moderator',
                    'Itemid' => $itemid,
                ];

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($redirect['Itemid'])) {
                    $this->redirectToMenuItem($redirect);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage());
            }
        }

        if ($limit < 1 || $limit > 100) {
            $limit = $this->config->threadsPerPage;
        }

        // Get configuration from menu item.
        $categoryIds = $params->get('topics_categories', []);
        // "Hide the categories" of the menu item is 2 (1 is "Show"), as in TopicsModel: 2 showed the chosen categories.
        $reverse     = \in_array((int) $params->get('topics_catselection', 1), [0, 2], true);

        // Make sure that category list is an array.
        if (!\is_array($categoryIds)) {
            $categoryIds = explode(',', $categoryIds);
        }

        if ((!$reverse && empty($categoryIds)) || \in_array(0, $categoryIds)) {
            $categoryIds = false;
        }

        $categories = KunenaCategoryHelper::getCategories($categoryIds, $reverse);

        $threadsId    = KunenaMessageHelper::getMessagesFromUsers(array_keys($access->getModerators() + $access->getAdmins()));
        $threadSearch = [];

        foreach ($threadsId as $thread) {
            $threadSearch[] = $thread->thread;
        }

        $threadSearch = implode(',', $threadSearch);

        $finder = new KunenaTopicFinder();

        // Filters of the filter bar.
        $this->applyFilters($finder, false, true);

        $finder
            ->filterByCategories($categories)
            ->filterByMoved(false)
            ->filterTopicNotIn($threadSearch)
            ->where('locked', '=', 0);

        // The topics of the page: they were read without the start and the length of the page, every page showed the first one.
        $this->pagination = new KunenaPagination($finder->count(), $start, $limit);
        $this->keepFilters();

        $this->topics = $finder
            ->order('last_post_time', -1)
            // The id last, as in the other lists: topics of the same second had no order of their own.
            ->order('id', -1)
            ->start($this->pagination->limitstart)
            ->limit($this->pagination->limit)
            ->find();

        if ($this->topics) {
            $this->prepareTopics();
        }

        $actions        = ['delete', 'approve', 'undelete', 'move', 'status', 'permdelete'];
        $this->actions  = $this->getTopicActions($this->topics, $actions);

        $this->headerText = Text::_('COM_KUNENA_TOPICS_NEEDS_ATTENTION');
    }
}
