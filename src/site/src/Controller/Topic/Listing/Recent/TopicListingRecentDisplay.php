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

namespace Kunena\Forum\Site\Controller\Topic\Listing\Recent;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicFinder;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controller\Topic\Listing\ListDisplay;
use Kunena\Forum\Site\Model\TopicsModel;
use RuntimeException;

/**
 * Class ComponentTopicControllerListRecentDisplay
 *
 * @since   Kunena 4.0
 */
class TopicListingRecentDisplay extends ListDisplay
{
    public mixed $state = null;

    public mixed $embedded = null;

    public mixed $actions = null;

    /**
     * Prepare recent topics list.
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

        $model = new TopicsModel([]);
        $model->initialize($this->getOptions(), $this->getOptions()->get('embedded', false));
        $this->state    = $model->getState();
        $this->me       = KunenaUserHelper::getMyself();
        $holding        = $this->getOptions()->get('topics_deletedtopics');
        // Embedded only when the caller says so (the tabs of a profile), as the model reads it: a page of the list was taken as
        // embedded, without its forum jump.
        $this->embedded = (bool) $this->getOptions()->get('embedded', false);

        $start = $this->state->get('list.start');
        $limit = $this->state->get('list.limit');

        $Itemid = $this->input->getInt('Itemid');
        $format = $this->input->getCmd('format');

        if (!$Itemid && $format != 'feed' && $this->config->sefRedirect) {
            try {
                if ($this->config->topicListId) {
                    $itemid = $this->config->topicListId;
                } else {
                    $menu      = $this->app->getMenu();
                    $getid     = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=topics&mode={$this->state->get('list.mode')}"));
                    $itemid    = $getid?->id;
                }

                if (!$itemid) {
                    $itemid = KunenaRoute::fixMissingItemID();
                }

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'topics',
                    'mode'   => $this->state->get('list.mode'),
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

        // Handle &sel=x parameter.
        $time = $this->state->get('list.time');

        if ($time < 0) {
            $time = null;
        } elseif ($time == 0) {
            $time = new Date(KunenaFactory::getSession()->lasttime);
        } else {
            $time = new Date(Factory::getDate()->toUnix() - ($time * 3600));
        }

        // Get categories for the filter.
        $categoryIds = $this->state->get('list.categories');
        $reverse     = !$this->state->get('list.categories.in');
        $authorise   = 'read';
        $order       = 'last_post_time';

        if (!isset($categoryIds)) {
            $categoryIds = false;
        }

        $finder = new KunenaTopicFinder();

        // The deleted list includes the shadow topics, so that the moderators can restore them or delete them for good (issue #6258).
        if ($this->state->get('list.mode') !== 'deleted') {
            $finder->filterByMoved(false);
        }

        switch ($this->state->get('list.mode')) {
            case 'topics':
                $order = 'first_post_time';
                $finder
                    ->filterByHold([0])
                    ->filterByTime($time, null, false);
                break;
            case 'sticky':
                $finder
                    ->filterByHold([0])
                    ->where('a.ordering', '>', 0)
                    ->filterByTime($time);
                break;
            case 'locked':
                $finder
                    ->filterByHold([0])
                    ->where('a.locked', '>', 0)
                    ->filterByTime($time);
                break;
            case 'noreplies':
                $finder
                    ->filterByHold([0])
                    ->where('a.posts', '=', 1)
                    ->filterByTime($time);
                break;
            case 'unapproved':
                $authorise = 'topic.approve';
                $finder
                    ->filterByHold([1])
                    ->filterByTime($time);
                break;
            case 'deleted':
                $authorise = 'topic.undelete';
                $finder
                    ->filterByHold([2, 3])
                    ->filterByTime($time);
                break;
            case 'replies':
            default:
                $finder
                    ->filterByHold([0])
                    ->filterByTime($time);
                break;
        }

        // Filters of the filter bar.
        $this->applyFilters($finder, false, \in_array($this->state->get('list.mode'), ['unapproved', 'deleted'], true));

        $categories = KunenaCategoryHelper::getCategories($categoryIds, $reverse, $authorise);

        // The deleted ones of the categories where the user sees them ("Show deleted messages").
        if ($this->state->get('list.mode') === 'deleted') {
            $categories = KunenaAccess::getInstance()->filterSeeDeleted($categories, $this->me);
        }

        $finder->filterByCategories($categories);

        // The option "Deleted Topics" of the menu item. It gave the text "0,2,3" as one state, which is 0: no deleted topic was shown.
        if ($holding && !\in_array($this->state->get('list.mode'), ['unapproved', 'deleted'], true)) {
            $finder->filterBySeenDeleted($this->me);
        }

        $this->pagination = new KunenaPagination($finder->count(), $start, $limit);
        $this->keepFilters();

        $doc = $this->app->getDocument();

        $page = $this->pagination->pagesCurrent;

        $pagdata = $this->pagination->getData();

        if ($pagdata->previous->link) {
            $pagdata->previous->link = str_replace('?limitstart=0', '', $pagdata->previous->link);
            $doc->addHeadLink($pagdata->previous->link, 'prev');
        }

        if ($pagdata->next->link) {
            $doc->addHeadLink($pagdata->next->link, 'next');
        }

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

        $this->topics = $finder
            ->order($order, -1)
            // The id last: rows of the same second had no order of their own, so one could be on two pages and another on none.
            ->order('id', -1)
            ->start($this->pagination->limitstart)
            ->limit($this->pagination->limit)
            ->find();

        if ($this->topics) {
            $this->prepareTopics();
        }

        $actions = ['delete', 'approve', 'undelete', 'move', 'status', 'permdelete'];

        // There is no active menu item when the page is not reached through a menu item.
        $activeItem  = $this->app->getMenu()->getActive();
        $params      = $activeItem ? $activeItem->getParams() : new Registry();
        $title       = $params->get('page_title');
        $pageheading = $params->get('show_page_heading');

        switch ($this->state->get('list.mode')) {
            case 'topics':
                if (!empty($title) && $pageheading) {
                    $this->headerText = $title;
                } else {
                    $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_DEFAULT_MODE_TOPICS');
                }

                $canonicalUrl = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=topics');
                break;
            case 'sticky':
                if (!empty($title) && $pageheading) {
                    $this->headerText = $title;
                } else {
                    $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_DEFAULT_MODE_STICKY');
                }

                $canonicalUrl = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=sticky');
                break;
            case 'locked':
                if (!empty($title) && $pageheading) {
                    $this->headerText = $title;
                } else {
                    $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_DEFAULT_MODE_LOCKED');
                }

                $canonicalUrl = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=locked');
                break;
            case 'noreplies':
                if (!empty($title) && $pageheading) {
                    $this->headerText = $title;
                } else {
                    $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_DEFAULT_MODE_NOREPLIES');
                }

                $canonicalUrl = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=noreplies');
                break;
            case 'unapproved':
                if (!empty($title) && $pageheading) {
                    $this->headerText = $title;
                } else {
                    $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_DEFAULT_MODE_UNAPPROVED');
                }

                $canonicalUrl = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=unapproved');
                break;
            case 'deleted':
                if (!empty($title) && $pageheading) {
                    $this->headerText = $title;
                } else {
                    $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_DEFAULT_MODE_DELETED');
                }

                $canonicalUrl = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=deleted');
                break;
            case 'replies':
            default:
                if (!empty($title) && $pageheading) {
                    $this->headerText = $title;
                } else {
                    $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_DEFAULT_MODE_TOPICS');
                }

                $canonicalUrl = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=replies');
                break;
        }

        // Two menu items of the same list, each with its own categories, are two pages: the second named the first one as its original.
        if ($activeItem && self::isListOfMenuItem($activeItem->query, (string) $this->state->get('list.mode'))) {
            $canonicalUrl = KunenaRoute::_('index.php?option=com_kunena&view=topics&mode=' . ($activeItem->query['mode'] ?? 'replies') . '&Itemid=' . (int) $activeItem->id);
        }

        $doc = $this->app->getDocument();

        foreach ($doc->_links as $key => $value) {
            if (\is_array($value)) {
                if (\array_key_exists('relation', $value)) {
                    if ($value['relation'] == 'canonical') {
                        $doc->_links[$canonicalUrl] = $value;
                        unset($doc->_links[$key]);
                        break;
                    }
                }
            }
        }

        $this->actions = $this->getTopicActions($this->topics, $actions);
    }

    /**
     * Is the list the one of the menu item (the same view and mode)?
     *
     * @param   array   $query  The query of the menu item.
     * @param   string  $mode   The mode of the list.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected static function isListOfMenuItem(array $query, string $mode): bool
    {
        $name = static fn (string $value): string => \in_array($value, ['', 'default'], true) ? 'replies' : $value;

        return ($query['view'] ?? '') === 'topics'
            && \in_array($query['layout'] ?? '', ['', 'default'], true)
            && $name((string) ($query['mode'] ?? '')) === $name($mode);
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

        $image     = null;

        $robots    = $this->app->get('robots');
        $menu_item = $this->app->getMenu()->getActive();

        $this->setMetaData('og:url', KunenaSocialMeta::pageUrl(), 'property');

        if (is_file(JPATH_SITE . '/' . $this->config->emailHeader)) {
            $image = Uri::base() . $this->config->emailHeader;
            if (!empty($image)) {
                $this->setMetaData('og:image', $image, 'property');
            }
            if (!empty($image)) {
                $this->setMetaData('twitter:image', $image, 'name');
            }
        }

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
                // The title of Open Graph and Twitter too (it was empty).
                $title = $headerText;
                $this->setTitle($title);
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description') . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
                $this->setDescription($description);
            } else {
                // A sentence of its own, not the title again ("Recent Topics: Board title"), with the list which the page shows.
                $description = Text::sprintf('COM_KUNENA_VIEW_TOPICS_META_DESCRIPTION', $this->headerText, $this->config->boardTitle) . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
                $this->setDescription($description);
            }

            if (!empty($params_robots)) {
                $robots = $params->get('robots');
                $this->setMetaData('robots', $robots);
            }

            $this->setMetaData('og:type', 'website', 'property');
            $this->setMetaData('og:description', $description, 'property');
            $this->setMetaData('og:title', $title, 'property');
            $this->setMetaData('twitter:card', 'summary', 'name');
            $this->setMetaData('twitter:title', $title, 'name');
            if (!empty($image)) {
                $this->setMetaData('twitter:image', $image, 'name');
            }
            $this->setMetaData('twitter:description', $description);
        }

        // An empty list (no topic in this mode or this period, a page past the last one) is a thin page.
        if (empty($this->topics)) {
            $this->keepOutOfIndex();
        }
    }
}
