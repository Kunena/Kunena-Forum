<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Category
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Category;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\UserGroupsHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Language\Transliterate;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tree\KunenaTree;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use RuntimeException;

/**
 * Class CategoryHelper
 *
 * @since   Kunena 6.0
 */
abstract class KunenaCategoryHelper
{
    /**
     * @var     KunenaCategory[]
     * @since   Kunena 6.0
     */
    public static mixed $_instances = null;

    /**
     * @since   Kunena 6.0
     */
    protected static mixed $_tree = null;

    /**
     * @since   Kunena 6.0
     */
    protected static mixed $allowed = null;

    /**
     * The numbers of the topics and posts of each category in the language of the page: null when all the languages count, false before
     * they are read.
     *
     * @since   Kunena 8.0
     */
    protected static array|null|false $languageCounts = false;

    /**
     * The numbers of the topics and posts of each category which the lists of the page show, on a multilingual site.
     *
     * @return  array|null  By category: topics, posts. A category without such a topic is not in it. Null: the numbers of the categories count.
     *
     * @since   Kunena 8.0
     */
    public static function getLanguageCounts(): ?array
    {
        if (self::$languageCounts !== false) {
            return self::$languageCounts;
        }

        $language = KunenaMultilanguage::getListed();

        if ($language === 'all') {
            return self::$languageCounts = null;
        }

        // All the topics of the forum are counted: the numbers are kept until a topic or a post is added or removed, which changes the totals
        // or the last post of the categories (any save of the forum empties them too).
        $totals = md5(json_encode(array_map(static fn ($category): array => [(int) $category->numTopics, (int) $category->numPosts, (int) $category->last_post_id], (array) self::$_instances)));

        try {
            $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                ->createCacheController('output', ['defaultgroup' => KunenaLayoutCache::GROUP, 'caching' => true, 'lifetime' => 15]);
            $kept  = $cache->get('counts.' . $language);

            if (\is_array($kept) && hash_equals($totals, (string) ($kept['totals'] ?? ''))) {
                return self::$languageCounts = $kept['counts'];
            }

            self::$languageCounts = self::countOfLanguage($language);
            $cache->store(['totals' => $totals, 'counts' => self::$languageCounts], 'counts.' . $language);
        } catch (Exception $e) {
            // The totals of all the languages.
            KunenaError::warning($e->getMessage());
            self::$languageCounts = null;
        }

        return self::$languageCounts;
    }

    /**
     * Counts the topics and posts of each category in a language and for all languages, and finds the topic with the newest post of them.
     *
     * @param   string  $language  The language.
     *
     * @return  array  By category: topics, posts, last (the id of the topic), time (of its last post).
     *
     * @since   Kunena 8.0
     */
    public static function countOfLanguage(string $language): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select([$db->quoteName('category_id'), 'COUNT(*) AS ' . $db->quoteName('topics'), 'SUM(' . $db->quoteName('posts') . ') AS ' . $db->quoteName('posts'),
                'MAX(' . $db->quoteName('last_post_time') . ') AS ' . $db->quoteName('time'),
                // The first id of the list (a long list is cut at its end).
                'SUBSTRING_INDEX(GROUP_CONCAT(' . $db->quoteName('id') . ' ORDER BY ' . $db->quoteName('last_post_time') . ' DESC, ' . $db->quoteName('id') . " DESC), ',', 1) AS " . $db->quoteName('last')])
            ->from($db->quoteName('#__kunena_topics'))
            ->where($db->quoteName('hold') . ' = 0')
            ->where($db->quoteName('moved_id') . ' = 0')
            ->whereIn($db->quoteName('language'), [KunenaMultilanguage::ALL, $language], ParameterType::STRING)
            ->group($db->quoteName('category_id'));

