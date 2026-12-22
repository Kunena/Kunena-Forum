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

namespace Kunena\Forum\Site\Controller\Topic\Listing\Unread;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicFinder;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controller\Topic\Listing\ListDisplay;
use Kunena\Forum\Site\Model\TopicsModel;
use RuntimeException;

/**
 * Class ComponentTopicControllerListDisplay
 *
 * @since   Kunena 4.0
 */
class TopicListingUnreadDisplay extends ListDisplay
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
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $this->model = new TopicsModel([]);
        $this->model->initialize($this->getOptions(), $this->getOptions()->get('embedded', false));
        $this->state    = $this->model->getState();
        $this->me       = KunenaUserHelper::getMyself();
        $this->access   = KunenaAccess::getInstance();
        $start          = $this->state->get('list.start');
        $limit          = $this->state->get('list.limit');
        $this->params   = ComponentHelper::getParams('com_kunena');
        $Itemid         = $this->input->getInt('Itemid');
        // Embedded only when the caller says so (the tabs of a profile), as the model reads it: a page of the list was taken as
        // embedded, without its forum jump.
        $this->embedded = (bool) $this->getOptions()->get('embedded', false);

        // Handle &sel=x parameter.
        $time = $this->state->get('list.time');

        if ($time < 0) {
            $time = null;
        } elseif ($time == 0) {
            $time = new Date(KunenaFactory::getSession()->lasttime);
        } else {
            $time = new Date(Factory::getDate()->toUnix() - ($time * 3600));
        }

        if (!$Itemid && $this->config->sefRedirect) {
            try {
                if ($this->config->moderatorsId) {
                    $itemid = $this->config->moderatorsId;
                } else {
                    $menu      = $this->app->getMenu();
                    $getid     = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=topics&layout=unread"));
                    $itemid    = $getid?->id;
                }

                if (!$itemid) {
                    $itemid = KunenaRoute::fixMissingItemID();
                }

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'topics',
                    'layout' => 'unread',
                    'Itemid' => $itemid,
                ];

                // The category of the list, which the address may have: the redirect went to the list of the whole forum.
                if ($this->input->getInt('catid') > 0) {
                    $params['catid'] = $this->input->getInt('catid');
                }

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage());
            }
        }

        // Without the "new" indicator, or for a guest, no topic is unread.
        if (!$this->config->showNew || !$this->me->exists()) {
            $this->topics     = [];
            $this->mesIds     = [];
            $this->pagination = new KunenaPagination(0, $start, $limit);
        } else {
            $finder = new KunenaTopicFinder();

            // Filters of the filter bar (the list has no category of its own).
            $this->applyFilters($finder, true);

            // The unread topics are selected in the query, so the page and the count are on the unread topics only.
            $finder
                ->filterByTime($time)
                ->order('id', 0)
                ->filterByUserAccess($this->me)
                ->filterByUserUnread($this->me, (int) KunenaFactory::getSession()->getAllReadTime());

            // The page which the pagination keeps: a start past the end (an old link) gave an empty page.
            $this->mesIds     = [];
            $this->pagination = new KunenaPagination($finder->count(), $start, $limit);
            $this->keepFilters();
            $this->topics     = $finder
                ->start($this->pagination->limitstart)
                ->limit($this->pagination->limit)
                ->find();
        }

        if ($this->topics) {
            // The number of unread messages and the first unread message of each topic come with the preparation of the topics
            // (fetchNewStatus), not with a query of their own before it.
            $this->prepareTopics();

            foreach ($this->topics as $topic) {
                $this->mesIds[$topic->id] = $topic->lastread;
            }
        }

        $actions          = ['delete', 'approve', 'undelete', 'move', 'status', 'permdelete'];
        $this->actions    = $this->getTopicActions($this->topics, $actions);
        $this->headerText = Text::_('COM_KUNENA_UNREAD');
    }
}
