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

namespace Kunena\Forum\Site\Controller\Category\Index;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\KunenaStatistics;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Layout\Widget\WidgetModule;
use RuntimeException;

/**
 * Class ComponentKunenaControllerApplicationMiscDisplay
 *
 * @since   Kunena 4.0
 */
class CategoryIndexDisplay extends KunenaControllerDisplay
{
    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $sections = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $categories = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $pending = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $more = [];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Category/Index';

    public mixed $ktemplate = null;

    public mixed $templateParams = null;

    public mixed $allowed = null;

    public mixed $categorylist = null;

    /**
     * Prepare category index display.
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function before(): void
    {
        parent::before();

        $this->me             = KunenaUserHelper::getMyself();
        $this->ktemplate      = KunenaFactory::getTemplate();
        $this->templateParams = $this->ktemplate->params;

        // Get sections to display.
        $catid        = $this->input->getInt('catid', 0);
        $view         = $this->input->getInt('view');
        $Itemid       = $this->input->getInt('Itemid');
        $defaultmenu  = $this->input->getInt('defaultmenu');
        $this->layout = $this->input->getInt('layout');

        // The index as a page only: the page of a category has the index of its subcategories in it, and was sent to the index of the forum.
        if ($this->primary && !$Itemid && $this->config->sefRedirect) {
            try {
                $itemid = KunenaRoute::getItemidOfSetting($this->config->indexId);

                if (!$itemid) {
                    $menu = $this->app->getMenu();

                    if ($view == 'home') {
                        $getid = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=home&defaultmenu={$defaultmenu}"));
                    } else {
                        $getid = $menu->getItem(KunenaRoute::getItemID("index.php?option=com_kunena&view=category&layout=list"));
                    }

                    $itemid = $getid?->id;
                }

                if (!$itemid) {
                    $itemid = KunenaRoute::fixMissingItemID();
                }

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'category',
                    'layout' => 'list',
                    'Itemid' => $itemid,
                ];

                if ($view == 'home') {
                    if ($defaultmenu) {
                        $params['view']        = 'home';
                        $params['defaultmenu'] = $defaultmenu;
                    }
                }

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage(), previous: $e);
            }
        }

        $this->allowed = md5(serialize(KunenaAccess::getInstance()->getAllowedCategories()));

        /*
        $options = ['defaultgroup' => 'com_kunena'];
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', $options);

        if ($cache->start("{$this->ktemplate->name}.common.jump.{$allowed}", 'com_kunena.template'))
        {
        return;
        }*/

        // The forum jump: "Forum top" and this category; its other options are loaded when it is used (Kunenaforum::jumplist()).
        $this->categorylist = HTMLHelper::_('kunenaforum.jumplist', (int) $catid, 'class="form-select inputbox fbs" size="1" aria-label="' . Text::_('COM_KUNENA_CATEGORY') . '"');

        if ($catid) {
            $sections = KunenaCategoryHelper::getCategories($catid);
        } else {
            $sections = KunenaCategoryHelper::getChildren();
        }

        $sectionIds = [];

        $this->more[$catid] = 0;

        // Cache parsed Registry objects by raw params string to avoid reparsing identical JSON per category.
        $registryParamsCache = [];

        foreach ($sections as $key => $category) {
            $this->categories[$category->id] = [];
            $this->more[$category->id]       = 0;

            $paramsStr = (string) $category->params;

            if (!isset($registryParamsCache[$paramsStr])) {
                $registry                        = new Registry();
                $registryParamsCache[$paramsStr] = $registry->loadString($paramsStr);
            }

            $params = $registryParamsCache[$paramsStr];

            // Display only categories which are supposed to show up.
            if ($catid || $params->get('display.index.parent', 3) > 0) {
                if ($catid || $params->get('display.index.children', 3) > 1) {
                    $sectionIds[] = $category->id;
                } else {
                    // The categories of the section which are not listed, the ones the user may read: it was 1 whatever their
                    // number ("1 hidden" for ten), and a section without a category got the row instead of "no forums".
                    $this->more[$category->id] = \count(KunenaCategoryHelper::getChildren($category->id));
                }
            } else {
                $this->more[$category->parentid]++;
                unset($sections[$key]);
                continue;
            }
        }

        // Get categories and subcategories.
        if ($sections === []) {
            return;
        }

        $this->sections = $sections;
        $categories     = KunenaCategoryHelper::getChildren($sectionIds);