        return array_map(
            static fn (array $row): array => array_map(intval(...), array_diff_key($row, ['category_id' => 0])),
            (array) $db->setQuery($query)->loadAssocList('category_id'),
        );
    }

    /**
     * @param   array                 $parents   parents
     * @param   int                   $levels    levels
     * @param   array<string, mixed>  $params    params
     * @param   bool                  $optimize  optimize
     * @param   array                 $authoriseCache  authorise cache, filled by reference
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected static function _getChildren(array $parents, int $levels, array $params, bool $optimize, array &$authoriseCache = []): array
    {
        $list = [];

        foreach ($parents as $parent) {
            if ($parent instanceof KunenaCategory) {
                $parent = $parent->id;
            }

            if (!isset(self::$_tree [$parent])) {
                continue;
            }

            $cats = self::$_tree [$parent];

            if (!$optimize) {
                switch ($params['ordering']) {
                    // The id of the list of the backend (its column and its sort list): it kept the ordering of the categories.
                    case 'id':
                    case 'p.id':
                    case 'catid':
                        if ($params['direction'] > 0) {
                            ksort($cats);
                        } else {
                            krsort($cats);
                        }
                        break;
                    case 'name':
                    case 'p.title':
                        if ($params['direction'] > 0) {
                            uksort($cats, self::compareByNameAsc(...));
                        } else {
                            uksort($cats, self::compareByNameDesc(...));
                        }
                        break;
                    case 'p.published':
                    case 'p.access':
                    case 'p.locked':
                    case 'p.review':
                    case 'p.allowPolls':
                    case 'p.anonymous':
                        // The other columns of the list of the backend: they only turned the ordering around. The categories with
                        // the same value keep their ordering.
                        $field     = $params['ordering'] === 'p.anonymous' ? 'allowAnonymous' : substr($params['ordering'], 2);
                        $direction = $params['direction'] > 0 ? 1 : -1;
                        $position  = array_flip(array_keys($cats));

                        uksort($cats, static function ($a, $b) use ($field, $direction, $position): int {
                            $first  = (int) (self::$_instances[$a]->{$field} ?? 0);
                            $second = (int) (self::$_instances[$b]->{$field} ?? 0);

                            return $first !== $second ? $direction * ($first <=> $second) : $position[$a] <=> $position[$b];
                        });
                        break;
                    case 'ordering':
                    default:
                        if ($params['direction'] < 0) {
                            $cats = array_reverse($cats, true);
                        }
                }
            }

            foreach ($cats as $id => $children) {
                if (!isset(self::$_instances [$id])) {
                    continue;
                }

                if ($id == $params['selected']) {
                    continue;
                }

                $instance = self::$_instances[$id];

                $filtered = isset($params['published']) && $instance->published != $params['published'];

                if (!$optimize) {
                    $filtered |= isset($params['filterTitle']) && (StringHelper::stristr($instance->name, (string) $params['filterTitle']) === false
                            && StringHelper::stristr($instance->alias, (string) $params['filterTitle']) === false);
                    $filtered |= isset($params['filterType']);
                    $filtered |= isset($params['filterAccess']) && !self::matchesAccessFilter($instance, (string) $params['filterAccess'], $params['filterAccessGroupPath'] ?? []);
                    $filtered |= isset($params['filterLocked']) && $instance->locked != (int) $params['filterLocked'];
                    $filtered |= isset($params['filterAllowPolls']) && $instance->allowPolls != (int) $params['filterAllowPolls'];
                    $filtered |= isset($params['filterReview']) && $instance->review != (int) $params['filterReview'];
                    $filtered |= isset($params['filterAnonymous']) && $instance->allowAnonymous != (int) $params['filterAnonymous'];
                }

                if ($filtered && $params['action'] != 'admin') {
                    continue;
                }

                $clist = [];

                if ($levels && !empty($children)) {
                    $clist = self::_getChildren([$id], $levels - 1, $params, $optimize, $authoriseCache);
                }

                $action = $params['action'];

                if (!isset($authoriseCache[$action][$id])) {
                    $authoriseCache[$action][$id] = $action == 'none'
                        || ($action == 'read' && !empty(self::$allowed[$id]))
                        || $instance->isAuthorised($action, null);
                }

                $allowed = $authoriseCache[$action][$id];

                if ($clist === [] && !$allowed) {
                    continue;
                }

                if ($clist !== [] || !$params['search'] || trim((string) $params['search']) === (string) $id || StringHelper::stristr(Transliterate::utf8_latin_to_ascii($instance->name), (string) Transliterate::utf8_latin_to_ascii($params['search'])) || StringHelper::stristr($instance->name, (string) $params['search'])) {
                    if (!$filtered && ($clist === [] || $params['parents'])) {
                        $list [$id] = $instance;
                    }

                    $list += $clist;
                }
            }
        }

        return $list;
    }

    /**
     * @param   array  $instances  instances
     *
     * @since   Kunena 6.0
     */
    protected static function buildTree(array $instances): void
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;
        self::$_tree = [];

        foreach ($instances as $instance) {
            if (!isset(self::$_tree [(int) $instance->id])) {
                self::$_tree [$instance->id] = [];
            }

            self::$_tree [$instance->parentid][$instance->id] = &self::$_tree [(int) $instance->id];
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;
    }

    /**
     * @param   mixed  $a  a
     * @param   mixed  $b  b
     *
     * @since   Kunena 6.0
     */
    public static function compareByNameAsc($a, $b): int
    {
        if (!isset(self::$_instances[$a]) || !isset(self::$_instances[$b])) {
            return 0;
        }

        return StringHelper::strcasecmp(self::$_instances[$a]->name, self::$_instances[$b]->name);
    }

    /**
     * @param   mixed  $a  a
     * @param   mixed  $b  b
     *
     * @since   Kunena 6.0
     */
    public static function compareByNameDesc($a, $b): int
    {
        if (!isset(self::$_instances[$a]) || !isset(self::$_instances[$b])) {
            return 0;
        }

        return StringHelper::strcasecmp(self::$_instances[$b]->name, self::$_instances[$a]->name);
    }

    /**
     * @return  boolean|integer
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function fixAliases()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $rows = 0;
        // Fix wrong category id in aliases
        $query = $db->createQuery();
        $query->update($db->quoteName('#__kunena_aliases', 'ka'))
            ->join('INNER', $db->quoteName('#__kunena_categories', 'kc') . ' ON ' . $db->quoteName('ka.alias') . ' = ' . $db->quoteName('kc.alias'))
            ->set($db->quoteName('ka.item') . ' = ' . $db->quoteName('kc.id'))
            ->where($db->quoteName('ka.type') . ' = ' . $db->quote('catid'));

        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $rows += $db->getAffectedRows();

        // Delete aliases from non-existing categories
        $query = "DELETE a FROM #__kunena_aliases AS a LEFT JOIN #__kunena_categories AS c ON a.item = c.id WHERE a.type='catid' AND c.id IS NULL";

        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $rows += $db->getAffectedRows();

        // Add missing category aliases
        $query = "INSERT IGNORE INTO #__kunena_aliases (alias, type, item) SELECT alias, 'catid' AS type, id AS item FROM #__kunena_categories WHERE alias!=''";

        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $rows += $db->getAffectedRows();

        return $rows;
    }

    /**
     * Returns the global Category object, only creating it if it doesn't already exist.
     * The identifier only chooses the category (an id): the object comes from the database, not from the identifier.
     *
     * @param   KunenaCategory|int|null   $identifier  The category to load - Can be only an integer.
     * @param   bool                      $reload      Reload category from the database.
     *
     * @return  KunenaCategory  The Category object.
     *
     * @since   Kunena 1.6
     *
     * @throws  Exception
     * @psalm-taint-escape input
     */
    public static function get($identifier = null, $reload = false): KunenaCategory
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        if ($identifier instanceof KunenaCategory) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

            return $identifier;
        }

        if (!is_numeric($identifier)) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;
            $category = new KunenaCategory();
            $category->load();

            return $category;
        }

        $id = \intval($identifier);

        if (empty(self::$_instances [$id])) {
            self::$_instances [$id] = new KunenaCategory(['id' => $id]);
            self::$_instances [$id]->load();
        } elseif ($reload) {
            self::$_instances [$id]->load();
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return self::$_instances [$id];
    }

    /**
     * Check in existing categories if the alias is already taken.
     *
     * @param   mixed  $categoryId  category
     * @param   mixed  $alias       alias
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function getAlias($categoryId, $alias): bool
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_categories'))
            ->where($db->quoteName('id') . ' = ' . $db->quote($categoryId))
            ->andWhere($db->quoteName('alias') . ' = ' . $db->quote($alias));
        $db->setQuery($query);

        try {
            $categoryinternalItems = $db->loadAssoc();
        } catch (RuntimeException $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');

            return false;
        }

        return \is_array($categoryinternalItems);
    }

    /**
     * @param   array|boolean|integer  $ids        ids
     * @param   boolean|integer        $reverse    reverse
     * @param   string                 $authorise  authorise
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function getCategories($ids = false, $reverse = false, $authorise = 'read'): array
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        if ($ids === false) {
            if ($authorise == 'none') {
                KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

                return self::$_instances;
            }

            $ids = self::$_instances;
        } elseif (\is_array($ids)) {
            $ids = array_flip($ids);
        } else {
            $ids = [\intval($ids) => 1];
        }

        if (!$reverse) {
            $allowed = $authorise != 'none' ? array_intersect_key($ids, KunenaAccess::getInstance()->getAllowedCategories()) : $ids;
            $list    = array_intersect_key(self::$_instances, $allowed);

            if ($authorise != 'none' && $authorise != 'read') {
                foreach ($list as $category) {
                    if (!$category->isAuthorised($authorise)) {
                        unset($list [$category->id]);
                    }
                }
            }
        } else {
            $allowed = $authorise != 'none' ? array_intersect_key(self::$_instances, KunenaAccess::getInstance()->getAllowedCategories()) : self::$_instances;
            $list    = array_diff_key($allowed, $ids);

            if ($authorise != 'none' && $authorise != 'read') {
                foreach ($list as $category) {
                    if (!$category->isAuthorised($authorise)) {
                        unset($list [$category->id]);
                    }
                }
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return $list;
    }

    /**
     * @param   string      $accesstype  accesstype
     * @param   bool|array  $groupids    groupids
     *
     * @return  KunenaCategory[]
     *
     * @since   Kunena 6.0
     */
    public static function getCategoriesByAccess($accesstype = 'joomla.level', $groupids = false): array
    {
        if (\is_array($groupids)) {
            $groupids = array_unique($groupids);
        } elseif ($groupids !== false) {
            $groupids = [\intval($groupids)];
        }

        $list = [];

        foreach (self::$_instances as $instance) {
            if ($instance->accesstype == $accesstype && ($groupids === false || \in_array($instance->access, $groupids))) {
                $list [$instance->id] = $instance;
            }
        }

        return $list;
    }

    /**
     * The categories and all their subcategories, read without the access check.
     *
     * @param   int[]  $roots  category ids
     *
     * @return  array  id => id
     *
     * @since   Kunena 8.0
     */
    public static function getCategoriesWithChildren(array $roots): array
    {
        $children = [];

        foreach (self::getCategories(false, false, 'none') as $category) {
            $children[(int) $category->parentid][] = (int) $category->id;
        }

        $list = [];
        $todo = $roots;

        while ($todo) {
            $id = array_pop($todo);

            if (!isset($list[$id])) {
                $list[$id] = $id;
                $todo      = array_merge($todo, $children[$id] ?? []);
            }
        }

        return $list;
    }

    /**
     * @param   integer|false  $parent  parent
     *
     * @since   Kunena 6.0
     */
    public static function getCategoryTree($parent = 0): array
    {
        if ($parent === false) {
            return self::$_tree;
        }

        return self::$_tree[$parent] ?? [];
    }

    /**
     * @param   array|boolean|integer  $parents  parents
     * @param   int                    $levels   levels
     * @param   array                  $params   params
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public static function getChildren($parents = 0, $levels = 0, $params = []): array
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        if (!\is_array($parents) && !isset(self::$_tree[$parents])) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

            return [];
        }

        static $defaults = [
            'ordering'  => 'ordering',
            'direction' => 1,
            'search'    => '',
            'action'    => 'read',
            'selected'  => 0,
            'parents'   => true,
        ];

        $parents             = (array) $parents;
        $params              = (array) $params;
        $optimize            = $params === [];
        $params += $defaults;
        $params['published'] = isset($params['published']) ? (int) $params['published'] : (empty($params['unpublished']) ? 1 : null);

        if (isset($params['filterAccess']) && !isset($params['filterAccessGroupPath'])) {
            $params['filterAccessGroupPath'] = self::getAccessFilterGroupPath((string) $params['filterAccess']);
        }

        $authoriseCache = [];
        $list           = self::_getChildren($parents, $levels, $params, $optimize, $authoriseCache);

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return $list;
    }

    /**
     * The categories of the forum which the visitor is in: a menu item of the type Forum Home can have a list of categories, and
     * then the pages below that menu item show only those categories and their subcategories. This allows several forums
     * on one site.
     *
     * @return  array|null  Category ids (id => id), null when the forum is not limited.
     *
     * @since   Kunena 8.0
     */
    public static function getForumScope(): ?array
    {
        static $scope = false;

        if ($scope !== false) {
            return $scope;
        }

        $scope = null;

        try {
            $app = Factory::getApplication();

            if (!$app->isClient('site')) {
                return $scope;
            }

            $menu = $app->getMenu();
            $item = $menu->getActive();
            $seen = 0;

            // Go up to the Forum Home menu item.
            while ($item && $seen++ < 20) {
                if ($item->component == 'com_kunena' && isset($item->query['view']) && $item->query['view'] == 'home') {
                    break;
                }

                $item = $item->parent_id ? $menu->getItem($item->parent_id) : null;
            }

            if (!$item) {
                return $scope;
            }

            $roots = $item->getParams()->get('catids', []);
            $roots = array_filter(array_map(intval(...), \is_array($roots) ? $roots : explode(',', (string) $roots)));

            if ($roots === []) {
                return $scope;
            }

            $scope = self::getCategoriesWithChildren($roots);
        } catch (Exception) {
            $scope = null;
        }

        return $scope;
    }

    /**
     * @param   string|array  $categories  categories
     *
     * @since   Kunena 6.0
     */
    public static function &getIndentation($categories): array
    {
        $tree = new KunenaTree($categories);

        return $tree->getIndentation();
    }

    /**
     * Get subscribed categories ordered by latest post or parameter.
     *
     * @param   mixed  $user        user
     * @param   int    $limitstart  limitstart
     * @param   int    $limit       limit
     * @param   array  $params      params
     *
     * @return  array (total, list)
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public static function getLatestSubscriptions($user, $limitstart = 0, $limit = 0, $params = []): array
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $config = KunenaFactory::getConfig();

        if ($limit < 1) {
            $limit = $config->threadsPerPage;
        }

        $userids = \is_array($user) ? implode(",", $user) : KunenaUserHelper::get($user)->userid;
        $orderby = isset($params['orderby']) ? (string) $params['orderby'] : 'c.last_post_time DESC, c.id DESC';
        // The conditions of the caller start with AND: a condition of their own (where() joins them with AND). Glued after another
        // condition ('... = 1 ' . $where), it was no SQL to PhpStorm.
        $where   = isset($params['where']) ? trim((string) preg_replace('/^\s*AND\b/i', '', (string) $params['where'])) : '';
        $allowed = implode(',', array_keys(KunenaAccess::getInstance()->getAllowedCategories()));

        if (!$userids || !$allowed) {
            return [0, []];
        }

        // Get total count
        $query = $db->createQuery();
        $query->select('COUNT(DISTINCT c.id)')
            ->from($db->quoteName('#__kunena_categories', 'c'))
            ->innerJoin($db->quoteName('#__kunena_user_categories', 'u') . ' ON u.category_id = c.id')
            ->where('u.user_id IN (' . $userids . ')')
            ->where($db->quoteName('u.category_id') . ' IN (' . $allowed . ')')
            ->where($db->quoteName('u.subscribed') . ' = 1');

        if ($where !== '') {
            $query->where($where);
        }

        $db->setQuery($query);

        try {
            $total = (int) $db->loadResult();
        } catch (Exception $e) {
            KunenaError::displayDatabaseError($e);

            return [0, []];
        }

        if (!$total) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

            return [0, []];
        }

        // If out of range, use last page
        if ($limit && $total <= $limitstart) {
            $limitstart = max(0, (int) ceil($total / $limit) - 1) * $limit;
        }

        $query = $db->createQuery();
        $query->select('c.id')
            ->from($db->quoteName('#__kunena_categories', 'c'))
            ->innerJoin($db->quoteName('#__kunena_user_categories', 'u') . ' ON u.category_id = c.id')
            ->where($db->quoteName('u.user_id') . ' IN (' . $userids . ') AND u.category_id IN (' . $allowed . ') AND u.subscribed=1')
            ->group('c.id')
            ->order($orderby);

        if ($where !== '') {
            $query->where($where);
        }

        $query->setLimit($limit, $limitstart);
        $db->setQuery($query);

        try {
            $subscribed = (array) $db->loadColumn();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return [0, []];
        }

        $list = [];

        foreach ($subscribed as $id) {
            $list[$id] = self::$_instances[$id];
        }

        unset($subscribed);

        return [$total, $list];
    }

    /**
     * @param   int|array  $catids  catids
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getNewTopics($catids): void
    {
        $user = KunenaUserHelper::getMyself();

        if (!KunenaFactory::getConfig()->showNew || !$user->exists()) {
            return;
        }

        $session    = KunenaFactory::getSession();
        $categories = self::getCategories($catids);
        $catlist    = [];
        $channelMap = [];

        foreach ($categories as $category) {
            $channels = $category->getChannels();
            $channels += $category->getChildren(-1);

            // Only the categories which the user may read: the subcategories keep a hidden category which has a readable
            // subcategory, and its topics were counted as new for a user who may not read them.
            $channels = array_filter($channels, static fn ($channel) => $channel->isAuthorised('read'));

            $channelMap[$category->id] = $channels;
            $catlist += $channels;
        }

        // No category to count: none of them has new topics (KunenaCategory::getNewCount() would count each one again).
        if ($catlist === []) {
            foreach ($categories as $category) {
                $category->getNewCount(0);
            }

            return;
        }

        $catlist = implode(',', array_keys($catlist));
        $db      = Factory::getContainer()->get('DatabaseDriver');
        $query   = $db->createQuery();

        $query->select([$db->quoteName('t.category_id'), 'COUNT(*) AS new'])
            ->from($db->quoteName('#__kunena_topics', 't'))
            ->leftJoin($db->quoteName('#__kunena_user_categories', 'uc') . ' ON ' . $db->quoteName('uc.category_id') . ' = ' . $db->quoteName('t.category_id') . ' AND ' . $db->quoteName('uc.user_id') . ' = ' . $db->quote($user->userid))
            ->leftJoin($db->quoteName('#__kunena_user_read', 'ur') . ' ON ' . $db->quoteName('ur.topic_id') . ' = ' . $db->quoteName('t.id') . ' AND ' . $db->quoteName('ur.user_id') . ' = ' . $db->quote($user->userid))
            ->where($db->quoteName('t.category_id') . ' IN (' . $catlist . ')')
            ->where($db->quoteName('t.hold') . ' = 0')
            // Not the shadow of a moved topic: opening it opens the moved topic, so the shadow was never read and stayed new.
            ->where($db->quoteName('t.moved_id') . ' = 0')
            ->where($db->quoteName('t.last_post_time') . ' > ' . $db->quote($session->getAllReadTime()))
            ->where('(' . $db->quoteName('uc.allreadtime') . ' IS NULL OR ' . $db->quoteName('t.last_post_time') . ' > ' . $db->quoteName('uc.allreadtime') . ')')
            // New after the time the user read it, as the lists of topics count it (KunenaTopicHelper::fetchNewStatus()). The last
            // message which he read was compared: when that message was deleted, the topic stayed new in the index for ever, while
            // no list showed it as new.
            ->where('(' . $db->quoteName('ur.topic_id') . ' IS NULL OR ' . $db->quoteName('t.last_post_time') . ' > ' . $db->quoteName('ur.time') . ')')
            ->group($db->quoteName('category_id'));

        // In the categories where the users see their own topics only, the topics of the others are never new for the user: the
        // count showed them as new topics which no list gave him.
        $own = self::getOwnTopicsOnlyWhere($user, $db->quoteName('t.category_id'), $db->quoteName('t.first_post_userid'));

        if ($own) {
            $query->where($own);
        }

        // Nor the topics of the users whom he ignores, which the lists of topics leave out: the count showed them as new, and only
        // "mark all read" made it go.
        $ignored = array_filter(array_map(intval(...), KunenaUserIgnore::getIgnored((int) $user->userid)));

        if ($ignored !== []) {
            $query->where($db->quoteName('t.first_post_userid') . ' NOT IN (' . implode(',', $ignored) . ')');
        }

        // On a multilingual site, the topics of the language of the page and of all languages, which the lists of topics show: a
        // topic of another language was new in the index, and no list of the page gave it.
        if (KunenaMultilanguage::isEnabled()) {
            $query->where($db->quoteName('t.language') . ' IN (' . $db->quote('*') . ', ' . $db->quote(KunenaMultilanguage::getCurrent()) . ')');
        }

        $db->setQuery($query);

        try {
            $newlist = (array) $db->loadObjectList('category_id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return;
        }

        // No new topic: each category gets 0 below.
        $new = [];

        foreach ($newlist as $id => $item) {
            $new[$id] = (int) $item->new;
        }

        foreach ($categories as $category) {
            $channels = $channelMap[$category->id] ?? [];
            $category->getNewCount(array_sum(array_intersect_key($new, $channels)));
        }
    }

    /**
     * @param   int    $levels  levels
     * @param   array  $params  params
     *
     * @return  KunenaCategory[]
     *
     * @since   Kunena 6.0
     */
    public static function getOrphaned($levels = 0, $params = []): array
    {
        $list = [];

        // Look up the user group of the access filter once, not for every orphaned parent.
        if (isset($params['filterAccess'])) {
            $params['filterAccessGroupPath'] = self::getAccessFilterGroupPath((string) $params['filterAccess']);
        }

        foreach (self::getCategoryTree(false) as $catid => $children) {
            if ($catid && !self::get($catid)->exists()) {
                foreach (self::getChildren($catid, $levels, $params) as $category) {
                    if ($category->parentid == $catid) {
                        $category->name = Text::_('COM_KUNENA_CATEGORY_ORPHAN') . ' : ' . $category->name;
                    }

                    $list[$category->id] = $category;
                }
            }
        }

        return $list;
    }

    /**
     * Check whether a category matches the access filter of the backend category manager.
     *
     * The filter is `joomla.level.<id>` (an access level; a bare id means the same) or `joomla.group.<id>` (a user group,
     * matched by the primary or the secondary group of the category as KunenaAccessJoomla::authoriseCategories() does).
     * Any other value and any other access type match nothing.
     *
     * @param   KunenaCategory  $category   The category.
     * @param   string          $filter     The filter value.
     * @param   int[]           $groupPath  The ids from the root user group down to the group of the filter, empty when none.
     *
     * @since   Kunena 8.0
     */
    public static function matchesAccessFilter(KunenaCategory $category, string $filter, array $groupPath): bool
    {
        if (ctype_digit($filter)) {
            $filter = 'joomla.level.' . $filter;
        }

        if (!preg_match('/^(joomla\.level|joomla\.group)\.(\d+)$/', $filter, $matches) || $category->accesstype !== $matches[1]) {
            return false;
        }

        $id = (int) $matches[2];

        if ($matches[1] === 'joomla.level') {
            return (int) $category->access === $id;
        }

        $groupPath = array_map(intval(...), $groupPath);

        $groups = [[$category->pubAccess, $category->pubRecurse]];

        // The same group twice means no second group: the access of Kunena leaves its child groups out, the filter listed them.
        if ((int) $category->adminAccess !== (int) $category->pubAccess) {
            $groups[] = [$category->adminAccess, $category->adminRecurse];
        }

        foreach ($groups as [$group, $recurse]) {
            $group = (int) $group;

            if ($group > 0 && ($group === $id || ($recurse && \in_array($group, $groupPath, true)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the ids from the root user group down to the user group of an access filter value.
     *
     * @param   string  $filter  The filter value.
     *
     * @return  int[]  Empty when the filter is not a user group or the group does not exist.
     *
     * @since   Kunena 8.0
     */
    protected static function getAccessFilterGroupPath(string $filter): array
    {
        if (!preg_match('/^joomla\.group\.(\d+)$/', $filter, $matches)) {
            return [];
        }

        $group = UserGroupsHelper::getInstance()->get((int) $matches[1]);

        return \is_object($group) && !empty($group->path) ? array_map(intval(...), $group->path) : [];
    }

    /**
     * Get the ids of the categories where the user only sees his own topics (moderators of the category see all).
     *
     * @param   KunenaUser|null  $user  user
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function getOwnTopicsOnlyIds(?KunenaUser $user = null): array
    {
        $user = $user ?: KunenaUserHelper::getMyself();
        $ids  = [];

        foreach (self::getCategories(false, false, 'none') as $category) {
            if ($category->id && $category->params->get('ownTopicsOnly') && !$user->isModerator($category)) {
                $ids[] = (int) $category->id;
            }
        }

        return $ids;
    }

    /**
     * Get the SQL condition which removes the topics of other users from the categories where users only see their own topics.
     *
     * @param   KunenaUser|null  $user        user
     * @param   string           $catField    quoted name of the category column
     * @param   string           $ownerField  quoted name of the column with the user who started the topic (first_post_userid), or of the
     *                                        topic id (messages) when $byTopic is set
     * @param   bool             $byTopic     the owner column is the id of the topic: look up who started the topic
     *
     * @return  string  Empty when nothing has to be removed.
     *
     * @since   Kunena 8.0
     */
    public static function getOwnTopicsOnlyWhere(?KunenaUser $user, string $catField, string $ownerField, bool $byTopic = false): string
    {
        $user = $user ?: KunenaUserHelper::getMyself();
        $ids  = self::getOwnTopicsOnlyIds($user);

        if ($ids === []) {
            return '';
        }

        // A guest has no topics of his own.
        if (!$user->exists()) {
            $owner = '0';
        } else {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $topic = $byTopic ? $ownerField : str_replace('first_post_userid', 'id', $ownerField);
            $owner = $byTopic
                ? $ownerField . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_topics')
                    . ' WHERE ' . $db->quoteName('first_post_userid') . ' = ' . (int) $user->userid . ')'
                : $ownerField . ' = ' . (int) $user->userid;

            // Also while his first post waits for approval again (KunenaTopic::authoriseRead()).
            $owner .= ' OR ' . $topic . ' IN (SELECT ' . $db->quoteName('thread') . ' FROM ' . $db->quoteName('#__kunena_messages')
                . ' WHERE ' . $db->quoteName('userid') . ' = ' . (int) $user->userid . ' AND ' . $db->quoteName('hold') . ' = 1 AND ' . $db->quoteName('parent') . ' = 0)';
        }

        return '(' . $catField . ' NOT IN (' . implode(',', $ids) . ') OR ' . $owner . ')';
    }

    /**
     * @param   int    $id      id
     * @param   int    $levels  levels
     * @param   array  $params  params
     *
     * @return  KunenaCategory[]
     *
     * @since   Kunena 6.0
     */
    public static function getParents($id = 0, $levels = 100, $params = []): array
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        $unpublished = isset($params['unpublished']) ? (bool) $params['unpublished'] : 0;
        $action      = isset($params['action']) ? (string) $params['action'] : 'read';

        if (!isset(self::$_instances [$id]) || !self::$_instances [$id]->isAuthorised($action, null)) {
            KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

            return [];
        }

        $list   = [];
        $parent = self::$_instances [$id]->parentid;

        while ($parent && $levels--) {
            if (!isset(self::$_instances [$parent])) {
                KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

                return [];
            }

            if (!$unpublished && self::$_instances[$parent]->published != 1) {
                KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

                return [];
            }

            $list[$parent] = self::$_instances [$parent];

            $parent = self::$_instances [$parent]->parentid;
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return array_reverse($list, true);
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  KunenaCategory[]
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getSubscriptions($user = null): array
    {
        $user  = KunenaUserHelper::get($user);
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select($db->quoteName('category_id'))
            ->from($db->quoteName('#__kunena_user_categories'))
            ->where($db->quoteName('user_id') . ' = ' . $db->quote($user->userid))
            ->andWhere($db->quoteName('subscribed') . ' = 1');
        $db->setQuery($query);

        try {
            $subscribed = (array) $db->loadColumn();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return [];
        }

        return self::getCategories($subscribed);
    }

    /**
     * Initialize class.
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function initialize(): void
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        self::$_instances = self::loadCategories();

        if (\is_null(self::$_tree)) {
            self::buildTree(self::$_instances);
        }

        self::$allowed = KunenaAccess::getInstance()->getAllowedCategories();
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;
    }

    /**
     * @return  array|boolean
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function loadCategories()
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_categories'))
            ->order([$db->quoteName('ordering'), $db->quoteName('name')]);
        $db->setQuery($query);

        try {
            $instances = (array) $db->loadObjectList('id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        if ($instances === []) {
            return [];
        }

        $cat_instances = [];

        // On a multilingual site the names and descriptions are shown in the language of the page, where a translation exists.
        $translations = KunenaMultilanguage::isEnabled() ? KunenaCategoryTranslation::loadLanguage(KunenaMultilanguage::getCurrent()) : [];

        foreach ($instances as $id => $instance) {
            $kunenacategory = new KunenaCategory((array) $instance);
            $kunenacategory->exists(true);

            if (isset($translations[$id])) {
                $kunenacategory->applyTranslation($translations[$id]);
            }

            self::$_instances[$id] = $kunenacategory;
            $cat_instances[$id]    = $kunenacategory;
        }

        // The level of each category comes from the tree, which getChildren() and getParents() need anyway: a level column in the table
        // would be a copy to keep right on every move of a category and of every category under it, and its tree is built here in one
        // pass over the categories, in memory.
        self::buildTree($cat_instances);
        // From the top of the tree (the parent 0 of the sections). The heap started with null, which ended the loop at once: every
        // category had level 0, and the lists of the categories (search, new topic, move, the jump menu, the backend) were flat.
        $heap = [0];

        while (($parent = array_shift($heap)) !== null) {
            foreach (self::$_tree [$parent] ?? [] as $id => $children) {
                if (!empty($children)) {
                    $heap[] = $id;
                }

                $cat_instances[$id]->level = $parent ? $cat_instances[$parent]->level + 1 : 0;
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . self::class . '::' . __FUNCTION__ . '()') : null;

        return $cat_instances;
    }

    /**
     * Recount categories in batches to avoid SQL errors with large numbers of categories
     *
     * @param   array|integer|string  $categories  Categories to recount; empty recounts all categories.
     * @param   integer               $batchSize   Number of categories to recount per query.
     *
     * @return  boolean|integer
     *
     * @since   Kunena 7.0
     *
     * @throws  Exception
     */
    public static function recountBatch($categories = '', $batchSize = 50)
    {
        $db          = Factory::getContainer()->get('DatabaseDriver');
        $categoryIds = [];

        $recountAll = \in_array($categories, ['', null, []], true);

        if (\is_array($categories)) {
            $categoryIds = $categories;
        } elseif (!empty($categories)) {
            $categoryIds = explode(',', (string) $categories);
        }

        $categoryIds = array_values(array_filter(array_map(intval(...), $categoryIds)));

        if ($categoryIds === []) {
            if (!$recountAll) {
                return 0;
            }

            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__kunena_categories'));
            $db->setQuery($query);

            try {
                $categoryIds = array_map(intval(...), $db->loadColumn());
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            if ($categoryIds === []) {
                return 0;
            }
        }

        $totalRows = 0;
        $batchSize = max(1, (int) $batchSize);

        // Process categories in batches
        foreach (array_chunk($categoryIds, $batchSize) as $batch) {
            // Batch only contains integers (array_map('intval')), safe to inline
            $categoryList = implode(',', $batch);
            // A whole condition, after an AND of the query: a text which starts with AND, glued after a condition, is no SQL to
            // PhpStorm.
            $categories   = 't.category_id IN (' . $categoryList . ')';
            // The innermost query too: it read all topics of the forum for the count of one category.
            $own          = 'category_id IN (' . $categoryList . ')';

            $subQuerySelect = "SELECT t.category_id AS id, COUNT( * ) AS numTopics, SUM( t.posts ) AS numPosts, t2.id as last_topic_id
					FROM " . $db->quoteName('#__kunena_topics') . " AS t INNER JOIN (SELECT MAX(t.id) AS id, t.category_id, t.last_post_time
											FROM #__kunena_topics AS t,
											(SELECT category_id ,  max(last_post_time) as last_post_time
											FROM  " . $db->quoteName('#__kunena_topics') . "
											WHERE hold =0
											AND moved_id =0
											AND {$own}
										GROUP BY category_id) AS temp
										WHERE temp.last_post_time = t.last_post_time
										AND t.hold = 0
										AND t.moved_id = 0
										AND {$categories}
										AND t.category_id=temp.category_id
										GROUP BY t.category_id, t.last_post_time
										) AS t2 ON t2.category_id=t.category_id
					WHERE t.hold =0
					AND t.moved_id =0
					AND {$categories}
					GROUP BY t.category_id";

            // Update category post count and last post info on categories which have published topics
            $query = "UPDATE " . $db->quoteName('#__kunena_categories') . " AS c
				INNER JOIN ($subQuerySelect) AS r ON r.id=c.id
				INNER JOIN " . $db->quoteName('#__kunena_topics') . " AS tt ON tt.id=r.last_topic_id
				SET c.numTopics = r.numTopics,
					c.numPosts = r.numPosts,
					c.last_topic_id=r.last_topic_id,
					c.last_post_id = tt.last_post_id,
					c.last_post_time = tt.last_post_time";

            $db->setQuery($query);

            try {
                $db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            $totalRows += $db->getAffectedRows();

            // Update categories which have no published topics
            $query  = $db->createQuery();
            $fields = [
                $db->quoteName('c.numTopics') . ' = 0',
                $db->quoteName('c.numPosts') . ' = 0',
                $db->quoteName('c.last_topic_id') . ' = 0',
                $db->quoteName('c.last_post_id') . ' = 0',
                $db->quoteName('c.last_post_time') . ' = 0',
            ];

            $query
            ->update($db->quoteName('#__kunena_categories', 'c'))
            ->leftJoin($db->quoteName('#__kunena_topics', 'tt') . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('tt.category_id') . ' AND ' . $db->quoteName('tt.hold') . ' = 0 AND ' . $db->quoteName('tt.moved_id') . ' = 0')
            ->set($fields)
            ->where($db->quoteName('c.id') . ' IN (' . $categoryList . ')')
            ->where($db->quoteName('tt.id') . ' IS NULL');

            $db->setQuery($query);

            try {
                $db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            $totalRows += $db->getAffectedRows();
        }

        if ($totalRows) {
            // If something changed, clean our cache
            KunenaCacheHelper::clearCategories();
        }

        return $totalRows;
    }

    /**
     * A page of a category which is in another forum of the site (another Forum Home menu item has it in its list of
     * categories) goes to that forum.
     *
     * @param   int     $catid  category id of the page
     * @param   string  $uri    the Kunena address of the page, without Itemid
     *
     * @since   Kunena 8.0
     */
    public static function redirectToForum(int $catid, string $uri): void
    {
        $scope = self::getForumScope();

        if ($catid < 1 || $scope === null || isset($scope[$catid])) {
            return;
        }

        $app  = Factory::getApplication();
        $menu = $app->getMenu();
        $lang = $app->getLanguage()->getTag();

        foreach ($menu->getItems('component', 'com_kunena') as $item) {
            if (empty($item->query['view']) || $item->query['view'] != 'home' || !\in_array($item->language, ['*', '', $lang]) || !$menu->authorise($item->id)) {
                continue;
            }

            $roots = $item->getParams()->get('catids', []);
            $roots = array_filter(array_map(intval(...), \is_array($roots) ? $roots : explode(',', (string) $roots)));

            if ($roots && isset(self::getCategoriesWithChildren($roots)[$catid])) {
                // With the page and the options of the request (as the redirects of a missing Itemid keep them): a link to the page
                // 2 of a topic of another forum opened its first page.
                parse_str((string) parse_url($uri, PHP_URL_QUERY), $vars);
                $vars           = KunenaRoute::keepQuery($vars);
                $vars['Itemid'] = (int) $item->id;

                $app->redirect(KunenaRoute::_('index.php?' . http_build_query($vars), false), 301);
            }
        }
    }

    /**
     * @internal
     *
     * @param   KunenaCategory  $instance  instance
     *
     * @since   Kunena 6.0
     */
    public static function register(KunenaCategory $instance): void
    {
        if ($instance->exists()) {
            if ($instance->parentid == 0) {
                $instance->level = 0;
            } elseif (isset(self::$_instances [$instance->parentid])) {
                $instance->level = self::$_instances [$instance->parentid]->level + 1;
            } else {
                $parentCategory  = self::get($instance->parentid);
                $instance->level = $parentCategory->level + 1;
            }

            self::$_instances [$instance->id] = $instance;

            if (!isset(self::$_tree [(int) $instance->id])) {
                self::$_tree [$instance->id]                      = [];
                self::$_tree [$instance->parentid][$instance->id] = &self::$_tree [$instance->id];
            }
        } else {
            unset(self::$_instances [$instance->id], self::$_tree [$instance->id], self::$_tree [$instance->parentid][$instance->id]);
        }
    }

    /**
     * @param   mixed  $original  origin
     * @param   mixed  $strip     strip
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     */
    public static function stripName($original, $strip)
    {
        $strip = trim($strip);

        if (str_contains($original, $strip)) {
            $original = str_replace($strip, '', $original);
        }

        return $original;
    }

    /**
     * @param   array  $ids    ids
     * @param   bool   $value  value
     * @param   mixed  $user   user
     *
     * @since   Kunena 2.0
     *
     * @throws Exception
     */
    public static function subscribe(array $ids, $value = true, $user = null): int
    {
        $count = 0;

        // Preload all items
        $usercategories = KunenaCategoryUserHelper::getCategories($ids, $user);

        foreach ($usercategories as $userCategory) {
            if ($userCategory->subscribed != (int) $value) {
                $count++;
            }

            $userCategory->subscribed = (int) $value;

            if (!$userCategory->params) {
                $userCategory->params = '';
            }

            $userCategory->save();
        }

        return $count;
    }
}

try {
    KunenaCategoryHelper::initialize();
} catch (Exception) {
}
