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
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaAnnouncementsReview;
use Kunena\Forum\Libraries\Tools\KunenaBrokenLinks;
use Kunena\Forum\Libraries\Tools\KunenaCategoryMerge;
use Kunena\Forum\Libraries\Tools\KunenaCategoryTransfer;
use Kunena\Forum\Libraries\Tools\KunenaDataRetention;
use Kunena\Forum\Libraries\Tools\KunenaDraftsSchedule;
use Kunena\Forum\Libraries\Tools\KunenaDuplicatePosts;
use Kunena\Forum\Libraries\Tools\KunenaFindReplace;
use Kunena\Forum\Libraries\Tools\KunenaGoneTopics;
use Kunena\Forum\Libraries\Tools\KunenaModerationQueue;
use Kunena\Forum\Libraries\Tools\KunenaPollsOverview;
use Kunena\Forum\Libraries\Tools\KunenaRatingAbuse;
use Kunena\Forum\Libraries\Tools\KunenaReactionsOverview;
use Kunena\Forum\Libraries\Tools\KunenaTopicIcons;
use Kunena\Forum\Libraries\Tools\KunenaTopicManager;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;
use Throwable;

/**
 * The tools for the topics and the posts: the clean-up, duplicates, links, polls, drafts and the queue. A part of the
 * ToolsController.
 *
 * @psalm-require-extends FormController
 *
 * @since   Kunena 8.0
 */
