<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Controller;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaUserCleanup;
use Kunena\Forum\Libraries\User\KunenaAccountActionPolicy;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena Users Controller
 *
 * @since   Kunena 2.0
 */
class UsersController extends KunenaController
{
    /**
     * @var    string  The prefix to use with controller messages.
     * @since  1.6
     */
    protected mixed $textPrefix = 'COM_KUNENA_USERS';

    /**
     * @var     null|string
     * @since   Kunena 6.0
     */
    protected mixed $baseurl = null;

    /**
     * Constructor.
     *
     * @param   array  $config  An optional associative array of configuration settings.
     *
     * @throws Exception
     * @since   Kunena 2.0
     *
     * @see     KunenaController
     */

    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->baseurl = 'administrator/index.php?option=com_kunena&view=users';
    }

    /**
     * Proxy for getModel.
     *
     * @param   string  $name    The model name. Optional.
     * @param   string  $prefix  The class prefix. Optional.
     * @param   array   $config  Configuration array for model. Optional.
     *
     * @return  object  The model.
     *
     * @since   1.6
     */
    public function getModel($name = 'User', $prefix = 'Administrator', $config = ['ignore_request' => true]): object
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * Edit the user
     *
     * @return  boolean|void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function edit()
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return false;
        }

        $cid    = $this->input->get('cid', [], 'array');
        $cid    = ArrayHelper::toInteger($cid, []);
        $userid = array_shift($cid);

        if ($userid <= 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return false;
        }

        $this->app->setUserState('kunena.user.userid', $userid);

        $this->setRedirect(Route::_("index.php?option=com_kunena&view=user&layout=edit&userid={$userid}", false));
    }

    /**
     * Trash menu
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function trashusermessages(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        // A text in the request is the id 0: no user (the messages of all the users were trashed or moved).
        $cid = array_filter(ArrayHelper::toInteger($cid, []), static fn (int $id): bool => $id > 0);

        $failed = false;

        if ($cid) {
            foreach ($cid as $id) {
                // All the messages of the user, the ones which wait for approval too (only the published ones were trashed: one
                // approval of the queue published the others of a spammer).
                $messages = KunenaUserCleanup::messages($id, ['recent', 'unapproved']);

                foreach ($messages as $mes) {
                    // A message which cannot be saved (an imported one without a text) is told, and the other ones are trashed: the task
                    // stopped at it with an error page, and the rest of the posts stayed in the forum.
                    try {
                        if (!$mes->publish(KunenaForum::DELETED)) {
                            throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED'));
                        }
                    } catch (Exception $e) {
                        $this->app->enqueueMessage($e->getMessage(), 'error');
                        $failed = true;
                    }
                }
            }
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$failed) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_USERMES_TRASHED_DONE'), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Move
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function move(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        // A text in the request is the id 0: no user (the messages of all the users were trashed or moved).
        $cid = array_filter(ArrayHelper::toInteger($cid, []), static fn (int $id): bool => $id > 0);

        if (empty($cid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->app->setUserState('kunena.usermove.userids', $cid);

        $this->setRedirect(Route::_("index.php?option=com_kunena&view=user&layout=move", false));
    }

    /**
     * Logout the user
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function logout(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid, []);

        // Every user which is checked (the button of the toolbar takes a list): only the first one was logged out, and the message
        // said that all were.
        $done = 0;

        foreach (array_unique($cid) as $id) {
            // The user has to be there: the logout of a number which is no user is an error of the actions log of Joomla.
            if ($id <= 0 || !Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $id)->id) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');

                continue;
            }

            if (!$this->accountActionAllowed(KunenaAccountActionPolicy::LOGOUT, (int) $id)) {
                continue;
            }

            $this->app->logout((int) $id, ['clientid' => 0]);
            $done++;
        }

        if (!$cid) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
        }

        if ($done) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_USER_LOGOUT_DONE'), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * The profile of the forum of a user of Joomla, made when he has none yet: the users who were on the site before the forum was
     * installed, and who never visited it, have no row, and the moderator rights, a ban and a block refused them ("not a user",
     * "failed"), while the batch of the moderators said "done".
     *
     * @param   KunenaUser  $user  The user.
     *
     * @return  KunenaUser
     *
     * @since   Kunena 8.0
     * @throws  Exception
     */
    protected function withProfile(KunenaUser $user): KunenaUser
    {
        if (!$user->exists() && (int) $user->userid > 0) {
            $user->save();
        }

        return $user;
    }

    /**
     * May the administrator do this to the account? Having the right to manage Kunena is not the right to manage the users of
     * the site: these tasks block an account of Joomla, end its sessions or ban it, so they need the right of com_users, they are
     * not for an own account, and only a Super User touches a Super User (see KunenaAccountActionPolicy). The reason of a
     * refusal is shown.
     *
     * @param   string   $action    One of the constants of KunenaAccountActionPolicy.
     * @param   integer  $targetId  The account.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     * @throws  Exception
     */
    protected function accountActionAllowed(string $action, int $targetId): bool
    {
        $me     = $this->app->getIdentity();
        $target = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($targetId);

        $reason = KunenaAccountActionPolicy::refusal(
            $action,
            (int) $me->id,
            $targetId,
            (bool) $target->authorise('core.admin'),
            KunenaUserHelper::get($targetId)->isAdmin(),
            (bool) $me->authorise('core.admin'),
            static fn (string $right): bool => (bool) $me->authorise($right, 'com_users')
        );

        if ($reason === null) {
            return true;
        }

        if ($reason === KunenaAccountActionPolicy::SELF) {
            $message = Text::_('COM_KUNENA_LIB_USER_BAN_ERROR_YOURSELF');
        } elseif ($reason === KunenaAccountActionPolicy::ADMIN) {
            $message = Text::sprintf('COM_KUNENA_LIB_USER_BAN_ERROR_ADMIN', KunenaUserHelper::get($targetId)->getName());
        } else {
            $message = Text::_('JERROR_ALERTNOAUTHOR');
        }

        $this->app->enqueueMessage($message, 'error');

        return false;
    }

    /**
     * Remove the user
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function remove(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // The account of Joomla is deleted too: that is for those who may delete users in Joomla, not for every user of the
        // backend of the forum.
        if (!$this->app->getIdentity()->authorise('core.delete', 'com_users')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        $cid = ArrayHelper::toInteger($cid, []);

        if (empty($cid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $users = KunenaUserHelper::loadUsers($cid);

        $my        = $this->app->getIdentity();
        $usernames = [];

        foreach ($users as $user) {
            if ($my->id == $user->userid) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_ERROR_CANNOT_DELETE_YOURSELF'), 'error');
                continue;
            }

            $instance = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($user->userid);

            if ($instance->authorise('core.admin')) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_ERROR_CANNOT_DELETE_ADMINS'), 'error');
                continue;
            }

            // The account of Joomla is deleted, and with it the data of the forum (the system plugin, on onUserAfterDelete). The
            // profile of the forum was deleted first: when the delete of the account failed, the account stayed without it, and
            // the ban (a column of the profile) was lifted.
            $jresult = $instance->delete();

            if (!$jresult) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_USER_DELETE_JOOMLA_USER_TABLE_FAILED', $user->userid), 'error');
                continue;
            }

            KunenaAccess::getInstance()->clearCache();

            $usernames[] = $user->username;
        }

        if (!empty($usernames)) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_USER_DELETE_DONE_SUCCESSFULLY', implode(', ', $usernames)), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Ban
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function ban(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid    = $this->input->get('cid', [], 'array');
        $cid    = ArrayHelper::toInteger($cid, []);
        $userid = array_shift($cid);

        if ($userid <= 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->accountActionAllowed(KunenaAccountActionPolicy::BAN, (int) $userid)) {
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->withProfile(KunenaUserHelper::get((int) $userid));
        $ban = KunenaBan::getInstanceByUserid($userid, true);

        // A user who is banned already stays banned: the list gives this task to the users who are not, so it comes here again only
        // from a page which was not reloaded or a second click, and it lifted the ban (with the message that the user was banned).
        if ($ban->id) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_BANNED_DONE'), 'success');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $ban->ban($userid);

        $message = Text::_('COM_KUNENA_USER_BANNED_DONE');

        try {
            $ban->save();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->app->enqueueMessage($message, 'success');

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Unban
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function unban(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid    = $this->input->get('cid', [], 'array');
        $cid    = ArrayHelper::toInteger($cid, []);
        $userid = array_shift($cid);

        if ($userid <= 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->accountActionAllowed(KunenaAccountActionPolicy::UNBAN, (int) $userid)) {
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $ban = KunenaBan::getInstanceByUserid($userid, true);

        $message = Text::_('COM_KUNENA_USER_UNBAN_DONE');

        // Lift the active ban; without one there is nothing to lift (a new ban here banned the user for ever).
        if ($ban->id) {
            $ban->setExpiration(new Date());

            try {
                $ban->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        }

        $this->app->enqueueMessage($message, 'success');

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Set a user as global moderator, works only if you are an admin
     *
     * @return  void
     *
     * @since   Kunena 5.1
     */
    public function moderate(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $modCatids = $this->input->get('catid', [], 'array');
        $modCatids = ArrayHelper::toInteger($modCatids);

        $cid    = $this->input->get('cid', [], 'array');
        $cid    = ArrayHelper::toInteger($cid);
        $userid = array_shift($cid);

        if ($userid <= 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Without categories (the icon of the user list) only the global moderator role is granted. Category 0 is that role,
        // which only a forum administrator may grant.
        if ((!$modCatids || \in_array(0, $modCatids, true)) && !$this->me->isAdmin()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $user = $this->withProfile(KunenaUserHelper::get($userid));

        if ($modCatids) {
            $success = $this->setModerate($user, $modCatids);
        } else {
            $success = KunenaAccess::getInstance()->setModerator(null, $user, true);
        }

        if ($success) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_MODERATE_DONE'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_MODERATE_FAILED'), 'error');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Set moderator rights on the user given
     *
     * @param   KunenaUser  $user       user
     * @param   array       $modCatids  modCatids
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 5.1
     */
    protected function setModerate(KunenaUser $user, array $modCatids): bool
    {
        // Update moderator rights
        $categories = KunenaCategoryHelper::getCategories(false, false, 'admin');

        foreach ($categories as $category) {
            $category->setModerator($user, \in_array($category->id, $modCatids, true));
        }

        // Global moderator is a special case
        if (KunenaUserHelper::getMyself()->isAdmin()) {
            KunenaAccess::getInstance()->setModerator(null, $user, \in_array(0, $modCatids, true));
        }

        return true;
    }

    /**
     * Unmoderate
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 5.1
     */
    public function unmoderate(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid    = $this->input->get('cid', [], 'array');
        $cid    = ArrayHelper::toInteger($cid);
        $userid = array_shift($cid);

        if ($userid <= 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $user    = KunenaUserHelper::get($userid);
        $access  = KunenaAccess::getInstance();
        $success = true;

        // Collect the categories first: every change clears the role cache. Category 0 is the global moderator role.
        $catids = array_keys($access->getModeratorStatus($user));

        // Only a forum administrator may take the global moderator role away.
        if (\in_array(0, $catids, true) && !$this->me->isAdmin()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        foreach ($catids as $catid) {
            $category = $catid ? KunenaCategoryHelper::get($catid) : null;
            $success  = $access->setModerator($category, $user, false) && $success;
        }

        if ($success) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_UNMODERATE_DONE'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_MODERATE_FAILED'), 'error');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Block
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function block()
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid    = $this->input->get('cid', [], 'array');
        $cid    = ArrayHelper::toInteger($cid, []);
        $userid = array_shift($cid);

        if ($userid <= 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->accountActionAllowed(KunenaAccountActionPolicy::BLOCK, (int) $userid)) {
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->withProfile(KunenaUserHelper::get((int) $userid));
        $ban = KunenaBan::getInstanceByUserid($userid, true);

        if (!$ban->id) {
            $ban->ban($userid, null, 1);
        } elseif (!$ban->blocked) {
            // A banned user gets the block button: the ban becomes a block (lifting it here unbanned the user instead).
            $ban->blocked = 1;
        } else {
            // Blocked already (a page which was not reloaded, a second click): the block stays, it was lifted here.
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_BLOCKED_DONE'), 'success');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $message = Text::_('COM_KUNENA_USER_BLOCKED_DONE');

        try {
            $ban->save();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->app->enqueueMessage($message, 'success');

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Unblock
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function unblock(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid    = $this->input->get('cid', [], 'array');
        $cid    = ArrayHelper::toInteger($cid, []);
        $userid = array_shift($cid);

        if ($userid <= 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->accountActionAllowed(KunenaAccountActionPolicy::UNBLOCK, (int) $userid)) {
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $ban = KunenaBan::getInstanceByUserid($userid, true);

        $message = Text::_('COM_KUNENA_USER_UNBLOCK_DONE');

        // Lift the active block; without one there is nothing to lift (a new block here blocked the user for ever). A ban which does
        // not block is not lifted here (as block() tells them apart): a banned user whose account is blocked in Joomla got this button,
        // and his ban was lifted while the account stayed blocked.
        if ($ban->id && (int) $ban->blocked === 1) {
            $ban->setExpiration(new Date());

            try {
                $ban->save();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        } else {
            // An account blocked in Joomla (waiting for its activation, or blocked in the users of Joomla) has no block of the forum
            // to lift: the forum leaves it as it is, and said "User has been activated".
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_UNBLOCK_NOTHING'), 'warning');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->app->enqueueMessage($message, 'success');

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Batch Moderators
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function batchmoderators(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid    = $this->input->get('cid', [], 'array');
        $cid    = ArrayHelper::toInteger($cid, []);
        $catids = $this->input->get('catid', [], 'array');
        $catids = ArrayHelper::toInteger($catids, []);

        if (empty($cid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USERS_BATCH_NO_USERS_SELECTED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (empty($catids)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USERS_BATCH_NO_CATEGORIES_SELECTED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Update moderator rights
        $categories = KunenaCategoryHelper::getCategories(false, false, 'admin');
        $users      = KunenaUserHelper::loadUsers($cid);

        $failed = false;

        foreach ($users as $user) {
            $this->withProfile($user);

            foreach ($categories as $category) {
                if (\in_array($category->id, $catids)) {
                    $failed = !$category->setModerator($user, true) || $failed;
                }
            }

            // Global moderator is a special case
            if ($this->me->isAdmin() && \in_array(0, $catids)) {
                $failed = !KunenaAccess::getInstance()->setModerator(0, $user, true) || $failed;
            }
        }

        // A right which was not given is said: the message said "done" for every user.
        if ($failed) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_MODERATE_FAILED'), 'error');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USERS_SET_MODERATORS_DONE'), 'success');
        }
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to just redirect to main manager in case of use of cancel button
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function cancel(): void
    {
        $this->app->redirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Remove categories subscriptions for the users selected
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function removecatsubscriptions(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        // A text in the request is the id 0: no user.
        $cid = array_filter(ArrayHelper::toInteger($cid, []), static fn (int $id): bool => $id > 0);

        if (empty($cid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        foreach ($cid as $userid) {
            $query = $this->db->createQuery();
            $query->update($this->db->quoteName('#__kunena_user_categories'))
                ->set($this->db->quoteName('subscribed') . ' = 0')
                ->where($this->db->quoteName('user_id') . ' = ' . $userid);
            $this->db->setQuery($query);

            try {
                $this->db->execute();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_USERS_REMOVE_CAT_SUBSCRIPTIONS_DONE'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Remove topics subscriptions for the users selected
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function removetopicsubscriptions(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cid = $this->input->get('cid', [], 'array');
        // A text in the request is the id 0: no user.
        $cid = array_filter(ArrayHelper::toInteger($cid, []), static fn (int $id): bool => $id > 0);

        if (empty($cid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        foreach ($cid as $userid) {
            $query = $this->db->createQuery();
            $query->update($this->db->quoteName('#__kunena_user_topics'))
                ->set($this->db->quoteName('subscribed') . ' = 0')
                ->where($this->db->quoteName('user_id') . ' = ' . $userid);
            $this->db->setQuery($query);

            try {
                $this->db->execute();
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_USERS_REMOVE_TOPIC_SUBSCRIPTIONS_DONE'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Subscribe the users to the selected categories
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function subscribeuserstocategories(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $userids = $this->input->get('cid', [], 'array');
        $userids = ArrayHelper::toInteger($userids);
        // The list of its dialog (catid[] is the list of the moderators, in the same form).
        $catids  = $this->input->get('subscribe_catid', [], 'array');
        $catids  = ArrayHelper::toInteger($catids);

        if (empty($userids)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USERS_BATCH_NO_USERS_SELECTED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $categories = $catids ? KunenaCategoryHelper::getCategories($catids) : [];
        $done       = false;

        if (empty($categories)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USERS_BATCH_NO_CATEGORIES_SELECTED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        foreach ($userids as $userid) {
            if ($userid <= 0) {
                continue;
            }

            // A user of the site who never opened the forum has no profile of the forum (the list shows him): the save of the
            // subscription refused him, as the other tasks of the list did before they made the profile.
            $this->withProfile(KunenaUserHelper::get($userid));

            foreach ($categories as $category) {
                $done = $category->subscribe(true, $userid) || $done;
            }
        }

        // Nobody was subscribed (an unknown user or category): the reason is shown, not "done".
        if ($done) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USERS_ADD_CATEGORIES_SUBSCRIPTIONS_DONE'), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }
}
