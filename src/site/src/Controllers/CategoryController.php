<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controllers;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Administrator\Controller\CategoriesController;
use Kunena\Forum\Administrator\Controller\CategoryController as AdminCategoryController;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Service\Html\Kunenaforum;
use RuntimeException;

/**
 * Kunena Category Controller
 *
 * @since   Kunena 2.0
 */
class CategoryController extends CategoriesController
{
    /**
     * The tasks which change the forum: refused in read-only mode (KunenaController::execute()). Also the ones which the class
     * inherits from the controller of the backend: the batch (move, access level) checks isAdmin(), which does not look at the
     * mode, so it was done in read-only mode (the others refuse through isAuthorised(), they are listed all the same).
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected array $readOnlyRefusedTasks = [
        'save', 'delete', 'subscribe',
        'batchcategories', 'lock', 'unlock', 'review', 'unreview', 'allowanonymous', 'denyanonymous', 'allowpolls', 'denypolls',
        'publish', 'unpublish', 'saveorder', 'saveorderajax', 'orderup', 'orderdown', 'archive', 'trash',
    ];

    /**
     * @param   array  $config  config
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->baseurl  = 'index.php?option=com_kunena&view=category&layout=manage';
        $this->baseurl2 = 'index.php?option=com_kunena&view=category';
    }

    /**
     * Save category from the frontend category manager.
     * Reuses the backend save logic (token, ACL and field checks).
     *
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public function save($key = null, $urlVar = null)
    {
        $catid = $this->app->getInput()->post->getInt('catid', 0);

        // A list in the request is no category.
        if (\is_array($catid)) {
            $catid = 0;
        }

        $controller = new AdminCategoryController();
        $category   = $controller->saveCategory();
        $refused    = $controller->keepRefused();

        // Back to the form with what was typed, as in the backend: it went to the page of the category, or to an empty form, and everything was lost.
        if ($refused !== null) {
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=category&layout=' . ($refused > 0 ? 'manage&catid=' . $refused : 'create'), false));

            return;
        }

        if ($category instanceof KunenaCategory && $category->exists()) {
            // A new category: the page of the category.
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=category&catid=' . (int) $category->id, false));

            return;
        }

        if (!$catid) {
            // A new category which was not saved: back to the form.
            $parentId = $this->app->getInput()->post->getInt('parentid', 0);

            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=category&layout=create&parentid=' . (\is_array($parentId) ? 0 : $parentId), false));

            return;
        }

        $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=category&catid=' . $catid, false));
    }

    /**
     * Delete a category with all its topics and posts (admins of the category; a category with subcategories is kept).
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function delete()
    {
        KunenaFactory::loadLanguage('com_kunena', 'admin');
        KunenaFactory::loadLanguage('com_kunena.controllers', 'admin');

        $list = KunenaRoute::_('index.php?option=com_kunena&view=category&layout=list', false);

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect($list);

            return;
        }

        $category = KunenaCategoryHelper::get($this->app->getInput()->post->getInt('catid', 0));

        if (!$category->exists()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirect($list);

            return;
        }

        if (!$category->isAuthorised('admin')) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_NO_ADMIN', htmlspecialchars($category->name, ENT_QUOTES, 'UTF-8')), 'error');
            $this->setRedirect($list);

            return;
        }

        if ($category->isCheckedOut($this->me->userid)) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_X_CHECKED_OUT', htmlspecialchars($category->name, ENT_QUOTES, 'UTF-8')), 'notice');
            $this->setRedirect($list);

            return;
        }

        // The subcategories are removed first, one by one: a delete on the front would take too much with it.
        if (KunenaCategoryHelper::getChildren($category->id, 0, ['unpublished' => 1, 'action' => 'none'])) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_CATEGORY_DELETE_HAS_CHILDREN'), 'error');
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=category&catid=' . (int) $category->id . '&layout=manage', false));

            return;
        }

        $name   = $category->name;
        $parent = (int) $category->parentid;

        try {
            // A delete which the database refused (another request holds the row) is a false: the category was "deleted", and still there.
            if (!$category->delete()) {
                throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_DELETE_FAILED', htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')), 'error');
            $this->setRedirect($list);

            return;
        }

        $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CATEGORY_DELETED', htmlspecialchars($name, ENT_QUOTES, 'UTF-8')), 'success');
        $this->setRedirect($parent ? KunenaRoute::_('index.php?option=com_kunena&view=category&catid=' . $parent, false) : $list);
    }

    /**
     * Whether an alias is free for a category, while it is typed in the form of a category of the forum (category-edit.js): the
     * answer of the backend, {"msg": 1} when no other category has it. Only for the users who may manage the categories in the
     * forum, as the form itself.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function chkaliases(): void
    {
        if (!KunenaUserHelper::getMyself()->isAdmin()) {
            throw new RuntimeException(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        (new AdminCategoryController())->chkAliases();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function jump()
    {
        $catid = $this->app->getInput()->getInt('catid', 0);

        // A list in the request is no category.
        if (\is_array($catid)) {
            $catid = 0;
        }

        if (!$catid) {
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=category&layout=list', false));
        } else {
            $this->setRedirect(KunenaRoute::_("index.php?option=com_kunena&view=category&catid={$catid}", false));
        }
    }

    /**
     * The options of the forum jump, as JSON (forumjump.js loads them: the page has only "Forum top" and the chosen category).
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function jumpoptions(): void
    {
        $me      = KunenaUserHelper::getMyself();
        $config  = KunenaFactory::getConfig();
        $options = [];

        // None where the forum shows no page: offline for all but the administrators, or for the registered users only.
        if ((!$config->boardOffline || $me->isAdmin()) && (!$config->regOnly || $me->exists())) {
            $options = Kunenaforum::jumpOptions();
        }

        header('Content-type: application/json');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        if (ob_get_length()) {
            ob_end_clean();
        }

        echo json_encode($options);

        jexit();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function markread()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $catid    = $this->app->getInput()->getInt('catid', 0);
        $children = $this->app->getInput()->getBool('children', 0);

        // A visitor has no read marks (the button is for the users): "all categories" told him that the session could not be saved.
        if (!KunenaFactory::getSession()->userid) {
            $this->setRedirectBack();

            return;
        }

        if (!$catid) {
            // All categories
            $session = KunenaFactory::getSession();
            $session->markAllCategoriesRead();

            if (!$session->save()) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_SESSION_SAVE_FAILED'), 'error');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_GEN_ALL_MARKED'), 'success');
            }
        } else {
            // One category
            $category = KunenaCategoryHelper::get($catid);

            try {
                $category->tryAuthorise('read');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            $session = KunenaFactory::getSession();

            if ($session->userid) {
                // With the channels of the category which the user reads: their topics are in the list of the category, and they
                // stayed new after "Mark Topics Read" (and in the count of the new topics of the category in the index).
                $categories = [$category->id => $category] + $category->getChannels();

                if ($children) {
                    // Include all levels of child categories.
                    $categories += $category->getChildren(-1);
                }

                // Mark all unread topics in selected categories as read.
                KunenaCategoryUserHelper::markRead(array_keys($categories));

                // The message of one category for its channels too: the children are what makes it more.
                if ($children && \count($categories) > 1) {
                    $this->app->enqueueMessage(Text::_('COM_KUNENA_GEN_ALL_MARKED'), 'success');
                } else {
                    $this->app->enqueueMessage(Text::_('COM_KUNENA_GEN_FORUM_MARKED'), 'success');
                }
            }
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function subscribe()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $category = KunenaCategoryHelper::get($this->app->getInput()->getInt('catid', 0));

        try {
            // The rules of the action (category subscriptions switched off, banned, a section), not only the right to read.
            $category->tryAuthorise('subscribe');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->me->exists()) {
            $success = $category->subscribe(true);

            if ($success) {
                // The subcategories are included, each one only when the user may subscribe to it.
                $count = KunenaCategoryHelper::subscribe(array_keys($category->getSubscribableChildren($this->me)), true, $this->me);

                // The message is printed as html: the name of the category is text in it (as in the messages of delete()).
                $name = htmlspecialchars((string) $category->name, ENT_QUOTES, 'UTF-8');

                if ($count > 0) {
                    $this->app->enqueueMessage(Text::plural('COM_KUNENA_CATEGORY_USER_SUBCRIBED_WITH_CHILDREN', $count, $name), 'success');
                } else {
                    $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_CATEGORY_USER_SUBCRIBED', $name), 'success');
                }
            }
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function unsubscribe()
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $me = KunenaUserHelper::getMyself();

        // Without a user id the current user is meant (userid 0 would be the guest).
        $userid = $this->app->getInput()->getInt('userid', 0) ?: $me->userid;

        $catid  = $this->app->getInput()->getInt('catid', 0);
        $catids = $catid
            ? [$catid]
            : array_keys($this->app->getInput()->get('categories', [], 'array'));
        $catids = ArrayHelper::toInteger($catids);

        $categories = KunenaCategoryHelper::getCategories($catids);

        foreach ($categories as $category) {
            try {
                $category->tryAuthorise('read');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                continue;
            }

            // Only moderators of the category may remove the subscription of another user.
            if ($userid != $me->userid && !$me->isModerator($category)) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');

                continue;
            }

            if ($this->me->exists()) {
                $success = $category->subscribe(0, $userid);

                // The message is printed as html: the name of the category is text in it.
                $name = htmlspecialchars((string) $category->name, ENT_QUOTES, 'UTF-8');

                // Not unsubscribed (the save failed, its error is shown): no message of success. The own unsubscribe which
                // failed said "You have unsubscribed the user from the category".
                if (!$success) {
                    continue;
                }

                if ($userid == $me->userid) {
                    $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_GEN_CATEGORY_NAME_UNSUBCRIBED', $name), 'success');
                } else {
                    $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_CATEGORY_NAME_MODERATOR_UNSUBCRIBED_USER', $name), 'success');
                }
            }
        }

        $this->setRedirectBack();
    }
}
