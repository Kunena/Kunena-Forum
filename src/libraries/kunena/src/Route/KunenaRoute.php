<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Route
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Route;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Cache\CacheController;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\User\KunenaUser;
use RuntimeException;
use Throwable;

KunenaRoute::initialize();

/**
 * Class KunenaRoute
 *
 * @since   Kunena 6.0
 */
abstract class KunenaRoute
{
    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public static array $views = [
        'attachment'   => ['layout' => 'default', 'thumb' => 0, 'download' => 0],
        'announcement' => ['layout' => 'default'],
        'category'     => ['layout' => 'default', 'catid' => '0'],
        'common'       => ['layout' => 'default'],
        'credits'      => ['layout' => 'default'],
        'home'         => [],
        'inbox'        => ['layout' => 'default'],
        'misc'         => ['layout' => 'default'],
        'search'       => ['layout' => 'default'],
        'statistics'   => ['layout' => 'default'],
        'topic'        => ['layout' => 'default'],
        'topics'       => ['layout' => 'default'],
        'user'         => ['layout' => 'default', 'userid' => '0'],
    ];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public static array $layouts = ['create' => 1, 'default' => 1, 'edit' => 1, 'manage' => 1, 'moderate' => 1, 'user' => 1];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public static array $sefviews = ['' => 1, 'home' => 1, 'category' => 1, 'topic' => 1];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public static array $parsevars = ['do' => 1, 'task' => 1, 'mode' => 1, 'catid' => 1, 'id' => 1, 'mesid' => 1, 'userid' => 1, 'page' => 1, 'sel' => 1];

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public static mixed $time = 0;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static mixed $adminApp = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static mixed $config = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static mixed $menus = false;

    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public static mixed $menu = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static mixed $default = false;

    /**
     * @var     mixed
     * @since   Kunena 6.0
     */
    public static mixed $active = null;

    /**
     * @var     MenuItem|false|null
     * @since   Kunena 6.0
     */
    public static mixed $home = false;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static mixed $search = false;

    /**
     * @var     Uri|null  The address of the current page, null before the router read it.
     * @since   Kunena 6.0
     */
    public static mixed $current = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static bool $childlist = false;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public static array $subtree = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public static mixed $parent = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public static array $uris = [];

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public static mixed $urisSave = false;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static array $filtered = [];

    /**
     * The rows of the aliases which were read for the segments of the address (preloadAliases), and the segments, in lower
     * case, which they answer.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected static array $aliasRows = [];

    /**
     * @var     array
     * @since   Kunena 8.0
     */
    protected static array $aliasesRead = [];