        if ($categories === []) {
            return;
        }

        $categoryIds = [];
        $topicIds    = [];
        $userIds     = [];
        $postIds     = [];

        foreach ($categories as $key => $category) {
            $this->more[$category->id] = 0;

            $paramsStr = (string) $category->params;

            if (!isset($registryParamsCache[$paramsStr])) {
                $registry                        = new Registry();
                $registryParamsCache[$paramsStr] = $registry->loadString($paramsStr);
            }

            $params = $registryParamsCache[$paramsStr];

            $parent          = $category->getParent();
            $parentParamsStr = $parent ? (string) $parent->params : '';

            if (!isset($registryParamsCache[$parentParamsStr])) {
                $subregistry                              = new Registry();
                $registryParamsCache[$parentParamsStr]    = $subregistry->loadString($parentParamsStr);
            }

            if ($parent) {
                $subparams = $registryParamsCache[$parentParamsStr];

                // Display only categories which are supposed to show up.
                if ($catid || $params->get('display.index.parent', 3) > 1) {
                    if (
                        $catid
                        || ($subparams->get('display.index.children', 3) > 2 && $params->get('display.index.children', 3) > 2)
                    ) {
                        $categoryIds[] = $category->id;
                    } else {
                        $this->more[$category->id]++;
                    }
                } else {
                    $this->more[$category->parentid]++;
                    unset($categories[$key]);
                    continue;
                }
            }

            // Get list of topics.
            $last = $category->getLastCategory();

            if ($last->last_topic_id) {
                $topicIds[$last->last_topic_id] = $last->last_topic_id;
            }

            $this->categories[$category->parentid][] = $category;

            $rssURL = $category->getRSSUrl();

            if (!empty($rssURL)) {
                $category->rssURL = $rssURL;
            }
        }

        $subcategories = KunenaCategoryHelper::getChildren($categoryIds);

        foreach ($subcategories as $category) {
            $paramsStr = (string) $category->params;

            if (!isset($registryParamsCache[$paramsStr])) {
                $registry                        = new Registry();
                $registryParamsCache[$paramsStr] = $registry->loadString($paramsStr);
            }

            $params = $registryParamsCache[$paramsStr];

            // Display only categories which are supposed to show up.
            if ($catid || $params->get('display.index.parent', 3) > 2) {
                $this->categories[$category->parentid][] = $category;
            } else {
                $this->more[$category->parentid]++;
            }
        }

        // Pre-fetch topics (also display unauthorized topics as they are in allowed categories).
        $topics = KunenaTopicHelper::getTopics($topicIds, 'none');

        // Pre-fetch users (and get last post ids for moderators).
        foreach ($topics as $topic) {
            $userIds[$topic->last_post_userid] = $topic->last_post_userid;
            $postIds[$topic->id]               = $topic->last_post_id;
        }

        // The statistics widget of the page links to the latest member: load that user with the authors, not with an own query.
        if ($this->config->showStats) {
            $statistics = KunenaStatistics::getInstance();
            $statistics->loadLastUserId();

            if ($statistics->lastUserId) {
                $userIds[$statistics->lastUserId] = $statistics->lastUserId;
            }
        }

        KunenaUserHelper::loadUsers($userIds);
        KunenaMessageHelper::getMessages($postIds);

        // Pre-fetch user related stuff.
        $this->pending = [];

