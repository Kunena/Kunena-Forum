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

namespace Kunena\Forum\Administrator\Controller\Tools;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaBanReview;
use Kunena\Forum\Libraries\Tools\KunenaInactiveUsers;
use Kunena\Forum\Libraries\Tools\KunenaProfileSpam;
use Kunena\Forum\Libraries\Tools\KunenaRankLadder;
use Kunena\Forum\Libraries\Tools\KunenaSubscriberAddresses;
use Kunena\Forum\Libraries\Tools\KunenaSubscriptions;
use Kunena\Forum\Libraries\Tools\KunenaThankyouRings;
use Kunena\Forum\Libraries\Tools\KunenaTokenRestore;
use Kunena\Forum\Libraries\Tools\KunenaUserCleanup;
use Kunena\Forum\Libraries\Tools\KunenaUserExport;
use Kunena\Forum\Libraries\Tools\KunenaUserMerge;
use Kunena\Forum\Libraries\Tools\KunenaWarningsOverview;
use Kunena\Forum\Libraries\User\KunenaAccountActionPolicy;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserName;
use RuntimeException;
use Throwable;

/**
 * The tools for the users. A part of the ToolsController.
 *
 * @psalm-require-extends FormController
 *
 * @since   Kunena 8.0
 */
trait ToolsUsersTrait
{
    /**
     * Sync Users
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function syncUsers(): void
    {
        $userAdd     = $this->input->getBool('userAdd', 0);
        $userDel     = $this->input->getBool('userDel', 0);
        $userRename  = $this->input->getBool('userRename', 0);
        $userDelLife = $this->input->getBool('userDelLife', 0);

        $db = Factory::getContainer()->get('DatabaseDriver');

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if ($userAdd) {
            // Create a SELECT query to get the users that need to be added
            $selectQuery = $db->createQuery();
            $selectQuery->select($db->quoteName('ju.id') . ' AS ' . $db->quoteName('userid'))
                ->select('1 AS ' . $db->quoteName('showOnline'))
                ->select(KunenaUser::getDefaultBirthdateChoice() . ' AS ' . $db->quoteName('displayAgeBirthdate'))
                ->from($db->quoteName('#__users', 'ju'))
                ->join('LEFT', $db->quoteName('#__kunena_users', 'ku') . ' ON ' . $db->quoteName('ku.userid') . '=' . $db->quoteName('ju.id'))
                ->where($db->quoteName('ku.userid') . ' IS NULL');

            // Create the INSERT query using the SELECT query
            $query = $db->createQuery();
            $query->insert($db->quoteName('#__kunena_users'))
                ->columns([$db->quoteName('userid'), $db->quoteName('showOnline'), $db->quoteName('displayAgeBirthdate')])
                ->values($selectQuery);
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }

            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_SYNC_USERS_ADD_DONE', $db->getAffectedRows()), 'success');
        }

        if ($userDel) {
            // The profiles of the forum whose user of Joomla no longer exists. MySQL refuses a subquery on the table of the DELETE,
            // not one on another table.
            $users = $db->createQuery()->select($db->quoteName('id'))->from($db->quoteName('#__users'));
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__kunena_users'))
                    ->where($db->quoteName('userid') . ' NOT IN (' . $users . ')')
            );

            try {
                $db->execute();
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }

            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_SYNC_USERS_DELETE_DONE', $db->getAffectedRows()), 'success');
        }

        if ($userDelLife) {
            // Lifetime bans are stored with the maximum expiration date; temporary bans must be kept. Only the members whose Joomla
            // account is blocked are deleted, the account and the profile: the profiles of all the members banned for life were
            // deleted, also of those whose account stays (a ban of the forum does not block it), and the ban is in the profile.
            $query = $db->createQuery()
                ->select($db->quoteName('ku.userid'))
                ->from($db->quoteName('#__kunena_users', 'ku'))
                ->innerJoin($db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('ku.userid'))
                ->where($db->quoteName('ku.banned') . ' = ' . $db->quote('9999-12-31 23:59:59'))
                ->where($db->quoteName('u.block') . ' = 1');
            $db->setQuery($query);

            try {
                $lifeBanned = array_map('intval', (array) $db->loadColumn());
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }

            $deleted = 0;

            // Each account is deleted by Joomla, for who may delete it (the right to delete the users, never himself nor a Super
            // User: KunenaAccountActionPolicy), as the other deletes of accounts do. The rows were deleted with SQL by any manager
            // of the forum, a Super User too, and the clean-up of the delete (of Joomla, and of the forum: his subscriptions,
            // roles, sessions...) never ran.
            foreach ($lifeBanned as $id) {
                if ($this->accountActionRefusal(KunenaAccountActionPolicy::REMOVE, $id) !== null) {
                    continue;
                }

                $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($id);

                if ($user->id && $user->delete()) {
                    $deleted++;
                }
            }

            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_SYNC_USERS_DELETE_DONE', $deleted), 'success');
        }

        if ($userRename) {
            try {
                $affectedRows = $this->renameAuthors($db);
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }

            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_SYNC_USERS_RENAME_DONE', $affectedRows), 'success');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * The names of the authors in their messages and topics: the name which a new post stores (the name which the forum shows, by
     * the configuration and the choice of the user, the nickname, and their fallbacks). The tool took the username for "nickname"
     * (the logins of all the authors were shown in their posts) and the real name, also an empty one, for the other choices.
     *
     * @param   DatabaseInterface  $db  The database.
     *
     * @return  integer  The rows which were changed.
     *
     * @throws  RuntimeException
     * @since   Kunena 8.0
     */
    protected function renameAuthors(DatabaseInterface $db): int
    {
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('userid'))
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('userid') . ' > 0');
        $ids   = array_map('intval', (array) $db->setQuery($query)->loadColumn());
        $rows  = 0;

        foreach (array_chunk($ids, 500) as $chunk) {
            KunenaUserHelper::loadUsers($chunk);
            KunenaUserName::preload($chunk);

            $names = [];

            foreach ($chunk as $id) {
                $user = KunenaUserHelper::get($id);

                // An account which is gone keeps the name of its posts.
                if ((string) $user->username !== '') {
                    // Cut to the size of the columns, as the save of a post does (TableKunenaMessages): one long name stopped the tool.
                    $names[$id] = mb_strcut((string) KunenaUserName::get($user), 0, 255, 'UTF-8');
                }
            }

            if (!$names) {
                continue;
            }

            foreach ([['#__kunena_messages', 'name', 'userid'], ['#__kunena_topics', 'first_post_guest_name', 'first_post_userid'], ['#__kunena_topics', 'last_post_guest_name', 'last_post_userid']] as [$table, $column, $key]) {
                $case = 'CASE ' . $db->quoteName($key);

                foreach ($names as $id => $name) {
                    $case .= ' WHEN ' . (int) $id . ' THEN ' . $db->quote($name);
                }

                $query = $db->createQuery()
                    ->update($db->quoteName($table))
                    ->set($db->quoteName($column) . ' = ' . $case . ' END')
                    ->where($db->quoteName($key) . ' IN (' . implode(',', array_keys($names)) . ')');
                $db->setQuery($query)->execute();
                $rows += $db->getAffectedRows();
            }
        }

        return $rows;
    }

    /**
     * Cleans up a user in one step (tool "Clean up a user"): his messages, attachments, profile and account.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function cleanupUser(): void
    {
        $userid = $this->input->post->getInt('userid', 0);

        if (!$this->toolAllowed('usercleanup&userid=' . $userid)) {
            return;
        }

        $options = KunenaUserCleanup::options($this->input->post->getArray());

        if (!KunenaUserCleanup::hasAction($options)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_USERCLEANUP_NOTHING_CHOSEN'), 'warning');

            return;
        }

        if (!KunenaUserCleanup::summary($userid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');

            return;
        }

        $action = $options['account'] === KunenaUserCleanup::ACCOUNT_BLOCK ? KunenaAccountActionPolicy::BLOCK : KunenaAccountActionPolicy::BAN;

        if (!$this->accountActionAllowed($action, $userid)) {
            return;
        }

        $done = KunenaUserCleanup::apply($userid, $options);

        if ($options['messages'] !== KunenaUserCleanup::MESSAGES_KEEP) {
            $key = $options['messages'] === KunenaUserCleanup::MESSAGES_DELETE ? 'COM_KUNENA_TOOLS_USERCLEANUP_N_DELETED' : 'COM_KUNENA_TOOLS_USERCLEANUP_N_TRASHED';
            $this->app->enqueueMessage(Text::plural($key, $done['messages']), 'success');
        }

        if ($options['attachments']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_USERCLEANUP_N_ATTACHMENTS', $done['attachments']), 'success');
        }

        if ($options['profile']) {
            $this->app->enqueueMessage(
                Text::_($done['profile'] ? 'COM_KUNENA_TOOLS_USERCLEANUP_PROFILE_DONE' : 'COM_KUNENA_TOOLS_USERCLEANUP_PROFILE_FAILED'),
                $done['profile'] ? 'success' : 'warning'
            );
        }

        if ($options['account'] !== KunenaUserCleanup::ACCOUNT_KEEP) {
            $ok = $done['account'] === $options['account'];
            $this->app->enqueueMessage(
                Text::_($ok ? ($options['account'] === KunenaUserCleanup::ACCOUNT_BLOCK ? 'COM_KUNENA_USER_BLOCKED_DONE' : 'COM_KUNENA_USER_BANNED_DONE') : 'COM_KUNENA_TOOLS_USERCLEANUP_ACCOUNT_FAILED'),
                $ok ? 'success' : 'warning'
            );
        }
    }

    /**
     * Moves everything of one user to another one (tool "Merge users").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function mergeUsers(): void
    {
        $from = $this->input->post->getInt('from', 0);
        $into = $this->input->post->getInt('into', 0);

        if (!$this->toolAllowed('mergeusers&from=' . $from . '&into=' . $into)) {
            return;
        }

        $error = KunenaUserMerge::check($from, $into);

        if ($error === null && (!KunenaUserCleanup::summary($from) || !KunenaUserCleanup::summary($into))) {
            $error = 'COM_KUNENA_PROFILE_NO_USER';
        }

        if ($error !== null) {
            $this->app->enqueueMessage(Text::_($error), 'error');

            return;
        }

        $block = (bool) $this->input->post->getInt('block', 0);

        if (
            !$this->accountActionAllowed(KunenaAccountActionPolicy::REMOVE, $from)
            || ($block && !$this->accountActionAllowed(KunenaAccountActionPolicy::BLOCK, $from))
        ) {
            return;
        }

        try {
            $moved = KunenaUserMerge::merge($from, $into);
        } catch (Throwable $e) {
            // Any failure, as merge() rolls back on any (an error of PHP was a page of error instead of this message).
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_MERGE_FAILED', $e->getMessage()), 'error');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_MERGE_N_MOVED', array_sum($moved)), 'success');

        if ($block) {
            $done = KunenaUserCleanup::apply($from, KunenaUserCleanup::options(['account' => KunenaUserCleanup::ACCOUNT_BLOCK]));
            $this->app->enqueueMessage(
                Text::_($done['account'] === KunenaUserCleanup::ACCOUNT_BLOCK ? 'COM_KUNENA_USER_BLOCKED_DONE' : 'COM_KUNENA_TOOLS_USERCLEANUP_ACCOUNT_FAILED'),
                $done['account'] === KunenaUserCleanup::ACCOUNT_BLOCK ? 'success' : 'warning'
            );
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl . '&layout=mergeusers', false));
    }

    /**
     * Puts the tokens of the build back in the files of a git clone which an installed package overwrote through the links of
     * the site (tool "Restore the build tokens", for the developers).
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function restoreTokens(): void
    {
        if (!$this->toolAllowed('restoretokens')) {
            return;
        }

        if (!KunenaForum::isDev()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return;
        }

        $result = KunenaTokenRestore::apply(KunenaTokenRestore::linkedFolders());

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_TOKENS_N_RESTORED', $result['restored']), 'success');

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_TOKENS_N_FAILED', $result['failed']), 'warning');
        }
    }

    /**
     * The users whose username, name or e-mail contains the text, as JSON: the suggestions of the user fields of the tools.
     * Only the id, the username and the name leave the server.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function searchUsers(): void
    {
        $users = [];
        $code  = 200;

        if (!Session::checkToken('get')) {
            $code = 403;
        } elseif (!$this->app->getIdentity()->authorise('core.manage', 'com_kunena')) {
            $code = 403;
        } else {
            $search = trim($this->input->getString('search', ''));

            foreach (mb_strlen($search) >= 2 ? KunenaUserCleanup::search($search, 10) : [] as $user) {
                $users[] = ['id' => (int) $user['id'], 'username' => (string) $user['username'], 'name' => (string) $user['name']];
            }
        }

        $this->app->setHeader('status', $code, true);
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->sendHeaders();

        echo json_encode($users, JSON_UNESCAPED_UNICODE);

        $this->app->close();
    }

    /**
     * Downloads everything a user has in the forum as a ZIP (tool "User data export").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function exportUser(): void
    {
        $userid = $this->input->post->getInt('userid', 0);

        if (!$this->toolAllowed('userexport&userid=' . $userid)) {
            return;
        }

        $file = rtrim((string) $this->app->get('tmp_path', JPATH_ROOT . '/tmp'), '/\\') . '/kunena-export-' . bin2hex(random_bytes(8)) . '.zip';

        try {
            KunenaUserExport::writeOnSite($userid, $file);
        } catch (Exception $e) {
            @unlink($file);
            $this->app->enqueueMessage(Text::_($e->getMessage()), 'error');

            return;
        }

        $user = KunenaUserHelper::get($userid);
        $name = 'kunena-user-' . $userid . '-' . preg_replace('/[^a-z0-9_-]+/i', '_', (string) $user->username) . '-' . Factory::getDate()->format('Y-m-d') . '.zip';

        $this->app->setHeader('Content-Type', 'application/zip', true);
        $this->app->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"', true);
        $this->app->setHeader('Content-Length', (string) filesize($file), true);
        $this->app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $this->app->sendHeaders();

        readfile($file);
        @unlink($file);

        $this->app->close();
    }

    /**
     * Empties the fields with links of the chosen profiles (tool "Signature and profile spam").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function clearProfileSpam(): void
    {
        if (!$this->toolAllowed('profilespam&maxposts=' . $this->input->post->getInt('maxposts', 5))) {
            return;
        }

        $result = KunenaProfileSpam::clearOnSite(ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array')));

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_PROFILESPAM_N_CLEARED', $result['cleared']), $result['cleared'] ? 'success' : 'info');

        if ($result['skipped']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_PROFILESPAM_N_SKIPPED', $result['skipped']), 'warning');
        }
    }

    /**
     * Pauses the subscriptions of the chosen users (tool "Subscriber address check").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function pauseSubscriptions(): void
    {
        if (!$this->toolAllowed('subscriberaddresses')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_ADDRESSES_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_ADDRESSES_N_PAUSED', KunenaSubscriberAddresses::pauseOnSite($ids)), 'success');
    }

    /**
     * Takes the moderator rights and the subscriptions of the chosen banned users away (tool "Ban review").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function cleanBanned(): void
    {
        if (!$this->toolAllowed('banreview')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_BANS_NONE_CHOSEN'), 'warning');

            return;
        }

        $result = KunenaBanReview::cleanOnSite($ids);

        $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_BANS_CLEANED', $result['moderator'], $result['subscriptions']), 'success');
    }

    /**
     * Removes the thanks the users of the chosen pairs gave each other (tool "Thank-you rings").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function removeThanks(): void
    {
        if (!$this->toolAllowed('thankyourings')) {
            return;
        }

        $pairs = KunenaThankyouRings::parse((array) $this->input->post->get('pairs', [], 'array'));

        if (!$pairs) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_RINGS_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_RINGS_N_REMOVED', KunenaThankyouRings::removeOnSite($pairs)), 'success');
    }

    /**
     * Bans the chosen users who reached the points of a ban (tool "Warnings overview").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function banWarned(): void
    {
        if (!$this->toolAllowed('warnings')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_WARNINGS_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_WARNINGS_N_BANNED', KunenaWarningsOverview::banOnSite($ids, time())), 'success');
    }

    /**
     * Takes the ranks which no longer exist away from the users (tool "Rank ladder check").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function resetUnknownRanks(): void
    {
        if (!$this->toolAllowed('rankladder')) {
            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_RANKS_N_RESET', KunenaRankLadder::resetUnknownOnSite()), 'success');
    }

    /**
     * Unsubscribes, blocks or deletes the inactive accounts, a batch at a time (tool "Inactive accounts").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function inactiveUsers(): void
    {
        $criteria = KunenaInactiveUsers::criteria($this->input->post->getArray(['kind' => 'cmd', 'months' => 'int']));

        if (!$this->toolAllowed('inactiveusers&kind=' . $criteria['kind'] . '&months=' . $criteria['months'])) {
            return;
        }

        $action = $this->input->post->getCmd('user_action');

        if (!\in_array($action, KunenaInactiveUsers::ACTIONS, true)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_INACTIVE_CHOOSE'), 'warning');

            return;
        }

        $policy = ['unsubscribe' => null, 'block' => KunenaAccountActionPolicy::BLOCK, 'delete' => KunenaAccountActionPolicy::REMOVE][$action];
        $result = KunenaInactiveUsers::applyOnSite(
            $criteria,
            $action,
            fn (int $id): bool => $policy === null || $this->accountActionRefusal($policy, $id) === null
        );

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_INACTIVE_N_' . strtoupper($action), $result['done']), $result['done'] ? 'success' : 'info');

        if ($result['skipped']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_INACTIVE_N_SKIPPED', $result['skipped']), 'warning');
        }

        if ($result['left']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_INACTIVE_N_LEFT', $result['left']), 'info');
        }
    }

    /**
     * Removes the subscriptions of a user, a category or a topic (tool "Subscriptions").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function unsubscribeAll(): void
    {
        // A subscription of the user chosen on the page goes back to that user.
        $userid = $this->input->post->getInt('user_id', 0);

        if (!$this->toolAllowed('subscriptionsoverview' . ($userid > 0 ? '&userid=' . $userid : ''))) {
            return;
        }

        $removed = KunenaSubscriptions::unsubscribeOnSite($this->input->post->getCmd('scope', ''), $this->input->post->getInt('id', 0), max(0, $userid));

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_SUBS_N_REMOVED', $removed), $removed ? 'success' : 'info');
    }

    /**
     * May the current user do this to the account (KunenaAccountActionPolicy)? The reason is shown when not.
     *
     * @param   string  $action    The action (KunenaAccountActionPolicy).
     * @param   int     $targetId  The user.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    private function accountActionAllowed(string $action, int $targetId): bool
    {
        $reason = $this->accountActionRefusal($action, $targetId);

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
     * Why the current user may not do this to the account (KunenaAccountActionPolicy), null when he may.
     *
     * @param   string  $action    The action (KunenaAccountActionPolicy).
     * @param   int     $targetId  The user.
     *
     * @return  string|null
     *
     * @since   Kunena 8.0
     */
    private function accountActionRefusal(string $action, int $targetId): ?string
    {
        $me     = $this->app->getIdentity();
        $target = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($targetId);

        return KunenaAccountActionPolicy::refusal(
            $action,
            (int) $me->id,
            $targetId,
            (bool) $target->authorise('core.admin'),
            KunenaUserHelper::get($targetId)->isAdmin(),
            (bool) $me->authorise('core.admin'),
            static fn (string $right): bool => (bool) $me->authorise($right, 'com_users')
        );
    }
}