    /**
     * Read the aliases of all the segments of an address with one query: the router asks for them one segment after the other
     * (resolveAlias), each of them would read its own.
     *
     * @param   string[]  $aliases  The segments.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    public static function preloadAliases(array $aliases): void
    {
        $wanted = [];

        foreach ($aliases as $alias) {
            $alias = trim((string) $alias);
            $key   = StringHelper::strtolower($alias);

            if ($alias !== '' && !isset(self::$aliasesRead[$key])) {
                $wanted[$key] = $alias;
            }
        }

        if (!$wanted) {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $likes = array_map(static fn ($alias) => $db->quoteName('alias') . ' LIKE ' . $db->quote($alias . '%'), array_values($wanted));
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__kunena_aliases'))
            ->where('(' . implode(' OR ', $likes) . ')');
        $db->setQuery($query);

        try {
            $rows = (array) $db->loadObjectList();
        } catch (RuntimeException) {
            // The segments are read one by one, as before.
            return;
        }

        foreach ($rows as $row) {
            self::$aliasRows[] = $row;
        }

        foreach (array_keys($wanted) as $key) {
            self::$aliasesRead[$key] = true;
        }
    }

    /**
     * @param   string|Uri|null  $uri    uri
     * @param   bool  $xhtml  xhtml
     * @param   int   $ssl    ssl
     *
     * @return  boolean|string
     *
     * With $xhtml (the default) the address is escaped for HTML by Route::link() of Joomla (htmlspecialchars, ENT_COMPAT: not the
     * single quotes).
     * @psalm-taint-escape ($xhtml is true ? 'html' : null)
     * Every call is its own flow (an address of the request in one call is not in the addresses of the other calls):
     * @psalm-taint-specialize
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function _($uri = null, $xhtml = true, $ssl = 0)
    {
        if (self::$adminApp) {
            if ($uri instanceof Uri) {
                $uri = $uri->toString();
            }

            if (substr($uri, 0, 14) == 'administrator/') {
                // Use default routing in administration
                return Route::_(substr($uri, 14), $xhtml, $ssl);
            }

            return Uri::root(true) . "/{$uri}";
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        $key = (self::$home ? self::$home->id : 0) . '-' . (int) $xhtml . (int) $ssl . ($uri instanceof Uri ? $uri->toString() : (string) $uri);

        if (!$uri || (\is_string($uri) && $uri[0] == '&')) {
            $key = 'a' . (self::$active ? self::$active->id : '') . '-' . $key;
        }

        if (isset(self::$uris[$key])) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return self::$uris[$key];
        }

        $uri = self::prepare($uri);

        if (!$uri) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return false;
        }

        if (!$uri->getVar('Itemid')) {
            self::setItemID($uri);
        }

        $fragment = $uri->getFragment();
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '(t)') : null;
        self::$uris[$key] = Route::_('index.php?' . $uri->getQuery(), $xhtml, $ssl) . ($fragment ? '#' . $fragment : '');
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '(t)') : null;
        self::$urisSave = true;
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return self::$uris[$key];
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected static function build(): void
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        if (self::$search === false) {
            $language     = strtolower(Factory::getApplication()->getDocument()->getLanguage());
            self::$search = false;

            if (self::$search === false) {
                self::$search         = [];
                self::$search['home'] = [];

                foreach (self::$menu as $item) {
                    // Skip menu items that aren't pointing to Kunena or are using wrong language.
                    if (
                        ($item->component != 'com_kunena' && $item->type != 'alias')
                        || ($item->language != '*' && strtolower($item->language) != $language)
                    ) {
                        continue;
                    }

                    // Follow links.
                    if ($item->type == 'alias') {
                        if (empty($item->query['Itemid']) || empty(self::$menu[$item->query['Itemid']])) {
                            continue;
                        }

                        $item = self::$menu[$item->query['Itemid']];

                        if ($item->component != 'com_kunena' || ($item->language != '*' && strtolower($item->language) != $language)) {
                            continue;
                        }
                    }

                    // Ignore legacy menu items without view in it.
                    if (!isset($item->query['view'])) {
                        continue;
                    }

                    // Save Kunena menu items so that we can make fast searches
                    $home                                                                 = self::getHome($item);
                    self::$search[$item->query['view']][$home ? $home->id : 0][$item->id] = $item->id;
                }
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
    }

    /**
     * @param   mixed  $item  item
     * @param   Uri    $uri   uri
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    protected static function check($item, Uri $uri): int
    {
        $hits = 0;

        foreach ($item->query as $var => $value) {
            if ($value != $uri->getVar($var)) {
                return 0;
            }

            $hits++;
        }

        return $hits;
    }

    /**
     * @param   mixed  $item  item
     * @param   Uri    $uri   url
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    protected static function checkCategory($item, Uri $uri)
    {
        static $cache = [];
        $catid        = (int) $uri->getVar('catid');

        if (!$catid) {
            return self::check($item, $uri);
        }

        // The item covers its category and the subcategories: every variable of the item but the category must match. With the
        // category too (check()), an item of a category was never the item of its subcategories, and their pages got the menu
        // item of the home page.
        foreach ($item->query as $var => $value) {
            if ($var !== 'catid' && $value != $uri->getVar($var)) {
                return 0;
            }
        }

        if (!isset($cache[$item->id])) {
            $cache[$item->id] = [];

            if (!empty($item->query['catid'])) {
                $cache[$item->id]                        = KunenaCategoryHelper::getChildren($item->query['catid']);
                $cache[$item->id][$item->query['catid']] = KunenaCategoryHelper::get($item->query['catid']);
            }
        }

        // The item of the category itself is the best one, the item of a parent category comes before the home page (1).
        if (!empty($item->query['catid']) && (int) $item->query['catid'] === $catid) {
            return 8;
        }

        return isset($cache[$item->id][$catid]) ? 4 : 0;
    }

    /**
     * The categories which a menu item Forum Home names ("Categories of this forum"), without their subcategories.
     *
     * @param   mixed  $item  The menu item.
     *
     * @return  int[]  Empty for all categories, and for another item.
     *
     * @since   Kunena 8.0
     */
    private static function getHomeCategories($item): array
    {
        if (($item->query['view'] ?? '') !== 'home') {
            return [];
        }

        $catids = $item->getParams()->get('catids', []);

        return array_values(array_filter(array_map('intval', \is_array($catids) ? $catids : explode(',', (string) $catids))));
    }

