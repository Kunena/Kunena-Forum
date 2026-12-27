<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Integration
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Access;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaGetAccessControlEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Class KunenaAccess
 *
 * @since   Kunena 6.0
 */
class KunenaAccess
{
    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public const int CATEGORY_SUBSCRIPTION = 1;

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public const int TOPIC_SUBSCRIPTION = 2;

    /**
     * @var     KunenaAccess|null
     * @since   Kunena 6.0
     */
    protected static mixed $instance = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected static mixed $cacheKey = 'com_kunena.access.global.v1';

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected array $accesstypes = ['all' => []];

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected mixed $adminsByCatid = null;

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected mixed $adminsByUserid = null;

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected mixed $moderatorsByCatid = null;

    /**
     * @var     array|null
     * @since   Kunena 6.0
     */
    protected mixed $moderatorsByUserid = null;

    /**
     * The categories which each user may read, for the request: user id => [category id => category id].
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected array $allowedCategories = [];

    /**
     * The same, without the categories of another language: "language|user id" => the list.
     *
     * @var     array
     * @since   Kunena 8.0
     */
    protected array $allowedCategoriesByLanguage = [];

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function __construct()
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
        // Every plugin of Kunena which gives an access type (the ranks of plg_kunena_acl, a community), not only the one of Joomla: the
        // site imports the group only on its pages, so on the console (the scheduled tasks), in the API, in the backend and before the
        // import of a page the categories of the ranks had no access, and nobody but the moderators could read them (the e-mails
        // of the queue were dropped, the scheduled replies never published). Each plugin decides itself in which applications it runs.
        PluginHelper::importPlugin('kunena');

        $accessControlEvent = new KunenaGetAccessControlEvent('onKunenaGetAccessControl');
        Factory::getApplication()->getDispatcher()->dispatch('onKunenaGetAccessControl', $accessControlEvent);

        $classes = $accessControlEvent->getArgument('result', []);

        foreach ($classes as $class) {
            if ($class instanceof KunenaAccessAbstract) {
                $types                      = $class->getAccessTypes();
                $this->accesstypes['all'][] = $class;
                unset($types['all']);

                foreach ($types as $type) {
                    $this->accesstypes[$type][] = $class;
                }
            }
        }

        // If values were not cached (or users permissions have been changed), force reload
        if (!isset($this->adminsByCatid)) {
            $this->clearCache();
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
    }

    /**
     * Authorise user actions in a category.
     *
     * Function returns a list of authorised actions. Missing actions are threaded as inherit.
     * The value of an action is true (allowed), false (refused) or a KunenaExceptionAuthorise (refused with that reason).
     *
     * @param   KunenaCategory  $category  category
     * @param   int             $userid    user id
     *
     * @return  array<string, bool|KunenaExceptionAuthorise>
     *
     * @since   Kunena 6.0
     */
    public function authoriseActions(KunenaCategory $category, int $userid): array
    {
        $list = [];

        if (empty($this->accesstypes[$category->accesstype ?? ''])) {
            return $list;
        }

        foreach ($this->accesstypes[$category->accesstype] as $access) {
            // @var KunenaAccess $access

            if (method_exists($access, 'getAuthoriseActions')) {
                $sublist = $access->getAuthoriseActions($category, $userid);

                foreach ($sublist as $key => $value) {
                    // A plugin refuses an action with false, or with an exception whose message and code are shown to the
                    // user (KunenaExceptionAuthorise). A plugin which allows it wins over those which refuse it.
                    if ($value instanceof KunenaExceptionAuthorise) {
                        if (($list[$key] ?? false) !== true) {
                            $list[$key] = $value;
                        }
                    } elseif ($value) {
                        $list[$key] = true;
                    } elseif (!isset($list[$key])) {
                        $list[$key] = false;
                    }
                }
            }
        }

        return $list;
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function clearCache()
    {
        $this->adminsByCatid      = [];
        $this->adminsByUserid     = [];
        $this->moderatorsByCatid  = [];
        $this->moderatorsByUserid = [];

        // The readable categories are made again.
        $this->allowedCategories           = [];
        $this->allowedCategoriesByLanguage = [];

        // @var KunenaAccess $access

        foreach ($this->accesstypes['all'] as $access) {
            if (method_exists($access, 'loadCategoryRoles')) {
                $this->storeRoles((array) $access->loadCategoryRoles());
            }
        }

        // Load native category moderators and administrators
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['user_id', 'category_id', 'role']))
            ->from($db->quoteName('#__kunena_user_categories'))
            ->where($db->quoteName('role') . ' IN (1,2)');
        $db->setQuery($query);