trait ToolsPostsTrait
{
    /**
     * Prune
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function prune(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $ids = $this->input->get('prune_forum', [], 'array');
        $ids = ArrayHelper::toInteger($ids);

        $categories = KunenaCategoryHelper::getCategories($ids, false, 'admin');

        if (!$categories) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_CHOOSEFORUMTOPRUNE'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Convert days to seconds for timestamp functions... At least one day: an empty field or a text is 0 (the default is for
        // a missing field only), so the date was now and every topic of the categories was pruned (a negative number: the future).
        $pruneDays = $this->input->getInt('pruneDays', 0);

        if ($pruneDays < 1) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_PRUNE_DAYS_INVALID'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl . '&layout=prune', false));

            return;
        }

        $pruneDate = Factory::getDate()->toUnix() - ($pruneDays * 86400);

        $trashDelete = $this->input->getInt('trashDelete', 0);

        $where   = [];
        $where[] = " AND tt.last_post_time < {$pruneDate}";

        $controlOptions = $this->input->getString('controlOptions', 0);

        if ($controlOptions == 'answered') {
            $where[] = 'AND tt.posts>1';
        } elseif ($controlOptions == 'unanswered') {
            $where[] = 'AND tt.posts=1';
        } elseif ($controlOptions == 'locked') {
            $where[] = 'AND tt.locked>0';
        } elseif ($controlOptions == 'deleted') {
            $where[] = 'AND tt.hold IN (2,3)';
        } elseif ($controlOptions == 'unapproved') {
            $where[] = 'AND tt.hold=1';
        } elseif ($controlOptions == 'shadow') {
            $where[] = 'AND tt.moved_id>0';
        } elseif ($controlOptions == 'normal') {
            $where[] = 'AND tt.locked=0';
        } elseif ($controlOptions == 'all') {
            // No filtering
            $where[] = '';
        } else {
            $where[] = 'AND 0';
        }

        // Keep sticky topics?
        if ($this->input->getInt('keepsticky', 1)) {
            $where[] = ' AND tt.ordering=0';
        }

        $where = implode(' ', $where);

        $params = [
            'where' => $where,
        ];

        $count = 0;

        // A category gives at most $limit topics at a time: when one gave that many, more are left, which a new run prunes (the
        // message said the categories were pruned, and the topics after the first 1000 stayed).
        $limit = 1000;
        $more  = false;

        foreach ($categories as $category) {
            $pruned = $trashDelete ? $category->purge($pruneDate, $params, $limit) : $category->trash($pruneDate, $params, $limit);
            $count += $pruned;
            $more   = $more || $pruned >= $limit;
        }

        if ($trashDelete) {
            $this->app->enqueueMessage(
                Text::_('COM_KUNENA_FORUMPRUNEDFOR') . " " . $pruneDays . " "
                    . Text::_('COM_KUNENA_PRUNEDAYS') . "; " . Text::_('COM_KUNENA_PRUNEDELETED') . " {$count} " . Text::_('COM_KUNENA_PRUNETHREADS'),
                'success'
            );
        } else {
            $this->app->enqueueMessage(
                Text::_('COM_KUNENA_FORUMPRUNEDFOR') . " " . $pruneDays . " "
                    . Text::_('COM_KUNENA_PRUNEDAYS') . "; " . Text::_('COM_KUNENA_PRUNETRASHED') . " {$count} " . Text::_('COM_KUNENA_PRUNETHREADS'),
                'success'
            );
        }

        if ($more) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_PRUNE_MORE_LEFT', $limit), 'warning');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Purge restatements
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function purgeReStatements(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // A tool which changes the whole forum: for the administrators of the forum, as the newer tools (toolAllowed()). The
        // token alone was asked, so a manager of the backend without that right ran it.
        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $reString = $this->input->getString('reString');

        if ($reString != null) {
            $db = Factory::getContainer()->get('DatabaseDriver');

            $starts = $db->quote($db->escape(str_replace('\\', '\\\\', $reString), true) . '%', false);
            // Not a subject which is only the text: it was left empty, and the forum refuses to save a message without a subject, so
            // nobody could approve it or move it to the trash any more.
            // By its length: LIKE finds "Re:" for "RE:" too, and TRIM(LEADING ...) alone left it, so the tool said that nothing was found.
            $purged = "TRIM(TRIM(LEADING {$db->quote($reString)} FROM SUBSTRING(subject, " . (mb_strlen($reString) + 1) . ')))';
            $query  = $db->createQuery()
                ->update($db->quoteName('#__kunena_messages'))
                ->set("subject={$purged}")
                ->where("subject LIKE {$starts}")
                ->where("{$purged} <> ''");

            // The titles of the topics too: the lists and the page of a topic show the subject of the topic, which kept the text.
            $topics = $db->createQuery()
                ->update($db->quoteName('#__kunena_topics'))
                ->set("subject={$purged}")
                ->where("subject LIKE {$starts}")
                ->where("{$purged} <> ''");

            // The messages for the search of the site (Smart Search), which kept the old subjects: not all of a large forum in one request.
            $limit = 500;
            $ids   = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__kunena_messages'))
                ->where("subject LIKE {$starts}")
                ->where("{$purged} <> ''")
                ->setLimit($limit + 1);

            try {
                $ids = (array) $db->setQuery($ids)->loadColumn();
                $db->setQuery($query)->execute();
                $count = $db->getAffectedRows();
                $db->setQuery($topics)->execute();
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }

            if ($count > 0) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_MENU_RE_PURGED', $count, $reString), 'success');

                if (\count($ids) > $limit) {
                    if (PluginHelper::isEnabled('finder', 'kunena')) {
                        $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SEARCHINDEX_INTRO'), 'info');
                    }
                } else {
                    try {
                        KunenaMessageHelper::indexAgain($ids);
                    } catch (Throwable) {
                        // The subjects are changed: the index of the search can be made again in Smart Search.
                    }
                }

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));
            } else {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_MENU_RE_PURGE_FAILED', $reString), 'error');
                $this->setRedirect(KunenaRoute::_($this->baseurl, false));
            }
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MENU_RE_PURGE_FORGOT_STATEMENT'), 'warning');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));
        }
    }

    /**
     * Clean ip
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function cleanupIP(): void
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // A tool which changes the whole forum: for the administrators of the forum, as the newer tools (toolAllowed()). The
        // token alone was asked, so a manager of the backend without that right ran it.
        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cleanupDays = trim($this->input->getString('cleanup_ip_days', ''));

        // An empty or invalid value would otherwise remove the IP of every message.
        if (!ctype_digit($cleanupDays)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_CLEANUP_IP_DAYS_REQUIRED'), 'notice');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $cleanupDays = (int) $cleanupDays;

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_messages'))
            ->set('ip=NULL')
            ->where($db->quoteName('ip') . ' IS NOT NULL');

        if ($cleanupDays) {
            $cleanDate = Factory::getDate()->toUnix() - ($cleanupDays * 86400);
            $query->where($db->quoteName('time') . ' < ' . $cleanDate);
        }

        $db->setQuery($query);

        try {
            $db->execute();
        } catch (RuntimeException $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');

            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $count = $db->getAffectedRows();

        if ($count > 0) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_CLEANUP_IP_DONE', $count), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_CLEANUP_IP_FAILED'), 'notice');
        }

        // The log of the moderation keeps the address of each action (KunenaLog): the same range is cleaned there, it kept every
        // address which the messages lost. An empty text, as an entry without an address has it: the column of a forum from Kunena 5 takes no NULL,
        // which was the error of the database there, and the addresses of the users below stayed too.
        $query = $db->createQuery()
            ->update($db->quoteName('#__kunena_logs'))
            ->set($db->quoteName('ip') . " = ''")
            ->where($db->quoteName('ip') . " <> ''");

        if ($cleanupDays) {
            $query->where($db->quoteName('time') . ' < ' . $cleanDate);
        }

        try {
            $db->setQuery($query)->execute();
        } catch (RuntimeException $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');

            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if ($logsCount = $db->getAffectedRows()) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_CLEANUP_IP_LOGS_DONE', $logsCount), 'success');
        }

        $deleteIpUsers = $this->input->getBool('deleteIpUsers', 0);

        if ($deleteIpUsers) {
            $query = $db->createQuery()
                ->update($db->quoteName('#__kunena_users'))
                ->set('ip=NULL')
                ->where($db->quoteName('ip') . ' IS NOT NULL');
            $db->setQuery($query);

            try {
                $db->execute();
            } catch (RuntimeException $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');

                $this->setRedirect(KunenaRoute::_($this->baseurl, false));

                return;
            }

            $usersCount = $db->getAffectedRows();

            if ($usersCount > 0) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_CLEANUP_IP_USERS_DONE', $usersCount), 'success');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_CLEANUP_IP_USERS_NONE'), 'notice');
            }
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Moves the chosen copies of duplicate posts to the trash (tool "Duplicate posts").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function trashDuplicates(): void
    {
        if (!$this->toolAllowed('duplicates')) {
            return;
        }

        $result = KunenaDuplicatePosts::trashOnSite(ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array')));

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_DUPLICATES_N_TRASHED', $result['trashed']), $result['trashed'] ? 'success' : 'info');

        if ($result['skipped']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_DUPLICATES_N_SKIPPED', $result['skipped']), 'warning');
        }
    }

    /**
     * Checks the next links of the posts (tool "Broken links in posts").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function checkLinks(): void
    {
        if (!$this->toolAllowed('brokenlinks')) {
            return;
        }

        $result = KunenaBrokenLinks::checkNextOnSite(time());

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_LINKS_N_CHECKED', $result['checked'], $result['broken']), $result['broken'] ? 'warning' : 'success');
    }

    /**
     * Forgets the answers of the links: every link is checked again (tool "Broken links in posts").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function resetLinks(): void
    {
        if (!$this->toolAllowed('brokenlinks')) {
            return;
        }

        KunenaBrokenLinks::resetOnSite();
        $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_LINKS_RESET_DONE'), 'success');
    }

    /**
     * Ends the chosen polls now (tool "Polls overview").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function closePolls(): void
    {
        $ids = $this->pollsChosen();

        if ($ids === null) {
            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_POLLS_N_CLOSED', KunenaPollsOverview::closeOnSite($ids, time())), 'success');
    }

    /**
     * Deletes the chosen polls with their votes (tool "Polls overview").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function deletePolls(): void
    {
        $ids = $this->pollsChosen();

        if ($ids === null) {
            return;
        }

        $result = KunenaPollsOverview::deleteOnSite($ids);

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_POLLS_N_DELETED', $result['deleted']), $result['deleted'] ? 'success' : 'info');

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_POLLS_N_FAILED', $result['failed']), 'warning');
        }
    }

    /**
     * The chosen polls, after the checks of a tool.
     *
     * @return  int[]|null  Null when the action stops.
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    private function pollsChosen(): ?array
    {
        $state = $this->input->post->getCmd('state', 'all');

        if (!$this->toolAllowed('polls&state=' . (\in_array($state, KunenaPollsOverview::STATES, true) ? $state : 'all'))) {
            return null;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_POLLS_NONE_CHOSEN'), 'warning');

            return null;
        }

        return $ids;
    }

    /**
     * Frees the chosen addresses of deleted topics (tool "Deleted topic addresses").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function removeGoneTopics(): void
    {
        if (!$this->toolAllowed('gonetopics')) {
            return;
        }

        $removed = KunenaGoneTopics::removeOnSite(ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array')));

        $this->app->enqueueMessage(
            $removed ? Text::plural('COM_KUNENA_TOOLS_GONE_N_REMOVED', $removed) : Text::_('COM_KUNENA_TOOLS_GONE_NONE_CHOSEN'),
            $removed ? 'success' : 'warning'
        );
    }

    /**
     * Sends the chosen addresses of deleted topics to another page (tool "Deleted topic addresses").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function redirectGoneTopics(): void
    {
        if (!$this->toolAllowed('gonetopics')) {
            return;
        }

        $changed = KunenaGoneTopics::redirectOnSite(
            ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array')),
            $this->input->post->getString('target', '')
        );

        if ($changed < 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_GONE_BAD_TARGET'), 'error');
        } elseif ($changed === 0) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_GONE_NONE_CHOSEN'), 'warning');
        } else {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_GONE_N_REDIRECTED', $changed), 'success');
        }
    }

    /**
     * Deletes the chosen drafts (tool "Drafts and scheduled replies").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function deleteDrafts(): void
    {
        $age = $this->input->post->getInt('age', 90);

        if (!$this->toolAllowed('drafts&age=' . $age)) {
            return;
        }

        $ids     = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));
        $deleted = KunenaDraftsSchedule::deleteDraftsOnSite($ids, $age, time());

        // A chosen draft which its user changed or deleted meanwhile is left out: "Choose one or more first" was said when it was the only one.
        $this->app->enqueueMessage(
            $ids ? Text::plural('COM_KUNENA_TOOLS_DRAFTS_N_DELETED', $deleted) : Text::_('COM_KUNENA_TOOLS_DRAFTS_NONE_CHOSEN'),
            $deleted ? 'success' : 'warning'
        );
    }

    /**
     * Publishes the chosen scheduled replies now (tool "Drafts and scheduled replies").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function publishScheduled(): void
    {
        if (!$this->toolAllowed('drafts&age=' . $this->input->post->getInt('age', 90))) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_DRAFTS_NONE_CHOSEN'), 'warning');

            return;
        }

        // Nothing is published then: the message named a closed topic or an author without the right to reply.
        $config = KunenaConfig::getInstance();

        if ($config->readOnly || $config->boardOffline) {
            $this->app->enqueueMessage(
                Text::_($config->boardOffline ? 'COM_KUNENA_A_BOARD_OFFLINE' : 'COM_KUNENA_A_BOARD_READONLY') . ': ' . Text::plural('COM_KUNENA_TOOLS_DRAFTS_N_PUBLISHED', 0),
                'warning'
            );

            return;
        }

        $result = KunenaDraftsSchedule::publishNowOnSite($ids, time());

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_DRAFTS_N_PUBLISHED', $result['published']), $result['published'] ? 'success' : 'info');

        if ($result['skipped']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_DRAFTS_N_SKIPPED', $result['skipped']), 'warning');
        }
    }

    /**
     * Moves the chosen topics to the trash (tool "Duplicate topic titles").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function trashDuplicateTitles(): void
    {
        if (!$this->toolAllowed('duplicatetitles')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_TITLES_NONE_CHOSEN'), 'warning');

            return;
        }

        $result = KunenaTopicManager::apply($ids, 'trash');

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_TOPICS_N_TRASH', $result['done']), $result['done'] ? 'success' : 'info');
    }

    /**
     * Locks the chosen topics (tool "Big topics").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function lockBigTopics(): void
    {
        $size = $this->input->post->getInt('size', 0);

        if (!$this->toolAllowed('bigtopics&size=' . $size)) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_TITLES_NONE_CHOSEN'), 'warning');

            return;
        }

        $result = KunenaTopicManager::apply($ids, 'lock');

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_TOPICS_N_LOCK', $result['done']), $result['done'] ? 'success' : 'info');
    }

    /**
     * Gives the topics whose icon is not in their icon set the default icon (tool "Topic icons and labels").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function resetTopicIcons(): void
    {
        if (!$this->toolAllowed('topicicons')) {
            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_ICONS_N_RESET', KunenaTopicIcons::resetUnknownOnSite()), 'success');
    }

    /**
     * Removes all the reactions of the chosen users (tool "Reactions overview").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function removeReactions(): void
    {
        if (!$this->toolAllowed('reactions')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_AVATARS_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_REACTIONS_N_REMOVED', KunenaReactionsOverview::removeOnSite($ids)), 'success');
    }

    /**
     * Deletes the rows of a table which are older than an age (tool "Data retention").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function pruneData(): void
    {
        $table = $this->input->post->getCmd('table', '');
        $days  = $this->input->post->getInt('days', 0);

        // The page keeps the chosen age: it came back with one year, and the next "Delete" took more than was chosen.
        if (!$this->toolAllowed('dataretention' . (\in_array($days, KunenaDataRetention::AGES, true) ? '&days=' . $days : ''))) {
            return;
        }

        if (!isset(KunenaDataRetention::TABLES[$table]) || !\in_array($days, KunenaDataRetention::AGES, true)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_RETENTION_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_RETENTION_N_DELETED', KunenaDataRetention::pruneOnSite($table, $days, time())), 'success');
    }

    /**
     * Removes all the ratings of the chosen users (tool "Rating abuse").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function removeRatings(): void
    {
        if (!$this->toolAllowed('ratingabuse')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_AVATARS_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_RATINGS_N_REMOVED', KunenaRatingAbuse::removeOnSite($ids)), 'success');
    }

    /**
     * Unpublishes the chosen announcements (tool "Announcements review").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function unpublishAnnouncements(): void
    {
        if (!$this->toolAllowed('announcements')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_ANNOUNCEMENTS_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_ANNOUNCEMENTS_N_UNPUBLISHED', KunenaAnnouncementsReview::unpublishOnSite($ids)), 'success');
    }

    /**
     * Replaces a text in all the messages, a batch at a time (tool "Find and replace").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function findReplace(): void
    {
        $options = KunenaFindReplace::options($this->input->post->getArray(['search' => 'raw', 'replace' => 'raw', 'subjects' => 'int', 'case' => 'int', 'after' => 'int']));
        $query   = http_build_query(['search' => $options['search'], 'replace' => $options['replace'], 'subjects' => (int) $options['subjects'], 'case' => (int) $options['case']]);

        if (!$this->toolAllowed('findreplace&' . $query)) {
            return;
        }

        $error = KunenaFindReplace::check($options);

        if ($error !== null) {
            $this->app->enqueueMessage(Text::_($error), 'error');

            return;
        }

        $result = KunenaFindReplace::applyOnSite($options, KunenaUserHelper::getMyself());

        // The page after the batch shows the messages after it, and its button goes on from there: the messages which were changed
        // can still contain the text (a replacement which contains it), and were changed again.
        $this->setRedirect(KunenaRoute::_($this->baseurl . '&layout=findreplace&' . $query . '&after=' . (int) $result['last'], false));

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_REPLACE_N_CHANGED', $result['changed']), $result['changed'] ? 'success' : 'info');

        if ($result['empty']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOPIC_EDIT_N_EMPTY', $result['empty']), 'warning');
        }

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOPIC_EDIT_N_FAILED', $result['failed']), 'warning');
        }

        if ($result['left']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_REPLACE_N_LEFT', $result['left']), 'warning');
        }
    }

    /**
     * Merges a category into another one, a batch of topics at a time (tool "Merge categories").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function mergeCategories(): void
    {
        $from  = $this->input->post->getInt('from', 0);
        $into  = $this->input->post->getInt('into', 0);
        $after = $this->input->post->getCmd('after') === KunenaCategoryMerge::AFTER_DELETE ? KunenaCategoryMerge::AFTER_DELETE : KunenaCategoryMerge::AFTER_UNPUBLISH;

        if (!$this->toolAllowed('mergecategories&from=' . $from . '&into=' . $into)) {
            return;
        }

        $error = KunenaCategoryMerge::check(KunenaCategoryTransfer::rowsOnSite(), $from, $into);

        if ($error !== null) {
            $this->app->enqueueMessage(Text::_($error), 'error');

            return;
        }

        $result = KunenaCategoryMerge::mergeOnSite($from, $into, $after);

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_CATMERGE_N_MOVED', $result['moved']), 'success');

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_CATMERGE_N_FAILED', $result['failed']), 'warning');
        }

        if ($result['done'] && !$result['closed']) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_CATMERGE_DONE_NOT_CLOSED'), 'warning');
            $this->setRedirect(KunenaRoute::_($this->baseurl . '&layout=mergecategories&into=' . $into, false));
        } elseif ($result['done']) {
            $this->app->enqueueMessage(Text::_($after === KunenaCategoryMerge::AFTER_DELETE ? 'COM_KUNENA_TOOLS_CATMERGE_DONE_DELETED' : 'COM_KUNENA_TOOLS_CATMERGE_DONE_UNPUBLISHED'), 'success');
            $this->setRedirect(KunenaRoute::_($this->baseurl . '&layout=mergecategories&into=' . $into, false));
        } elseif ($result['left']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_CATMERGE_N_LEFT', $result['left']), 'warning');
        }
    }

    /**
     * Approves or trashes the chosen messages (tool "Moderation queue").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function moderateQueue(): void
    {
        if (!$this->toolAllowed('moderation')) {
            return;
        }

        $action = $this->input->post->getCmd('queue_action') === KunenaModerationQueue::APPROVE ? KunenaModerationQueue::APPROVE : KunenaModerationQueue::TRASH;
        $ids    = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_QUEUE_NONE_CHOSEN'), 'warning');

            return;
        }

        $result = KunenaModerationQueue::apply($ids, $action);
        $key    = $action === KunenaModerationQueue::APPROVE ? 'COM_KUNENA_TOOLS_QUEUE_N_APPROVED' : 'COM_KUNENA_TOOLS_QUEUE_N_TRASHED';

        $this->app->enqueueMessage(Text::plural($key, $result['done']), $result['done'] ? 'success' : 'info');

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_QUEUE_N_FAILED', $result['failed']), 'warning');
        }
    }
}