    /**
     * @param   mixed    $item   item
     * @param   integer  $catid  catid
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    protected static function checkHome($item, int $catid): int
    {
        static $cache = [];

        if (!$catid) {
            return 1;
        }

        if (!isset($cache[$item->id])) {
            $catids = self::getHomeCategories($item);

            // The categories of this forum and their subcategories (the option says so): without them a subcategory had the menu item of
            // another forum, or none, and its links led out of this forum.
            $cache[$item->id] = $catids ? KunenaCategoryHelper::getCategoriesWithChildren($catids) : [];
        }

        return \intval(empty($cache[$item->id]) || isset($cache[$item->id][$catid]));
    }

    /**
     * @param   mixed  $item  item
     * @param   Uri    $uri   uri
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    protected static function checkItem($item, Uri $uri)
    {
        $authorise = self::$menus->authorise($item->id);

        if (!$authorise) {
            return 0;
        }

        $catid = (int) $uri->getVar('catid');

        if (!empty($item->query['view'])) {
            switch ($item->query['view']) {
                case 'home':
                    $matchcount = self::checkHome($item, $catid);
                    break;
                case 'category':
                case 'topic':
                    $matchcount = self::checkCategory($item, $uri);
                    break;
                default:
                    // The menu item "Profile" (or "My Topics") without a user is the page of the visitor himself, mostly for registered users only: the address
                    // of the profile of a member went under it, and a guest who got that link came to the login page.
                    if (empty($item->query['userid']) && (int) $uri->getVar('userid')) {
                        return 0;
                    }

                    $matchcount = self::check($item, $uri);
            }

            return $matchcount;
        }

        return 1;
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public static function cleanup(): void
    {
        self::$filtered = [];
        self::$uris     = [];
    }

    /**
     * @param   bool  $object  object
     *
     * @return  boolean|Uri|null|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function current($object = false)
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
        $uri = self::prepare();

        if (!$uri) {
            return false;
        }

        if ($object) {
            return $uri;
        }

        $result = $uri->getQuery();
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $result;
    }

    /**
     * The menu item which the configuration has for a page ("Index ID", "Search ID"...), when the page can have it. The setting takes one item: on
     * the pages of another language it gave an address which does not exist there (404), as did an item which is deleted.
     *
     * @param   mixed  $id  The value of the setting.
     *
     * @return  integer  0 without such a menu item: it is looked for as without the setting.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function getItemidOfSetting(mixed $id): int
    {
        $app  = Factory::getApplication();
        $item = (int) $id > 0 ? $app->getMenu()->getItem((int) $id) : null;

        if (!$item) {
            return 0;
        }

        return Multilanguage::isEnabled() && !\in_array($item->language, ['*', $app->getLanguage()->getTag()], true) ? 0 : (int) $item->id;
    }

    /**
     * Fix itemid when there is no item id.
     *
     * @return  integer
     *
     * @since   Kunena 5.1
     * @throws  Exception
     */
    public static function fixMissingItemID(): int
    {
        $component = ComponentHelper::getComponent('com_kunena');
        $app       = KunenaFactory::getApplication();
        $items     = $app->getMenu('site')->getItems('component_id', $component->id);

        if (!$items) {
            return 0;
        }

        // The forum itself carries every page: "New Topic" or "User List" before it in the menu gave its own page instead of the topic or the profile of the
        // address. The administrator and the scheduler get the menu items of every access level: one for everybody comes first there.
        $homes  = array_values(array_filter($items, static fn ($item): bool => ($item->query['view'] ?? '') === 'home'));
        $public = $app->isClient('site') ? $homes : array_values(array_filter($homes, static fn ($item): bool => \in_array((int) $item->access, Access::getAuthorisedViewLevels(0), true)));

        return (int) ($public[0] ?? $homes[0] ?? $items[0])->id;
    }

