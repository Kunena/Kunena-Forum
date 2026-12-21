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
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserScope;

/**
 * Kunena Category Controller
 *
 * @since   Kunena 2.0
 */
class CategoryController extends CategoriesController
{
    /**
     * The tasks which change the forum: refused in read-only mode (KunenaController::execute()).
     *
     * @var     string[]
     * @since   Kunena 7.1.4
     */
    protected array $readOnlyRefusedTasks = [
        'save', 'delete', 'subscribe', 'batchcategories', 'lock', 'unlock', 'review', 'unreview', 'allowanonymous', 'denyanonymous',
        'allowpolls', 'denypolls', 'publish', 'unpublish', 'saveorder', 'saveorderajax', 'orderup', 'orderdown', 'archive', 'trash',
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
     * @param   null  $key     key
     * @param   null  $urlVar  url var
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public function save($key = null, $urlVar = null)
    {
        $catid = $this->app->getInput()->post->getInt('catid', 0);

        $controller = new AdminCategoryController();
        $controller->save();

        $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=category&catid=' . $catid, false));
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     * @throws  null
     */
    public function jump()
    {
        $catid = $this->app->getInput()->getInt('catid', 0);

        if (!$catid) {
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=category&layout=list', false));
        } else {
            $this->setRedirect(KunenaRoute::_("index.php?option=com_kunena&view=category&catid={$catid}", false));
        }
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  null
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
                $categories = [$category->id => $category];

                if ($children) {
                    // Include all levels of child categories.
                    $categories += $category->getChildren(-1);
                }

                // Mark all unread topics in selected categories as read.
                KunenaCategoryUserHelper::markRead(array_keys($categories));

                if (\count($categories) > 1) {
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
     * @throws  null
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
            $category->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->me->exists()) {
            $success = $category->subscribe(1);

            if ($success) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_CATEGORY_USER_SUBCRIBED', $category->name), 'success');
            }
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws  null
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

        $userid = $this->app->getInput()->getInt('userid');

        // The subscriptions of oneself, and a moderator those of anybody: the id of the request is not enough.
        if (!KunenaUserScope::mayActFor((int) $me->userid, (bool) $me->isModerator(), $userid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        $userid = (int) $userid > 0 ? (int) $userid : (int) $me->userid;

        $catid  = $this->app->getInput()->getInt('catid', 0);
        $catids = $catid
            ? [$catid]
            : array_keys($this->app->getInput()->get('categories', [], 'post'));
        $catids = ArrayHelper::toInteger($catids);

        $categories = KunenaCategoryHelper::getCategories($catids);

        foreach ($categories as $category) {
            try {
                $category->tryAuthorise('read');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            if ($this->me->exists()) {
                $success = $category->subscribe(0, $userid);

                if ($success && $userid == $me->userid) {
                    $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_GEN_CATEGORY_NAME_UNSUBCRIBED', $category->name), 'success');
                } else {
                    $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_CATEGORY_NAME_MODERATOR_UNSUBCRIBED_USER', $category->name), 'success');
                }
            }
        }

        $this->setRedirectBack();
    }
}
