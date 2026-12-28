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

namespace Kunena\Forum\Site\Controller\Category\Topics;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicTags;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Seo\KunenaSocialMeta;
use Kunena\Forum\Libraries\Seo\KunenaStructuredData;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use Kunena\Forum\Site\Layout\Widget\WidgetModule;
use Kunena\Forum\Site\Model\CategoryModel;
use RuntimeException;

/**
 * Class ComponentKunenaControllerApplicationMiscDisplay
 *
 * @since   Kunena 4.0
 */
class CategoryTopicsDisplay extends KunenaControllerDisplay
{
    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $headerText = null;

    /**
     * @var     KunenaCategory
     * @since   Kunena 6.0
     */
    public mixed $category = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $total = null;

    /**
     * @var     KunenaTopic
     * @since   Kunena 6.0
     */
    public mixed $topics = null;

    /**
     * @var     KunenaPagination
     * @since   Kunena 6.0
     */
    public mixed $pagination = null;

    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $me = null;

    public mixed $topicActions = null;

    public mixed $actionMove = null;

    /**
     * The moderators of the category, which the page names (the layout had them never: nothing gave them to it).
     *
     * @var    array
     * @since  Kunena 8.0
     */
    public mixed $moderators = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'Category/Item';

    /**
     * Prepare category display.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $model = new CategoryModel();

        $this->me = KunenaUserHelper::getMyself();

        $catid      = $this->input->getInt('catid');
        $limitstart = $this->input->getInt('limitstart', 0);
        $limit      = $this->input->getInt('limit', 0);
        $Itemid     = $this->input->getInt('Itemid');
        $format     = $this->input->getCmd('format');

        // A category of another forum of the site goes to that forum.
        KunenaCategoryHelper::redirectToForum((int) $catid, 'index.php?option=com_kunena&view=category&catid=' . (int) $catid);

        if (!$Itemid && $format != 'feed' && $this->config->sefRedirect) {
            try {
                $itemid = KunenaRoute::fixMissingItemID();

                $params = [
                    'option' => 'com_kunena',
                    'view'   => 'category',
                    'catid'  => $catid,
                    'Itemid' => $itemid,
                ];

                // Without a menu item of the forum which the visitor may see (their access, their language) there is no Itemid: no
                // redirect, it went to the same address again, until the browser gave up.
                if (!empty($params['Itemid'])) {
                    $this->redirectToMenuItem($params);
                }
            } catch (Exception $e) {
                throw new RuntimeException('Failed to create controller: ' . $e->getMessage());
            }
        }

        if ($limit < 1 || $limit > 100) {
            $limit = $this->config->threadsPerPage;
        }

        // The newest, the most read or the longest first: a category chooses what its topics are ordered by, not the direction.
        $direction = 'DESC';

        $this->category = KunenaCategoryHelper::get($catid);
        $this->category->tryAuthorise();

        $this->headerText = $this->category->name;

        $topicOrdering = $this->category->topicOrdering;

        $access = KunenaAccess::getInstance();
        $hold   = $access->getAllowedHold($this->me, $catid);
        $moved  = 1;
        $params = [
            'hold'  => $hold,
            'moved' => $moved,
        ];

        // The id last: the topics of the same number of views or posts, of the same subject or of the same second were in an order
        // which the database chose for each page, so a topic was shown on two pages and another one on none.
        switch ($topicOrdering) {
            case 'alpha':
                $params['orderby'] = 'tt.ordering DESC, tt.subject ASC, tt.id ASC';
                break;
            case 'creation':
                $params['orderby'] = 'tt.ordering DESC, tt.first_post_time ' . $direction . ', tt.id ' . $direction;
                break;
            case 'views':
                $params['orderby'] = 'tt.ordering DESC, tt.hits ' . $direction . ', tt.id ' . $direction;
                break;
            case 'posts':
                $params['orderby'] = 'tt.ordering DESC, tt.posts ' . $direction . ', tt.id ' . $direction;
                break;
            case 'lastpost':
            default:
                $params['orderby'] = 'tt.ordering DESC, tt.last_post_time ' . $direction . ', tt.id ' . $direction;
        }

        // On a multilingual site: the topics of the language of the page, or the language chosen in the address (flang).
        $params['language'] = $this->input->getString('flang', '');

        // The topics of the users whom the logged in user ignores are left out, as in the other lists of topics.
        $ignored = KunenaUserIgnore::getIgnored((int) $this->me->userid);

        if ($ignored) {
            $params['where'] = ' AND tt.first_post_userid NOT IN (' . implode(',', array_map('intval', $ignored)) . ')';
        }

        // The list has the topics of the channels of the category too (other categories): the topics which wait for the approval
        // or were deleted are listed only for the categories where the user may see them, not by his rights in this category.
        $holds = [];

        foreach ($this->category->getChannels() as $channel) {
            $holds[] = '(tt.category_id = ' . (int) $channel->id . ' AND tt.hold IN (' . $access->getAllowedHold($this->me, (int) $channel->id) . '))';
        }

        if ($holds) {
            $params['where'] = ($params['where'] ?? '') . ' AND (' . implode(' OR ', $holds) . ')';
        }

        list($this->total, $this->topics) = KunenaTopicHelper::getLatestTopics($catid, $limitstart, $limit, $params);

        // The topics of the page which the pagination shows: it takes the start of a page (start=25 with 20 a page is 20, a start
        // after the last topic is the last page), the list was read from the start of the address, so a topic was on no page and
        // another on two, and the page of the links was not the one of the topics.
        $this->pagination = new KunenaPagination($this->total, $limitstart, $limit);

        // The language which was chosen (en-GB has a character which the current address does not keep).
        if ((string) $params['language'] !== '') {
            $this->pagination->setAdditionalUrlParam('flang', (string) $params['language']);
        }

        if ((int) $this->pagination->limitstart !== $limitstart) {
            list($this->total, $this->topics) = KunenaTopicHelper::getLatestTopics($catid, (int) $this->pagination->limitstart, $limit, $params);
        }

        // The Joomla content plugins of the modules of a list of topics (the system plugin of Kunena chooses the targets): at the top of
        // the page, and between the topics (kunena_topic_<n>).
        WidgetModule::prepareWith('kunena_top', 'topic_list_default');
        WidgetModule::prepareWith('kunena_topic_*', 'topic_list_rows');

        if ($this->total > 0) {
            // Collect user ids for avatar prefetch when integrated.
            $userlist     = [];
            $lastpostlist = [];

            foreach ($this->topics as $topic) {
                $userlist[\intval($topic->first_post_userid)] = \intval($topic->first_post_userid);
                $userlist[\intval($topic->last_post_userid)]  = \intval($topic->last_post_userid);
                $lastpostlist[\intval($topic->last_post_id)]  = \intval($topic->last_post_id);
            }

            // Prefetch all users/avatars to avoid user by user queries during template iterations.
            if (!empty($userlist)) {
                KunenaUserHelper::loadUsers($userlist);
            }

            // Load the last posts with one query: the links of the topics need them to find the page of the last post.
            KunenaMessageHelper::getMessages($lastpostlist);

            KunenaTopicHelper::getUserTopics(array_keys($this->topics));
            KunenaTopicTags::preload(array_keys($this->topics));
            $lastreadlist = KunenaTopicHelper::fetchNewStatus($this->topics);

            // Fetch last / new post positions when user can see unapproved or deleted posts.
            if ($lastreadlist || $this->me->isAdmin() || KunenaAccess::getInstance()->getModeratorStatus()) {
                KunenaMessageHelper::loadLocation($lastpostlist + $lastreadlist);
            }
        }

        // The model uses these topics for the actions: it does not load the list a second time.
        $model->setTopics((int) $this->total, (array) $this->topics);

        if (!$this->config->readOnly) {
            $this->topicActions = $model->getTopicActions();
        }

        $this->actionMove = $model->getActionMove();

        // The moderators of the category, not a banned one, when the settings name them ("Show moderators").
        if ($this->config->listCatShowModerators) {
            $this->moderators = KunenaAccess::withoutBanned($this->category->getModerators(false));
        }

        $this->pagination->setDisplayedPages(5);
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
        $pages = $this->pagination->pagesTotal;
        $image = null;

        $pagesText    = ($pages > 1 && $page > 1 ? " - " . Text::_('COM_KUNENA_PAGES') . " {$page}" : '');
        // A section has no parent: its description began with a dash.
        $parentText   = (string) $this->category->getParent()->name !== '' ? $this->category->getParent()->name . ' - ' : '';
        $categoryText = $this->category->name;
        $categorydesc = $this->category->description;

        $menu_item = $this->app->getMenu()->getActive();
        $doc       = $this->app->getDocument();
        $robots    = $this->app->get('robots');

        // The Open Graph and X card tags: a category which a guest may not read gets its title and its address only (the sites
        // which read the tags of a shared link read them as a guest).
        $social = [
            'type'     => 'website',
            'url'      => KunenaSocialMeta::pageUrl(),
            'title'    => (string) $this->category->name,
            'siteName' => (string) ($this->app->get('sitename') ?: $this->config->boardTitle),
        ];

        if ($this->category->isAuthorised('read', KunenaUserHelper::get(0))) {
            if (is_file(JPATH_SITE . '/' . $this->config->emailHeader)) {
                $image = Uri::base() . $this->config->emailHeader;
            }

            [$width, $height] = KunenaSocialMeta::imageSize((string) $image);

            // The description as text for the social sites: it is stored with its BBCode ("[b]Welcome[/b]" showed in a share).
            $social += [
                'description' => KunenaStructuredData::plainText((string) $this->category->description),
                'image'       => (string) $image,
                'imageWidth'  => $width,
                'imageHeight' => $height,
            ];
        }

        $this->setSocialMetaData($social);

        if ($robots == 'noindex, follow') {
            $this->setMetaData('robots', 'noindex, follow');
        } elseif ($robots == 'index, nofollow') {
            $this->setMetaData('robots', 'index, nofollow');
        } elseif ($robots == 'noindex, nofollow') {
            $this->setMetaData('robots', 'noindex, nofollow');
        } else {
            $this->setMetaData('robots', 'index, follow');
        }

        $pagdata = $this->pagination->getData();

        if ($pagdata->previous->link) {
            $pagdata->previous->link = str_replace('?limitstart=0', '', $pagdata->previous->link);
            $doc->addHeadLink($pagdata->previous->link, 'prev');
        }

        if ($pagdata->next->link) {
            $doc->addHeadLink($pagdata->next->link, 'next');
        }

        // Every page has its canonical, the first one too: its address with ?start=0, a sorting or a tracking parameter is the same page.
        // Without the menu item of the request: the forum chooses the one of its links, else the category was an original of its own under each menu item.
        $canonicalUri = $this->getCanonicalUri(['option', 'view', 'catid'], ($page - 1) * $this->pagination->limit);
        $this->setCanonicalLink($doc, KunenaRoute::_($canonicalUri));

        $this->setDescription(
            static::getMetaDescription(
                $menu_item ? (array) $menu_item->query : [],
                $menu_item ? (string) $menu_item->getParams()->get('menu-meta_description', '') : '',
                (int) $this->category->id,
                !empty($categorydesc) ? (string) KunenaParser::stripBBCode((string) $categorydesc, 0, false) : '',
                "{$parentText}{$categoryText}{$pagesText} - {$this->config->boardTitle}",
                $pagesText
            )
        );

        if ($menu_item) {
            $params        = $menu_item->getParams();
            $params_title  = static::getMenuItemTitle($menu_item, ['view' => 'category', 'layout' => ['', 'default'], 'catid' => (int) $this->category->id]);
            $params_robots = $params->get('robots');

            if (!empty($params_title)) {
                $title = $params_title . $pagesText;
                $this->setTitle($title);
            } else {
                // The name is text, not the format of sprintf(): a name with a "%" (100% Free) gave an error page.
                $title = $categoryText . $pagesText;
                $this->setTitle($title);
            }

            if (!empty($params_robots)) {
                $robots = $params->get('robots');
                $this->setMetaData('robots', $robots);
            }
        }
    }

    /**
     * The meta description of the category page: the description of a menu item for this category, then the description of
     * the category, then the description of the active menu item, then the generated text (issue #7475).
     *
     * @param   array   $menuQuery            The link variables of the active menu item.
     * @param   string  $menuDescription      The meta description of the active menu item.
     * @param   int     $categoryId           The id of the category.
     * @param   string  $categoryDescription  The description of the category as plain text.
     * @param   string  $generatedText        The generated text, which already holds the page number.
     * @param   string  $pagesText            The page number text, added after a description.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected static function getMetaDescription(array $menuQuery, string $menuDescription, int $categoryId, string $categoryDescription, string $generatedText, string $pagesText): string
    {
        $clean = static fn (string $text): string => trim(preg_replace('/[ \t\n\r\f\x0B]+/', ' ', $text));
        $short = static fn (string $text): string => mb_strlen($text) > 140 ? rtrim(mb_substr($text, 0, 140)) . '...' : $text;

        $menuDescription     = $clean($menuDescription);
        // Only what is a tag: the description is plain text, and strip_tags() cut it at a "<" ("We <3 PHP" was "We").
        $categoryDescription = $clean((string) preg_replace('#</?[a-z!][^<>]*>#i', '', $categoryDescription));

        $layout          = $menuQuery['layout'] ?? '';
        $menuForCategory = ($menuQuery['option'] ?? '') === 'com_kunena'
            && ($menuQuery['view'] ?? '') === 'category'
            && ($layout === '' || $layout === 'default')
            && $categoryId > 0
            && (int) ($menuQuery['catid'] ?? 0) === $categoryId;

        if ($menuForCategory && $menuDescription !== '') {
            return $short($menuDescription) . $pagesText;
        }

        if ($categoryDescription !== '') {
            return $short($categoryDescription) . $pagesText;
        }

        if ($menuDescription !== '') {
            return $short($menuDescription) . $pagesText;
        }

        return $short($clean($generatedText));
    }
}