        try {
            $this->storeRoles((array) $db->loadObjectList());
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }
    }

    /**
     * @param   KunenaCategory  $category  category
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getAccessOptions(KunenaCategory $category): array
    {
        $list = [];

        // @var KunenaAccess $access

        foreach ($this->accesstypes['all'] as $access) {
            if (method_exists($access, 'getAccessOptions')) {
                $list += $access->getAccessOptions(null, $category);
            }
        }

        // User has disabled KunenaAccess control
        $key = preg_replace('/[^\w]/', '-', $category->accesstype);

        if (!isset($list[$key])) {
            $list[$key]['access'] = [
                'title' => Text::_('COM_KUNENA_ACCESS_UNKNOWN'),
                'desc'  => Text::sprintf('COM_KUNENA_ACCESS_UNKNOWN_DESC', $category->accesstype),
                'input' => $category->access,
            ];
        }

        return $list;
    }

    /**
     * @param   KunenaCategory  $category  category
     *
     * @return  string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getAccessTypesList(KunenaCategory $category): string
    {
        static $enabled = false;

        if (!$enabled) {
            $enabled = true;
            Factory::getApplication()->getDocument()->addScriptDeclaration(
                "function kShowAccessType(htmlclass, el) {
	// The list of the access types (the element, or a jQuery object of an old template override): the rows of the chosen type only.
	var select = el && el.jquery ? el[0] : el;

	if (!select) {
		return;
	}

	var name = String(select.value).replace(/[^\\w\\d]+/, '-');

	document.querySelectorAll('.' + htmlclass).forEach(function (row) {
		row.style.display = 'none';
	});
	document.querySelectorAll('.' + htmlclass + '-' + name).forEach(function (row) {
		row.style.display = '';
	});
}
document.addEventListener('DOMContentLoaded', function () {
	var select = document.getElementById('accesstype');

	kShowAccessType('kaccess', select);

	if (select) {
		select.addEventListener('change', function () {
			kShowAccessType('kaccess', select);
		});
	}
});"
            );
        }

        $exists      = 0;
        $accesstypes = [];

        foreach ($this->accesstypes as $type => $list) {
            if ($type == 'all') {
                continue;
            }

            foreach ($list as $access) {
                if (method_exists($access, 'getAccessOptions')) {
                    $string               = Text::_('COM_KUNENA_INTEGRATION_TYPE_' . preg_replace('/[^\w]/', '_', $type));
                    $accesstypes[$string] = HTMLHelper::_('select.option', $type, $string);
                    $exists |= $type == $category->accesstype;

                    break;
                }
            }
        }

        ksort($accesstypes);

        // User has disabled KunenaAccess control
        if (!$exists) {
            $string               = Text::sprintf('COM_KUNENA_INTEGRATION_UNKNOWN', $category->accesstype);
            $accesstypes[$string] = HTMLHelper::_('select.option', $category->accesstype, $string);
        }

        return HTMLHelper::_('select.genericlist', $accesstypes, 'accesstype', 'class="form-select"', 'value', 'text', $category->accesstype);
    }

    /**
     * Get category administrators.
     *
     * @param   int   $catid  Category Id
     * @param   bool  $all    all
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getAdmins($catid = 0, $all = false): array
    {
        $list = !empty($this->adminsByCatid[$catid]) ? $this->adminsByCatid[$catid] : [];

        if ($all && !empty($this->adminsByCatid[0])) {
            $list += $this->adminsByCatid[0];
        }

        return $list;
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAdminStatus($user = null): array
    {
        if (!($user instanceof KunenaUser)) {
            $user = KunenaFactory::getUser($user);
        }

        return !empty($this->adminsByUserid[$user->userid]) ? $this->adminsByUserid[$user->userid] : [];
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  mixed
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAllowedCategories($user = null)
    {
        // The lists of the request, which clearCache() empties (a static variable here kept the old list after a change of the rights
        // in the same request). The list is not kept in the session any more: the constructor cleared it on every request, so it was
        // read back in the same request only, and each visitor, a guest or a bot without a session too, had it written to his session.
        $read = &$this->allowedCategories;

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        if (!($user instanceof KunenaUser)) {
            $user = KunenaFactory::getUser($user);
        }

        if (!isset($read[$user->userid])) {
            $id = $user->userid;

            $list       = [];
            $categories = KunenaCategoryHelper::getCategories(false, false, 'none');
            $all        = $categories;

            foreach ($categories as $category) {
                // Remove unpublished categories, and the categories in an unpublished section or category: what is in it is
                // hidden with it (the index does not show it, its topics must not stay open by their addresses and lists).
                $published = $category->published == 1;
                $parent    = $all[$category->parentid] ?? null;

                for ($depth = 0; $published && $parent && $depth < 100; $depth++) {
                    $published = $parent->published == 1;
                    $parent    = $all[$parent->parentid] ?? null;
                }

                if (!$published) {
                    unset($categories[$category->id]);
                }

                // Moderators have always KunenaAccess
                if (self::isModerator($user, $category->id)) {
                    $list[$category->id] = $category->id;
                    unset($categories[$category->id]);
                }
            }

            // Get external authorization
            if (!empty($categories)) {
                // @var KunenaAccess $access

                // A plugin gives the categories of the user among the ones it is given (they may take them out of the list): a
                // plugin which reads them from the database (JomSocial, Community Builder) gave back a category in an unpublished
                // section or category, which is hidden with it.
                $visible = $categories;

                foreach ($this->accesstypes['all'] as $access) {
                    if (method_exists($access, 'authoriseCategories')) {
                        $list += array_intersect_key($access->authoriseCategories($id, $categories), $visible);
                    }
                }
            }

            // Clean up and filter the resulting list by using only array keys.
            $list      = array_keys($list);
            $list      = ArrayHelper::toInteger($list);
            $read[$id] = array_combine($list, $list);
            unset($read[$id][0]);
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        $allowed = $read[$user->userid];

        // On a multilingual site the categories of another language are left out for the visitor (the list above keeps them, as it
        // is kept for all languages). Not for another user, the subscriber of an e-mail: the language is the one of the page which
        // sends it (the scheduler runs in the request of any visitor), and the e-mails of the categories of the other languages
        // were dropped from the queue and the digest, as sent.
        if (KunenaMultilanguage::isEnabled() && $user->userid == KunenaUserHelper::getMyself()->userid) {
            $byLanguage = &$this->allowedCategoriesByLanguage;

            $key = KunenaMultilanguage::getCurrent() . '|' . $user->userid;

            if (!isset($byLanguage[$key])) {
                $byLanguage[$key] = array_filter(
                    $read[$user->userid],
                    static fn ($categoryId) => KunenaMultilanguage::isVisible(KunenaCategoryHelper::get((int) $categoryId)->language)
                );
            }

            $allowed = $byLanguage[$key];
        }

        // The visitor sees only the categories of the forum he is in (several forums on one site).
        if ($user->userid == KunenaUserHelper::getMyself()->userid) {
            $scope = KunenaCategoryHelper::getForumScope();

            if ($scope !== null) {
                $allowed = array_intersect_key($allowed, $scope);
            }
        }

        return $allowed;
    }

    /**
     * @param   mixed  $user    user
     * @param   int    $catid   catid
     * @param   bool   $string  string
     *
     * @return  string|array
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getAllowedHold($user, int $catid, $string = true)
    {
        /**
         * Hold = 0: normal
         * Hold = 1: unapproved
         * Hold = 2: deleted
         */

        if (!($user instanceof KunenaUser)) {
            $user = KunenaFactory::getUser($user);
        }

        $config = KunenaFactory::getConfig();

        $hold[0] = 0;

        if ($this->isModerator($user, $catid)) {
            $hold[1] = 1;
        }

        if (
            ($config->modSeeDeleted == '0' && $this->isAdmin($user, $catid))
            || ($config->modSeeDeleted == '1' && $this->isModerator($user, $catid))
        ) {
            $hold[2] = 2;
            $hold[3] = 3;
        }

        if ($string) {
            $hold = implode(',', $hold);
        }

        return $hold;
    }

    /**
     * The categories in which the user sees the deleted messages ("Show deleted messages": the administrators, or also the
     * moderators). The lists of the deleted topics and posts took the categories which the user moderates: their count had the
     * deleted ones which the list then left out (empty pages, and the size of the trash), and the feed gave them.
     *
     * @param   array            $categories  The categories, keyed by id.
     * @param   KunenaUser|int   $user        The user.
     *
     * @return  array  The categories in which he sees them, with their keys.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function filterSeeDeleted(array $categories, $user): array
    {
        return array_filter($categories, fn ($category) => \in_array(2, (array) $this->getAllowedHold($user, (int) $category->id, false), true));
    }

    /**
     * Get KunenaAccess groups for the selected category.
     *
     * @param   KunenaCategory  $category  Category
     *
     * @return  array|null
     *
     * @since   Kunena 6.0
     */
    public function getCategoryAccess(KunenaCategory $category): ?array
    {
        $list = [];

        $accesstype = $category->accesstype;

        if (!isset($this->accesstypes[$accesstype])) {
            return $list;
        }

        foreach ($this->accesstypes[$accesstype] as $access) {
            if (method_exists($access, 'getCategoryAccess')) {
                $list += $access->getCategoryAccess($category);
            }
        }

        return $list;
    }

    /**
     * Is there an integration which knows who may read the categories of an access type? Without it (the plugin is gone or turned
     * off, or does not give the rights on the console) nobody seems to have the right to read them.
     *
     * @param   string  $type  The access type of a category (joomla.level, joomla.group, ...).
     *
     * @return  bool
     *
     * @since   Kunena 8.0
     */
    public function hasAccessType(string $type): bool
    {
        return !empty($this->accesstypes[$type]);
    }

    /**
     * @return  KunenaAccess|null
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance(): ?KunenaAccess
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        if (!self::$instance) {
            self::$instance = new KunenaAccess();
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return self::$instance;
    }

    /**
     * Get category moderators.
     *
     * @param   int   $catid  Category Id
     * @param   bool  $all    all
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public function getModerators($catid = 0, $all = false): array
    {
        $list = !empty($this->moderatorsByCatid[$catid]) ? $this->moderatorsByCatid[$catid] : [];

        if ($all && !empty($this->moderatorsByCatid[0])) {
            $list += $this->moderatorsByCatid[0];
        }

        return $list;
    }

    /**
     * The users of a list (by user id) who are not banned in the forum.
     *
     * @param   array  $list  The list, by user id.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function withoutBanned(array $list): array
    {
        if (!$list) {
            return $list;
        }

        foreach (KunenaUserHelper::loadUsers(array_keys($list)) as $userid => $user) {
            if ($user->isBanned()) {
                unset($list[$userid]);
            }
        }

        return $list;
    }

    /**
     * The users of a list (by user id) who are not blocked in Joomla.
     *
     * @param   array  $list  The list, by user id.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function withoutBlocked(array $list): array
    {
        if (!$list) {
            return $list;
        }

        foreach (KunenaUserHelper::loadUsers(array_keys($list)) as $userid => $user) {
            if ($user->isBlocked()) {
                unset($list[$userid]);
            }
        }

        return $list;
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getModeratorStatus($user = null): array
    {
        if (!($user instanceof KunenaUser)) {
            $user = KunenaFactory::getUser($user);
        }

        return !empty($this->moderatorsByUserid[$user->userid]) ? $this->moderatorsByUserid[$user->userid] : [];
    }

    /**
     * @param   int    $catid        catid
     * @param   mixed  $topic        topic
     * @param   mixed  $type         type
     * @param   bool   $moderators   moderators
     * @param   bool   $admins       admins
     * @param   mixed  $excludeList  exclude list
     *
     * @return  array
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getSubscribers($catid, $topic, $type = false, $moderators = false, $admins = false, $excludeList = null): array
    {
        $topic    = KunenaTopicHelper::get($topic);
        $category = $topic->getCategory();

        if (!$topic->exists()) {
            return [];
        }

        $modlist = [];

        if (!empty($this->moderatorsByCatid[0])) {
            $modlist += $this->moderatorsByCatid[0];
        }

        if (!empty($this->moderatorsByCatid[$catid])) {
            $modlist += $this->moderatorsByCatid[$catid];
        }

        $adminlist = [];

        if (!empty($this->adminsByCatid[0])) {
            $adminlist += $this->adminsByCatid[0];
        }

        if (!empty($this->adminsByCatid[$catid])) {
            $adminlist += $this->adminsByCatid[$catid];
        }

        // Not the moderators and administrators who are banned (they may moderate no more, isModerator() refuses them): a banned only
        // moderator of a category got its reports and its posts to approve, and the administrators, who get them when a category has
        // no moderator, were not told.
        $modlist   = self::withoutBanned($modlist);
        $adminlist = self::withoutBanned($adminlist);

        // Nor the moderators who are blocked in Joomla: the query below leaves them out, after the administrators were chosen for a
        // category without a moderator. A report for a category with a blocked only moderator went to nobody.
        $modlist = self::withoutBlocked($modlist);

        if ($type) {
            $subscribers = $this->loadSubscribers($topic, $type);
            $allow       = $deny = [];

            if (!empty($subscribers)) {
                // @var KunenaAccess $access

                // None when the plugin of the access type of the category is disabled.
                foreach ($this->accesstypes[$category->accesstype] ?? [] as $access) {
                    if (method_exists($access, 'authoriseUsers')) {
                        list($a, $d) = $access->authoriseUsers($topic, $subscribers);

                        if (!empty($a)) {
                            $allow += array_combine($a, $a);
                        }

                        if (!empty($d)) {
                            $deny += array_combine($d, $d);
                        }
                    }
                }
            }

            $subsList = array_diff($allow, $deny);

            // An unpublished category, or a category in an unpublished section or category, is hidden from the members (see
            // getAllowedCategories()): the access of the category does not say it, and its subscribers got the notifications (the
            // inbox gave them the subject of the topic). Its moderators and administrators are added below.
            for ($parent = $category, $depth = 0; $subsList && $parent && $parent->exists() && $depth < 100; $depth++) {
                if ((int) $parent->published !== 1) {
                    $subsList = [];
                }

                $parent = $parent->parentid ? KunenaCategoryHelper::get($parent->parentid) : null;
            }

            // Category administrators and moderators override ACL
            $subsList += array_intersect_key($adminlist, array_flip($subscribers));
            $subsList += array_intersect_key($modlist, array_flip($subscribers));
        }

        if (!$moderators) {
            $modlist = [];
        } else {
            // If category has no moderators, send email to admins instead
            if (empty($modlist)) {
                $admins = true;
            }
        }

        if (!$admins) {
            $adminlist = [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('u.id, u.name, u.username, u.email')
            ->from('#__users AS u')
            ->where("u.block=0");
        $userlist = [];

        if (!empty($subsList)) {
            $userlist += $subsList;
            $subsList = implode(',', array_keys($subsList));
            $query->select("IF( u.id IN ({$subsList}), 1, 0 ) AS subscription");
        } else {
            $query->select("0 AS subscription");
        }

        if (!empty($modlist)) {
            $userlist += $modlist;
            $modlist  = implode(',', array_keys($modlist));
            $query->select("IF( u.id IN ({$modlist}), 1, 0 ) AS moderator");
        } else {
            $query->select("0 AS moderator");
        }

        if (!empty($adminlist)) {
            $userlist += $adminlist;
            $adminlist = implode(',', array_keys($adminlist));
            $query->select("IF( u.id IN ({$adminlist}), 1, 0 ) AS admin");
        } else {
            $query->select("0 AS admin");
        }

        if (empty($excludeList)) {
            // False, null, '', 0 and array(): get all subscribers
            $excludeList = [];
        } elseif (\is_array($excludeList)) {
            // Array() needs to be flipped to get userids into keys
            $excludeList = array_flip($excludeList);
        } else {
            // Others: let's assume that we have comma separated list of values (string)
            $excludeList = array_flip(explode(',', (string) $excludeList));
        }

        $userlist = array_diff_key($userlist, $excludeList);
        $userids  = [];

        if (!empty($userlist)) {
            $userlist = implode(',', array_keys($userlist));
            $query->where("u.id IN ({$userlist})");

            // Only send to users whose Joomla account is enabled to Receive System Emails
            if (KunenaConfig::getInstance()->useSystemEmails) {
                $query->where("u.sendEmail = 1");
            }

            $db = Factory::getContainer()->get('DatabaseDriver');
            $db->setQuery($query);

            try {
                $userids = (array) $db->loadObjectList();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        return $userids;
    }

    /**
     * @param   mixed  $user   user
     * @param   int    $catid  catid
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function isAdmin($user = null, $catid = 0): bool
    {
        $catid = (int) ($catid ?? 0);

        if (!($user instanceof KunenaUser)) {
            $user = KunenaFactory::getUser($user);
        }

        // Guests and banned users cannot be administrators
        if (!$user->exists() || $user->isBanned()) {
            return false;
        }

        // In the backend, the user who may manage Kunena (the right "Access Administration Interface" of the component) administers
        // the whole forum. It was every user of the backend: Joomla asks that right to open the pages of Kunena, but the library
        // also runs on other pages of the backend (the quick icons of the dashboard, a module, another extension), for users who
        // have not that right.
        if (Factory::getApplication()->isClient('administrator') && $user->userid == KunenaUserHelper::getMyself()->userid) {
            $identity = Factory::getApplication()->getIdentity();

            if ($identity && $identity->authorise('core.manage', 'com_kunena')) {
                return true;
            }
        }

        // Is user a global administrator?
        if (!empty($this->adminsByUserid[$user->userid][0])) {
            return true;
        }

        // Is user a category administrator?
        if (!empty($this->adminsByUserid[$user->userid][$catid])) {
            return true;
        }

        return false;
    }

    /**
     * @param   mixed  $user   user
     * @param   int    $catid  catid
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function isModerator($user = null, $catid = 0): bool
    {
        $catid = (int) ($catid ?? 0);

        if (!($user instanceof KunenaUser)) {
            $user = KunenaUserHelper::get($user);
        }

        // Guests and banned users cannot be moderators
        if (!$user->exists() || $user->isBanned()) {
            return false;
        }

        // Administrators are always moderators
        if ($this->isAdmin($user, $catid)) {
            return true;
        }

        if (!empty($this->moderatorsByUserid[$user->userid])) {
            // Is user a global moderator?
            if (!empty($this->moderatorsByUserid[$user->userid][0])) {
                return true;
            }

            // Is user a category moderator?
            if (!empty($this->moderatorsByUserid[$user->userid][$catid])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param   KunenaTopic  $topic  loadSubscribers
     * @param   bool         $type   type
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function loadSubscribers(KunenaTopic $topic, $type)
    {
        $category = $topic->getCategory();
        $db       = Factory::getContainer()->get('DatabaseDriver');
        $query    = [];

        if ($type & self::TOPIC_SUBSCRIPTION) {
            // Get topic subscriptions
            $querytopic = $db->createQuery()
                ->select($db->quoteName('user_id'))
                ->from($db->quoteName('#__kunena_user_topics', 'ut'))
                ->leftJoin($db->quoteName('#__kunena_users', 'ku') . ' ON ' . $db->quoteName('ut.user_id') . ' = ' . $db->quoteName('ku.userid'))
                ->where($db->quoteName('ut.topic_id') . ' = ' . $db->quote($topic->id))
                ->andWhere($db->quoteName('ut.subscribed') . ' = 1')
                ->andWhere('(' . $db->quoteName('ku.banned') . ' IS NULL OR ' . $db->quoteName('ku.banned') . ' < ' . $db->quote(Factory::getDate()->toSql()) . ')')
                ->andWhere($db->quoteName('ut.topic_id') . ' = ' . $db->quote($topic->id))
                ->andWhere($db->quoteName('ut.subscribed') . ' = 1')
                ->group($db->quoteName('user_id'));

            $query[] = $querytopic;
        }

        if ($type & self::CATEGORY_SUBSCRIPTION) {
            // Get category subscriptions
            $querycat = $db->createQuery()
                ->select($db->quoteName('user_id'))
                ->from($db->quoteName('#__kunena_user_categories', 'ut'))
                ->leftJoin($db->quoteName('#__kunena_users', 'ku') . ' ON ' . $db->quoteName('ut.user_id') . ' = ' . $db->quoteName('ku.userid'))
                ->where($db->quoteName('category_id') . ' = ' . $db->quote($category->id))
                ->andWhere($db->quoteName('ut.subscribed') . ' = 1')
                ->andWhere('(' . $db->quoteName('ku.banned') . ' IS NULL OR ' . $db->quoteName('ku.banned') . ' < ' . $db->quote(Factory::getDate()->toSql()) . ')')
                ->andWhere($db->quoteName('category_id') . ' = ' . $db->quote($category->id))
                ->andWhere($db->quoteName('ut.subscribed') . ' = 1')
                ->group($db->quoteName('user_id'));
            $query[]  = $querycat;
        }

        $query = implode(' UNION ', $query);
        $db->setQuery($query);

        $userids = [];

        try {
            $userids = (array) $db->loadColumn();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $userids;
    }

    /**
     * Assign user as moderator or resign him.
     *
     * @param   KunenaCategory|int|null  $category  The category or its id: 0 or null for all of them (a global moderator)
     * @param   mixed               $user      KunenaUser object
     * @param   bool                $status    status
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 6.0
     *
     * @example if ($category->isAuthorised('admin')) $category->setModerator($user, true);
     */
    public function setModerator($category, $user = null, $status = true): bool
    {
        // An id gives its category (0 and null: all the categories, a global moderator).
        if ($category && !($category instanceof KunenaCategory)) {
            $category = KunenaCategoryHelper::get($category);
        }

        // Check if category exists
        if ($category && !$category->exists()) {
            return false;
        }

        $categoryId = $category ? $category->id : 0;
        $status     = \intval($status);

        // Check if user exists
        if (!($user instanceof KunenaUser)) {
            $user = KunenaUserHelper::get($user);
        }

        if (!$user->exists()) {
            return false;
        }

        $success      = true;
        $userCategory = KunenaCategoryUserHelper::get($categoryId, $user);

        if (($userCategory->role == 0 && $status) || ($userCategory->role == 1 && !$status)) {
            $userCategory->role = $status;

            $success = $userCategory->save();

            // Clear role cache
            $this->clearCache();

            // Change user moderator status
            $moderator = $this->getModeratorStatus($user);

            if ($user->moderator != !empty($moderator)) {
                $user->moderator = \intval(!empty($moderator));
                $success         = $user->save();
            }
        }

        return $success;
    }

    /**
     * @param   array|null  $list  list
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function storeRoles(?array $list = null)
    {
        if (empty($list)) {
            return;
        }

        foreach ($list as $item) {
            $userid = \intval($item->user_id);
            $catid  = \intval($item->category_id);

            if (!$userid) {
                continue;
            }

            if ($item->role == KunenaForum::ADMINISTRATOR) {
                $this->adminsByUserid[$userid][$catid] = 1;
                $this->adminsByCatid[$catid][$userid]  = 1;
            } elseif ($item->role == KunenaForum::MODERATOR) {
                $this->moderatorsByUserid[$userid][$catid] = 1;
                $this->moderatorsByCatid[$catid][$userid]  = 1;
            }
        }
    }
}
