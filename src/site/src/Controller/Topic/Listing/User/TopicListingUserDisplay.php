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

namespace Kunena\Forum\Site\Controller\Topic\Listing\User;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Event\KunenaGetUserTopicsEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicFinder;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Forum\Libraries\User\KunenaUserFollow;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controller\Topic\Listing\ListDisplay;
use Kunena\Forum\Site\Model\TopicsModel;
use RuntimeException;

/**
 * Class ComponentTopicControllerListUserDisplay
 *
 * @since   Kunena 4.0
 */
class TopicListingUserDisplay extends ListDisplay
{
    public mixed $state = null;

    public mixed $moreUri = null;

    public mixed $embedded = null;

    public mixed $page = null;

    public mixed $actions = null;

    /**
     * Prepare user's topic list.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $model = new TopicsModel();
        $model->initialize($this->getOptions(), $this->getOptions()->get('embedded', false));
        $this->state   = $model->getState();
        $this->me      = KunenaUserHelper::getMyself();
        $this->moreUri = null;

        // Embedded only when the caller says so (the tabs of a profile), as the model reads it: a page of the list was taken as
        // embedded, without its forum jump.
        $this->embedded = (bool) $this->getOptions()->get('embedded', false);

        if ($this->embedded) {
            $this->moreUri = new Uri(
                'index.php?option=com_kunena&view=topics&layout=user&mode=' .
                    $this->state->get('list.mode') . '&userid=' . $this->state->get('user') . '&limit=' . $this->state->get('list.limit')
                    // The time of the list (all of it on a profile): the page behind "More" had the default one, the last month.
                    . '&sel=' . $this->state->get('list.time')
            );

            $this->moreUri->setVar('Itemid', KunenaRoute::getItemID($this->moreUri));
        }

        $start = $this->state->get('list.start');
        $limit = $this->state->get('list.limit');

        // Handle &sel=x parameter.
        $time = $this->state->get('list.time');

        if ($time < 0) {
            $time = null;
        } elseif ($time == 0) {
            $time = new Date(KunenaFactory::getSession()->lasttime);
        } else {
            $time = new Date(Factory::getDate()->toUnix() - ($time * 3600));
        }

        $holding = $this->getOptions()->get('topics_deletedtopics');

        $this->user = KunenaUserHelper::get($this->state->get('user'));

        // Get categories for the filter.
        $categoryIds = $this->state->get('list.categories');
        $reverse     = !$this->state->get('list.categories.in');
        $authorise   = 'read';
        $order       = 'last_post_time';

        $finder = new KunenaTopicFinder();
        $finder
            ->filterByMoved(false)
            ->filterByHold([0])
            ->filterByTime($time);

        // The option "Deleted Topics" of the menu item. It gave the text "0,2,3" as one state, which is 0: no deleted topic was shown.
        if ($holding) {
            $finder->filterBySeenDeleted($this->me);
        }

        // What a user favorites, subscribes to and follows is for him (and the moderators): it shows who wrote an anonymous topic, because the
        // author is subscribed to it. The others see the topics where the user wrote.
        $private = $this->user->userid && $this->user->userid != $this->me->userid && !$this->me->isModerator();

        switch ($this->state->get('list.mode')) {
            case 'posted':
                $finder
                    ->filterByUser($this->user, 'posted')
                    ->order('last_post_id', -1, 'ut');
                break;

            case 'started':
                $finder->filterByUser($this->user, 'owner');
                break;

            case 'favorites':
                if ($private) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), $this->me->exists() ? 403 : 401);
                }

                $finder->filterByUser($this->user, 'favorited');
                break;

            case 'following':
                // The topics which the users whom the user follows started: the list shows whom he follows.
                if ($private) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), $this->me->exists() ? 403 : 401);
                }

                $finder->filterByAuthors(KunenaUserFollow::getFollowing((int) $this->user->userid));
                break;

            case 'subscriptions':
                if ($private) {
                    throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), $this->me->exists() ? 403 : 401);
                }

                $finder->filterByUser($this->user, 'subscribed');
                break;

            case 'plugin':
                $pluginmode = $this->state->get('list.modetype');

                $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
                $dispatcher->dispatch('onKunenaGetUserTopics', new KunenaGetUserTopicsEvent('onKunenaGetUserTopics', [$pluginmode, &$finder, &$order, &$categoryIds, $this]));
                break;

            default:
                $finder
                    ->filterByUser($this->user, $private ? 'posted' : 'involved')
                    ->order('favorite', -1, 'ut');
                break;
        }

        // Filters of the filter bar.
        $this->applyFilters($finder);

        $Itemid = Factory::getApplication()->getInput()->getCmd('Itemid');
        $view   = $this->input->getCmd('view');
        $layout = $this->input->getCmd('layout');
        $format = $this->input->getCmd('format');

        // The list as a page only: each list in the tabs of a profile sent the visitor to its own address, from one tab to the next without
        // an end.
        if (!$this->embedded && !$Itemid && $format != 'feed' && $this->config->sefRedirect) {
            try {
                if ($this->config->profileId) {
                    $itemid = $this->config->profileId;
                } else {
                    $menu = $this->app->getMenu();

                    if ($view == 'user' && $layout == 'default') {
                        $getid = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=user"));
                    } elseif ($view == 'topics' && $layout == 'user') {
                        $getid = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=topics&layout=user&mode={$this->state->get('list.mode')}"));
                    } else {
                        $getid = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=user&mode={$this->state->get('list.mode')}"));
                    }

                    $itemid = $getid?->id;
                }

                if (!$itemid) {
                    $itemid = KunenaRoute::fixMissingItemID();
                }

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'user',
                    'Itemid' => $itemid,
                ];

                if ($view == 'user' && $layout == 'default') {
                    // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                    // redirect, it went to the same address again, until the browser gave up.
                    if (!empty($params['Itemid'])) {
                        $this->redirectToMenuItem($params);
                    }
                } elseif ($view == 'topics' && $layout == 'user') {
                    $params['view']   = 'topics';
                    $params['layout'] = 'user';
                    $params['mode']   = $this->state->get('list.mode');

                    // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                    // redirect, it went to the same address again, until the browser gave up.
                    if (!empty($params['Itemid'])) {
                        $this->redirectToMenuItem($params);
                    }
                }
                $params['mode'] = $this->state->get('list.mode');

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage());
            }
        }

        if (\is_array($categoryIds) && \count($categoryIds) > 0) {
            $categories = KunenaCategoryHelper::getCategories($categoryIds, $reverse, $authorise);
            $finder->filterByCategories($categories);
        }

        // Only the topics which the visitor may read are counted: without a category list (the default) the count had the topics of
        // the categories he may not read (staff categories), which the list then left out.
        $finder->filterByUserAccess($this->me);

        $this->pagination = new KunenaPagination($finder->count(), $start, $limit);
        $this->keepFilters();

        if ($this->moreUri) {
            $this->pagination->setUri($this->moreUri);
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

        switch ($this->state->get('list.mode')) {
            case 'posted':
                $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_USERS_MODE_POSTED');
                $canonicalUrl     = KunenaRoute::_('index.php?option=com_kunena&view=topics&layout=user&mode=posted');
                break;
            case 'started':
                $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_USERS_MODE_STARTED');
                $canonicalUrl     = KunenaRoute::_('index.php?option=com_kunena&view=topics&layout=user&mode=started');
                break;
            case 'following':
                $this->headerText = Text::_('COM_KUNENA_FOLLOWING_LATEST');
                $canonicalUrl     = KunenaRoute::_('index.php?option=com_kunena&view=topics&layout=user&mode=following');
                break;
            case 'favorites':
                $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_USERS_MODE_FAVORITES');
                $canonicalUrl     = KunenaRoute::_('index.php?option=com_kunena&view=topics&layout=user&mode=favorites');
                $actions          = ['unfavorite'];
                break;
            case 'subscriptions':
                $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_USERS_MODE_SUBSCRIPTIONS');
                $canonicalUrl     = KunenaRoute::_('index.php?option=com_kunena&view=topics&layout=user&mode=subscriptions');
                $actions          = ['unsubscribe'];
                break;
            case 'plugin':
                $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_USERS_MODE_PLUGIN_' . strtoupper($this->state->get('list.modetype')));
                $canonicalUrl     = KunenaRoute::_('index.php?option=com_kunena&view=topics&layout=user&mode=plugin');
                break;
            default:
                $this->headerText = Text::_('COM_KUNENA_VIEW_TOPICS_USERS_MODE_DEFAULT');
                $canonicalUrl     = KunenaRoute::_('index.php?option=com_kunena&view=topics&layout=user&mode=default');
        }

        $doc = $this->app->getDocument();

        if (!$start) {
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
        }

        $this->page = $this->pagination->pagesCurrent;

        $pagdata = $this->pagination->getData();

        if ($pagdata->previous->link) {
            $pagdata->previous->link = str_replace('?limitstart=0', '', $pagdata->previous->link);
            $doc->addHeadLink($pagdata->previous->link, 'prev');
        }

        if ($pagdata->next->link) {
            $doc->addHeadLink($pagdata->next->link, 'next');
        }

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

        $this->actions = $this->getTopicActions($this->topics, $actions);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument()
    {
        $this->setMetaData('og:url', KunenaSocialMeta::pageUrl(), 'property');

        if (is_file(JPATH_SITE . '/' . $this->config->emailHeader)) {
            $image = Uri::base() . $this->config->emailHeader;
            if (!empty($image)) {
                $this->setMetaData('og:image', $image, 'property');
            }
        }

        $image      = null;
        $page       = $this->pagination->pagesCurrent;
        $total      = $this->pagination->pagesTotal;
        $headerText = $this->headerText . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');

        $robots    = $this->app->get('robots');
        $menu_item = $this->app->getMenu()->getActive();

        $this->setMetaData('og:url', KunenaSocialMeta::pageUrl(), 'property');

        if (is_file(JPATH_SITE . '/' . $this->config->emailHeader)) {
            $image = Uri::base() . $this->config->emailHeader;
            if (!empty($image)) {
                $this->setMetaData('og:image', $image, 'property');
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
                $title = $this->headerText;
                $this->setTitle($headerText);
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description') . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
                $this->setDescription($description);
            } else {
                $description = Text::_('COM_KUNENA_ALL_DISCUSSIONS') . ': ' . $this->config->boardTitle . ($total > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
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
    }
}