    /**
     * @return  CacheController
     *
     * @since   Kunena 6.0
     */
    protected static function getCache(): CacheController
    {
        $options = ['defaultgroup' => 'mod_menu'];
        $cache   = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', $options);

        return $cache;
    }

    /**
     * @param   KunenaCategory  $category  category
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function getCategoryItemid(KunenaCategory $category)
    {
        return self::getItemID("index.php?option=com_kunena&view=category&catid={$category->id}");
    }

    /**
     * @param   KunenaCategory  $category  category
     * @param   bool            $xhtml     xhtml
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function getCategoryUrl(KunenaCategory $category, bool $xhtml = true)
    {
        return self::_("index.php?option=com_kunena&view=category&catid={$category->id}", $xhtml);
    }

    /**
     * @param   mixed  $item  item
     *
     * @return  null
     *
     * @since   Kunena 6.0
     */
    public static function getHome($item)
    {
        if (!$item) {
            return false;
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
        $id = $item->id;

        if (!isset(self::$parent[$id])) {
            if ($item->component == 'com_kunena' && isset($item->query['view']) && $item->query['view'] == 'home') {
                self::$parent[$id] = $item;
            } else {
                $parentid          = $item->parent_id;
                $parent            = isset(self::$menu[$parentid]) ? self::$menu[$parentid] : null;
                self::$parent[$id] = self::getHome($parent);
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return self::$parent[$id];
    }

    /**
     * @param   Uri|string|null  $uri  uri
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function getItemID($uri = null)
    {
        if (self::$adminApp) {
            // There are no itemids in administration
            return 0;
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
        $uri = self::prepare($uri);

        if (!$uri) {
            return false;
        }

        if (!$uri->getVar('Itemid')) {
            self::setItemID($uri);
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $uri->getVar('Itemid');
    }

    /**
     * @return  MenuItem|false|null
     *
     * @since   Kunena 6.0
     */
    public static function getMenu()
    {
        return self::$home;
    }

    /**
     * @param   KunenaMessage        $message   message
     * @param   bool                 $xhtml     xhtml
     * @param   ?KunenaTopic         $topic     topic
     * @param   ?KunenaCategory      $category  category
     *
     * @return  string   The address of the message (the page of the topic with its anchor).
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function getMessageUrl(KunenaMessage $message, $xhtml = true, ?KunenaTopic $topic = null, ?KunenaCategory $category = null)
    {
        if (!$category) {
            $category = $message->getCategory();
        }

        if (!$topic) {
            $topic = $message->getTopic();
        }

        // The address of the message itself: the page of the topic where it is and its anchor (it was the first page of the topic).
        return $topic->getUrl($category, $xhtml, $message);
    }

    /**
     * The address of the first page of a list, without its period ("sel" in the query or, as the router makes it, in the path): the
     * address of the form in which another period is chosen. The chosen one is kept in the session, and the period of the address came
     * back on the next page and with each refresh of the list.
     *
     * @param   string  $address  The address of the list.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function firstPageOfList(string $address): string
    {
        $uri = new Uri($address);
        $uri->delVar('start');
        $uri->delVar('limitstart');
        $uri->delVar('sel');
        $path = (string) $uri->getPath();
        $uri->setPath(preg_replace('~/sel--?\d+(?=/|$|\.\w+$)~', '', $path) ?? $path);

        return $uri->toString();
    }

    /**
     * Is the address one of the site? Like Uri::isInternal(), but an address which Joomla can not read (///evil.com) is no address
     * of the site: Uri::isInternal() threw an exception for it, and the request ended on an error page.
     *
     * @param   string  $url  The address.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isInternal(string $url): bool
    {
        try {
            return Uri::isInternal($url);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Get the referrer page.
     *
     * If there's no referrer or it's external, Kunena will return default page.
     * Also referrers back to tasks are removed.
     *
     * @param   string  $default  Default page to return into.
     * @param   string  $anchor   Anchor (location in the page).
     *
     * @return  string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function getReferrer($default = null, $anchor = null): string
    {
        $app = Factory::getApplication();

        $referrer = $app->getInput()->server->getString('HTTP_REFERER');

        if ($referrer) {
            $uri = new Uri($referrer);

            // Make sure we do not return into a task -- or if task is SEF encoded, make sure it fails.
            $uri->delVar('task');
            $uri->delVar(Session::getFormToken());

            // Check that referrer was from the same domain and came from the Joomla frontend or backend.
            $base = $uri->toString(['scheme', 'host', 'port', 'path']);
            $host = $uri->toString(['scheme', 'host', 'port']);

            // Referrer should always have host set and it should come from the same base address.
            if (empty($host) || stripos($base, Uri::base()) !== 0) {
                $uri = null;
            }
        }

        if (!isset($uri)) {
            if ($default == null) {
                $default = $app->isClient('site') ? 'index.php?option=com_kunena' : 'administrator/index.php?option=com_kunena';
            }

            $default = self::_($default);
            $uri     = new Uri($default);
        }

        if ($anchor) {
            $uri->setFragment($anchor);
        }

        return $uri->toString(['path', 'query', 'fragment']);
    }

    /**
     * @param   KunenaTopic           $topic     topic
     * @param   bool                  $xhtml     xhtml
     * @param   ?KunenaMessage|string $action    actions
     * @param   ?KunenaCategory       $category  category
     * @param   int                   $Itemid    itemid
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function getTopicUrl(KunenaTopic $topic, bool $xhtml = true, $action = null, ?KunenaCategory $category = null, $Itemid = 0)
    {
        if (!$category) {
            $category = $topic->getCategory();
        }

        return self::_($topic->getUri($category, $action, $Itemid), $xhtml);
    }

    /**
     * @param   KunenaUser  $user   user
     * @param   bool        $xhtml  xhtml
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function getUserUrl(KunenaUser $user, $xhtml = true)
    {
        return self::_("index.php?option=com_kunena&view=user&userid={$user->userid}", $xhtml);
    }

    /**
     * The scheme, the host and the port of the site, for the links of an e-mail: the address of the site in the configuration of
     * Joomla (live_site) when it is set, the host of the request otherwise (as Joomla does for its own e-mails). The host of
     * the request is what the visitor sent: on a server which gives every host name to the site, the link in the e-mails to the
     * subscribers pointed where the author of a post chose. A site on such a server sets its address in the configuration.
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function siteHost(): string
    {
        return KunenaSiteHost::of((string) Factory::getApplication()->get('live_site', ''), Uri::getInstance()->toString(['scheme', 'host', 'port']));
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function initialize(): void
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
        self::$config = KunenaFactory::getConfig();

        // The application of the REST API has no menu either: a reply was saved, and then ended with an error, without its topic updated.
        if (Factory::getApplication()->isClient('administrator') || Factory::getApplication()->isClient('cli') || Factory::getApplication()->isClient('api')) {
            self::$adminApp = true;
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return;
        }

        $app   = KunenaFactory::getApplication();
        $input = $app->getInput();

        self::$menus   = $app->getMenu();
        self::$menu    = self::$menus->getMenu();
        self::$default = self::$menus->getDefault();
        $active        = self::$menus->getActive();

        // Get current route.
        self::$current = new Uri('index.php');

        if ($active) {
            $query = array_diff_key($active->query, array_flip(self::inheritedVariables($active->query, $input->get->getArray([]))));

            foreach ($query as $key => $value) {
                self::$current->setVar($key, $value);
            }

            self::$current->setVar('Itemid', (int) $active->id);

            if ($active->type == 'component' && $active->component == 'com_kunena' && isset($active->query['view'])) {
                self::$active = $active;
            }
        }

        // If values are both in GET and POST, they are only stored in POST
        $post = $input->post->getArray([]);

        foreach ($post as $key => $value) {
            if (\in_array($key, ['view', 'layout', 'task']) && \is_string($value) && !preg_match('/[^a-zA-Z0-9_.]/i', $value)) {
                self::$current->setVar($key, $value);
            }
        }

        // Make sure that request URI is not broken
        $get = $input->get->getArray([]);

        foreach ($get as $key => $value) {
            if (preg_match('/[^a-zA-Z]/', $key)) {
                continue;
            }

            if (!\in_array($key, ['query', 'searchuser'])) {
                // The other values may have letters, digits, "_" and spaces only; an array (&catids[]=2&catids[]=5) keeps its
                // values which pass that check, with keys of the same kind (an array was taken whole, whatever it had in it).
                $value = self::cleanCurrentValue($value);

                if ($value === null) {
                    // Illegal value
                    continue;
                }
            }

            self::$current->setVar($key, $value);
        }

        if (self::$current->getVar('start')) {
            self::$current->setVar('limitstart', self::$current->getVar('start'));
            self::$current->delVar('start');
        }

        self::$home = self::getHome(self::$active);

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
    }

    /**
     * A value of the query of the request which may stay in the current address: a string of letters, digits, "_" and spaces, or an
     * array (one level) of such strings with keys of the same kind, without the values which are not.
     *
     * @param   mixed  $value  The value of the request.
     *
     * @return  string|array|null  The value, the array of its good values, or null when nothing of it may stay.
     *
     * @since   Kunena 8.0
     */
    public static function cleanCurrentValue(mixed $value): string|array|null
    {
        $clean = static fn ($item): bool => \is_string($item) && !preg_match('/[^a-zA-Z0-9_ ]/', $item);

        if (!\is_array($value)) {
            return $clean($value) ? $value : null;
        }

        $kept = [];

        foreach ($value as $key => $item) {
            if ($clean((string) $key) && $clean($item)) {
                $kept[$key] = $item;
            }
        }

        return $kept ?: null;
    }

    /**
     * Adds the parameters of the request which choose the part of the page (the page of a list, a message, a search, a filter) to the
     * parameters of a redirect to the address with an Itemid: the redirect is made from a few parameters, and a link to page 2 or to a
     * message must still open that page after it.
     *
     * @param   array  $params  The parameters of the new address.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     * @throws  Exception
     */
    public static function keepQuery(array $params): array
    {
        // All the options of the search: the redirect of a search without an Itemid searched every category, period and state.
        static $names = ['limitstart', 'start', 'limit', 'mesid', 'mode', 'sel', 'search', 'userid', 'layout', 'filter_order', 'filter_order_Dir',
            'usertype', 'query', 'topic_id', 'titleonly', 'searchuser', 'searchdate', 'order', 'sortby', 'catids', 'childforums', 'exactname',
            'beforeafter', 'searchatdate', 'show', 'ids', 'fq', 'fauthor', 'fstatus', 'ftag', 'flang'];

        // The input has the parameters of the query and those which the router read from the path (a message number, for example).
        $input = Factory::getApplication()->getInput();
        $get   = $input->getArray();
        // The words of a search as they were typed, as SearchModel reads them: getArray() takes "<" away, with what stands behind it.
        $query = $input->get('query', '', 'raw');

        if (\is_string($query) && $query !== '') {
            $get['query'] = $query;
        }

        foreach ($names as $name) {
            // The categories as a list (catids[]=3&catids[]=4, as the form sends them): their ids separated by spaces, which the search reads
            // too. They were lost, and the search went through every category.
            if (\in_array($name, ['catids', 'ids'], true) && \is_array($get[$name] ?? null)) {
                $get[$name] = implode(' ', array_map('intval', array_filter($get[$name], 'is_scalar')));
            }

            if (!isset($params[$name]) && isset($get[$name]) && \is_scalar($get[$name]) && $get[$name] !== '') {
                // The signs of an address stay encoded: the router writes the query decoded, and a search of "R&D" was redirected to
                // the one of "R".
                $params[$name] = \is_string($get[$name]) ? strtr($get[$name], ['%' => '%25', '&' => '%26', '#' => '%23', '+' => '%2B', '<' => '%3C', '>' => '%3E']) : $get[$name];
            }
        }

        return $params;
    }

    /**
     * The variables which a request has only from its menu item and which are not of its page. Without friendly addresses Joomla
     * gives all the variables of the menu item in Itemid to the request: view=topic&id=9&Itemid=<index> got layout=list, a page
     * which a topic does not have (a 404), and a category under the index had no topics.
     *
     * @param   array  $menuQuery  The variables of the link of the menu item.
     * @param   array  $get        The variables of the address itself.
     *
     * @return  array  The names.
     *
     * @since   Kunena 8.0
     */
    public static function inheritedVariables(array $menuQuery, array $get): array
    {
        $view = $get['view'] ?? null;

        if (($menuQuery['option'] ?? '') !== 'com_kunena' || !\is_string($view) || $view === '') {
            return [];
        }

        $menuView = (string) ($menuQuery['view'] ?? '');

        // One category is not the page of a menu item of all the categories
        if ($view === $menuView && !($view === 'category' && !empty($get['catid']) && empty($menuQuery['catid']))) {
            return [];
        }

        return array_values(array_diff(array_keys($menuQuery), ['option', 'view', 'Itemid'], array_keys($get)));
    }

    /**
     * @param   Uri   $uri     uri
     * @param   bool  $object  object
     *
     * @return  Uri|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public static function normalize($uri = null, $object = false)
    {
        if (self::$adminApp) {
            // Use default routing in administration
            return $object ? $uri : 'index.php?' . $uri->getQuery();
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        $uri = self::prepare($uri);

        if (!$uri) {
            return false;
        }

        if (!$uri->getVar('Itemid')) {
            self::setItemID($uri);
        }

        $result = $object ? $uri : 'index.php?' . $uri->getQuery();
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $result;
    }

    /**
     * @param   Uri|string|null  $uri  uri
     *
     * @return  boolean|Uri|null
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected static function prepare($uri = null)
    {
        static $current = [];
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        if (!$uri || (\is_string($uri) && $uri[0] == '&')) {
            if (!isset($uri)) {
                $uriTmp = '';
            } else {
                $uriTmp = $uri;
            }

            if (!isset($current[$uriTmp])) {
                $get = Uri::getInstance()->getQuery(true);
                $uri = $current[$uriTmp] = Uri::getInstance('index.php?' . http_build_query($get) . $uri);

                if (Factory::getApplication()->isClient('administrator')) {
                    self::setItemID($uri);
                }

                $uri->delVar('defaultmenu');
                $uri->delVar('language');
            } else {
                $uri = $current[$uriTmp];
            }
        } elseif (is_numeric($uri)) {
            if (!isset(self::$menu[\intval($uri)])) {
                KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

                return false;
            }

            $item = self::$menu[\intval($uri)];
            $uri  = Uri::getInstance("{$item->link}&Itemid={$item->id}");
        } elseif ($uri instanceof Uri) {
            // Nothing to do
        } else {
            $uri = new Uri((string) $uri);
        }

        $option = $uri->getVar('option');
        $Itemid = $uri->getVar('Itemid');

        if (!$option && !$Itemid) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return false;
        } elseif ($option && $option != 'com_kunena') {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return false;
        } elseif ($Itemid && (!isset(self::$menu[$Itemid]) || self::$menu[$Itemid]->component != 'com_kunena')) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

            return false;
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $uri;
    }

    /**
     * @param   string  $alias  alias
     *
     * @return  array
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function resolveAlias(string $alias): array
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        $aliases = [];

        // The aliases of the segments of the address were read together (preloadAliases): only the one which is equal counts.
        if (isset(self::$aliasesRead[StringHelper::strtolower(trim($alias))])) {
            $aliases = self::$aliasRows;
        } else {
            $app   = Factory::getApplication();
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->createQuery();
            $query->select('*')
                ->from($db->quoteName('#__kunena_aliases'))
                ->where($db->quoteName('alias') . ' LIKE ' . $db->quote($alias . '%'));

            $db->setQuery($query);

            try {
                $aliases = (array) $db->loadObjectList();
            } catch (RuntimeException $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        $vars = [];

        foreach ($aliases as $object) {
            if (StringHelper::strtolower($alias) == StringHelper::strtolower($object->alias)) {
                $var         = $object->type != 'legacy' ? $object->type : 'view';
                $vars[$var]  = $object->type != 'layout' ? $object->item : preg_replace('/.*\./', '', $object->item);

                if ($var == 'catid') {
                    $vars['view'] = 'category';
                }

                break;
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $vars;
    }

    /**
     * @param   Uri  $uri  uri
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    protected static function setItemID(Uri $uri): int
    {
        static $candidates = [];
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        $view   = $uri->getVar('view', '');
        $catid  = (int) $uri->getVar('catid');
        $Itemid = (int) $uri->getVar('Itemid');
        $key    = $view . $catid;

        if (!isset($candidates[$key])) {
            if (self::$search === false) {
                self::build();
            }

            $search = [];

            if (self::$home) {
                // Search from the current home menu
                $search[self::$home->id] = 1;

                // Then search from all linked home menus
                if (isset(self::$search['home'][self::$home->id])) {
                    $search += self::$search['home'][self::$home->id];
                }
            }

            // Finally search from other home menus
            $search += self::$search['home'];

            // Find all potential candidates
            $candidates[$key] = [];

            foreach ($search as $id => $dummy) {
                $follow = !empty(self::$menu[$id]) ? self::$menu[$id] : null;

                if ($follow && self::checkHome($follow, $catid)) {
                    $candidates[$key] += !empty(self::$search[$view][$follow->id]) ? self::$search[$view][$follow->id] : [];

                    if ($view == 'topic') {
                        $candidates[$key] += !empty(self::$search['category'][$follow->id]) ? self::$search['category'][$follow->id] : [];
                    }

                    $candidates[$key][$follow->id] = $follow->id;
                }
            }

            // Don't forget lonely candidates
            $candidates[$key] += !empty(self::$search[$view][0]) ? self::$search[$view][0] : [];

            if ($view == 'topic') {
                $candidates[$key] += !empty(self::$search['category'][0]) ? self::$search['category'][0] : [];
            }
        }

        // Check current menu item first
        $bestcount = ($Itemid && isset(self::$menu[$Itemid])) ? self::checkItem(self::$menu[$Itemid], $uri) : 0;
        $bestid    = $bestcount ? $Itemid : 0;

        // Then go through all candidates
        foreach ($candidates[$key] as $id) {
            $item       = self::$menu[$id];
            $matchcount = self::checkItem($item, $uri);

            if ($matchcount > $bestcount) {
                // This is our best candidate this far
                $bestid    = $item->id;
                $bestcount = $matchcount;
            }
        }

        // A link from outside of the forums: the forum which names the category itself comes before one which has it through a parent.
        $catid = (int) $uri->getVar('catid');

        if ($bestid && !self::$home && $catid && self::getHomeCategories(self::$menu[$bestid]) && !\in_array($catid, self::getHomeCategories(self::$menu[$bestid]), true)) {
            foreach ($candidates[$key] as $id) {
                if (\in_array($catid, self::getHomeCategories(self::$menu[$id]), true) && self::checkItem(self::$menu[$id], $uri)) {
                    $bestid = $id;
                    break;
                }
            }
        }

        $uri->setVar('Itemid', $bestid);
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $bestid;
    }

    /**
     * @param   string       $string   string
     * @param   string|null  $default  default
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    public static function stringURLSafe($string, $default = null)
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        if (!isset(self::$filtered[$string])) {
            self::$filtered[$string] = ApplicationHelper::stringURLSafe($string);

            // Remove beginning and trailing "whitespace", fixes #1130 where category alias creation fails on error: Duplicate entry '-'.
            self::$filtered[$string] = trim(self::$filtered[$string], '-_ ');

            if ($default && empty(self::$filtered[$string])) {
                self::$filtered[$string] = $default;
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return self::$filtered[$string];
    }

    /**
     * This method implements Unicode slugs instead of transliteration.
     * It has taken from Joomla 1.7.3 with the difference that urls are not lower case.
     *
     * @param   string  $string  String to process
     *
     * @return  string  Processed string
     *
     * @since   Kunena 6.0
     */
    protected static function stringURLUnicodeSlug(string $string): string
    {
        // Replace double byte whitespaces by single byte (East Asian languages)
        $str = preg_replace('/\xE3\x80\x80/', ' ', $string);

        // Remove any '-' from the string as they will be used as concatenated.
        // Would be great to let the spaces in but only Firefox is friendly with this

        $str = str_replace('-', ' ', $str);

        // Replace forbidden characters by whitespaces
        $str = preg_replace('#[:\#\*"@+=;!><&\.,%()\]\/\'\\\\|\[]#', "\x20", $str);

        // Delete all '?'
        $str = str_replace('?', '', $str);

        // Trim white spaces at beginning and end of alias and make lowercase
        $str = trim($str);

        // Remove any duplicate whitespace and replace whitespaces by hyphens
        $str = preg_replace('#\x20+#', '-', $str);

        return $str;
    }
}