        if ($this->me->exists() && !$this->me->isBanned()) {
            // Load new topic counts.
            KunenaCategoryHelper::getNewTopics(array_keys($categories + $subcategories));

            // Get categories which are moderated by current user.
            $access   = KunenaAccess::getInstance();
            $moderate = $access->getAdminStatus($this->me) + $access->getModeratorStatus($this->me);

            if (!empty($moderate[0])) {
                // Global moderators.
                $moderate = $categories;
            } else {
                // Category moderators.
                $moderate = array_intersect_key($categories, $moderate);
            }

            if ($moderate !== []) {
                // Get pending messages. Not the scheduled replies, which wait for their time and not for a moderator: the list of the link
                // does not have them (KunenaMessageFinder::filterNotScheduled()). Nor the replies of a topic in the trash: a moderator who does not
                // see the deleted topics got a number with an empty list, which he could not clear.
                $catlist = implode(',', array_keys($moderate));
                $db      = Factory::getContainer()->get('DatabaseDriver');
                $query   = $db->createQuery();
                $query->select('m.catid, COUNT(*) AS count')
                    ->from($db->quoteName('#__kunena_messages', 'm'))
                    ->innerJoin($db->quoteName('#__kunena_topics', 't') . ' ON t.id = m.thread AND t.hold < ' . KunenaForum::DELETED)
                    ->where('m.catid IN (' . $catlist . ') AND m.hold = 1 AND (m.scheduled_time = 0 OR m.scheduled_review <> 0)')
                    ->group('m.catid');
                $db->setQuery($query);

                $pending = [];

                try {
                    $pending = $db->loadAssocList();
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);
                }

                foreach ($pending as $item) {
                    if ($item['count']) {
                        $this->pending[$item['catid']] = $item['count'];
                    }
                }

                if ($this->me->ordering != 0) {
                    $topicOrdering = $this->me->ordering == 1;
                } else {
                    $topicOrdering = $this->config->defaultSort != 'asc';
                }

                // Fix last post position when user can see unapproved or deleted posts.
                if (!$topicOrdering) {
                    KunenaMessageHelper::loadLocation($postIds);
                }
            }
        }

        // The canonical of the index of the forum. The page of a category has the canonical of its topics (CategoryTopicsDisplay):
        // the canonical which was there was replaced by the current route, which was the home of the site on a section.
        $doc = $this->app->getDocument();

        if (!$catid && $doc instanceof HtmlDocument) {
            // Without a menu item of the forum (component/kunena) the current address is the one of the home of the site: the index of the forum
            // named that page as its original.
            $uri = $this->app->getMenu()->getActive()?->component === 'com_kunena'
                ? $this->getCanonicalUri(['option', 'view', 'layout', 'Itemid'], 0)
                : 'index.php?option=com_kunena&view=category&layout=list';

            $this->setCanonicalLink($doc, KunenaRoute::_($uri));
        }

        // The Joomla content plugins of the target index_top (the system plugin of Kunena) run on the modules at the top of the index of the forum (kunena_index_top).
        WidgetModule::prepareWith('kunena_index_top', 'index_top');
        WidgetModule::prepareWith('kunena_index_bottom', 'index_bottom');

        // The positions of the sections: kunena_section_<n> under a section, kunena_section_top_<n> above it.
        WidgetModule::prepareWith('kunena_section_*', 'index_sections');
    }

    /**
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument(): void
    {
        $menu_item = $this->app->getMenu()->getActive();

        $robots = $this->app->get('robots');
        $image  = null;

        if (is_file(JPATH_SITE . '/' . $this->config->emailHeader)) {
            $image = Uri::base() . $this->config->emailHeader;
        }

        // Without a menu item (a link without an Itemid) the page has the title and the description of the index too.
        $title       = Text::_('COM_KUNENA_VIEW_CATEGORIES_DEFAULT');
        $description = Text::sprintf('COM_KUNENA_VIEW_CATEGORIES_META_DESCRIPTION', $this->config->boardTitle);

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
            $registry           = new Registry();
            $params             = $registry->loadString($menu_item->getParams());
            $params_title       = $params->get('page_title');
            $params_description = $params->get('menu-meta_description');
            $params_robots      = $params->get('robots');

            if (!empty($params_title)) {
                $title = $params->get('page_title');
                $this->setTitle($title);
            } else {
                $title = Text::_('COM_KUNENA_VIEW_CATEGORIES_DEFAULT');
                $this->setTitle($title);
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description');
                $this->setDescription($description);
            } else {
                // A sentence of its own, not the title again ("Index - Board title").
                $description = Text::sprintf('COM_KUNENA_VIEW_CATEGORIES_META_DESCRIPTION', $this->config->boardTitle);
                $this->setDescription($description);
            }

            if (!empty($params_robots)) {
                $robots = $params->get('robots');
                $this->setMetaData('robots', $robots);
            }
        }

        [$width, $height] = KunenaSocialMeta::imageSize((string) $image);

        $this->setSocialMetaData([
            'type'        => 'website',
            'url'         => KunenaSocialMeta::pageUrl(),
            'title'       => (string) $title,
            'description' => (string) $description,
            'image'       => (string) $image,
            'imageWidth'  => $width,
            'imageHeight' => $height,
            'siteName'    => (string) ($this->app->get('sitename') ?: $this->config->boardTitle),
        ]);
    }
}
