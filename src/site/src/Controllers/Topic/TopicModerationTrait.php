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

namespace Kunena\Forum\Site\Controllers\Topic;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicAnswer;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicLockReason;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * What the moderators do with a topic or a message (and the author with his own: solved, the answer, delete). A part of the
 * TopicController.
 *
 * @psalm-require-extends KunenaController
 *
 * @since   Kunena 8.0
 */
trait TopicModerationTrait
{
    /**
     * Report the author of a message to stopforumspam.com (admins and moderators): the user name, the e-mail address and the IP
     * address of the author, with the address and the start of the message as evidence.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function reportspam()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $message  = KunenaMessageHelper::get($this->mesid);
        $category = $message->exists() ? $message->getCategory() : null;
        $author   = $message->userid ? KunenaUserHelper::get($message->userid) : null;

        // Only admins and moderators, only for the message of another user who is no admin or moderator, and only with the key. A
        // moderator of some categories only is a moderator too: isModerator() without a category is true only for the moderators of
        // the whole forum, and the address, the e-mail address and the name of a moderator of another category were sent.
        if (
            !$category instanceof KunenaCategory || empty($this->config->stopForumSpamKey) || !$this->me->exists() || !$this->me->isModerator($category)
            || $message->userid == $this->me->userid || ($author instanceof KunenaUser && $author->isModeratorAnywhere())
        ) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORTSPAM_NOT_ALLOWED'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ip = (string) $message->ip;

        if ($ip === '') {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_STOPFORUMSPAM_REPORT_NO_IP_GIVEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // A private or reserved address is of no use for the service.
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && !$this->config->debug) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORTSPAM_PRIVATE_IP'), 'error');
            $this->setRedirectBack();

            return;
        }

        // The evidence: where the message is, and the start of it.
        $url      = Uri::getInstance()->toString(['scheme', 'host', 'port']) . $message->getPermaUrl(null, false);
        $text     = trim(preg_replace('/\s+/', ' ', (string) KunenaParser::stripBBCode((string) $message->message, 0, false)));
        $evidence = $url . ' - ' . (\function_exists('mb_substr') ? mb_substr($text, 0, 800) : substr($text, 0, 800));

        $data = [
            'username'         => $author instanceof KunenaUser ? $author->username : (string) $message->name,
            'ip'               => $ip,
            'email'            => $author instanceof KunenaUser ? $author->email : (string) $message->email,
            'stopForumSpamKey' => $this->config->stopForumSpamKey,
            'evidence'         => $evidence,
            'userid'           => $author instanceof KunenaUser ? (int) $author->id : 0,
        ];

        try {
            $result = KunenaUserHelper::storeCheckStopforumspam($data, 'add');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($result && $result->getStatusCode() == 200) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_STOPFORUMSPAM_REPORT_SUCCESS'), 'success');
        } else {
            // The reason of a refusal is in the answer of the service.
            $reason = KunenaUserHelper::getStopForumSpamReason($result ? (string) $result->getBody() : '', $result ? $result->getStatusCode() : 0);
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_STOPFORUMSPAM_REPORT_FAILED', $reason), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function sticky()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Of the topic itself: a page which was opened before the topic was moved names the place where it was.
        $topic = KunenaTopicHelper::get($this->id)->getTopic();

        try {
            $topic->tryAuthorise('sticky');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- aborts
        }

        try {
            if (!$topic->sticky(1)) {
                throw new Exception(Text::_('COM_KUNENA_POST_STICKY_NOT_SET'));
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_STICKY_SET'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_TOPIC_STICKY,
                    [],
                    $topic->getCategory(),
                    $topic,
                );
            }

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterSticky($topic, 1);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_STICKY_NOT_SET') . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function unsticky()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Of the topic itself: a page which was opened before the topic was moved names the place where it was.
        $topic = KunenaTopicHelper::get($this->id)->getTopic();

        try {
            $topic->tryAuthorise('sticky');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        if ($topic->sticky(0)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_STICKY_UNSET'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_TOPIC_UNSTICKY,
                    [],
                    $topic->getCategory(),
                    $topic,
                );
            }

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterSticky($topic, 0);
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_STICKY_NOT_UNSET'), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * Mark the topic as solved (the topic icon solved), or back to not solved: for the author of the topic and the moderators.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function solved()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // The topic itself for a page from before it moved: the shadow got the icon.
        $topic    = KunenaTopicHelper::get($this->id)->getTopic();
        $category = $topic->getCategory();

        try {
            $topic->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        // The author of the topic (when it is not locked and he is not banned) and the moderators of the category. Not in a locked
        // category either, where the author may not write any more (only the lock of the topic was checked).
        $moderator = $this->me->isModerator($category);
        $owner     = $this->me->exists() && (int) $topic->first_post_userid === (int) $this->me->userid && !$topic->locked
            && !$category->locked && !$this->me->isBanned();
        $icons     = KunenaFactory::getTemplate()->getUserTopicIcons();

        if (!$this->config->topicIcons || !isset($icons[KunenaTopic::ICON_SOLVED]) || (!$moderator && !$owner)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        $solved = (int) $topic->icon_id === KunenaTopic::ICON_SOLVED;

        // The button names what it does (on): from a page which was opened before somebody else did it, "Mark as solved" took the icon and
        // the accepted answer away.
        if ($this->app->getInput()->getInt('on', $solved ? 0 : 1) === (int) $solved) {
            $this->app->enqueueMessage(Text::_($solved ? 'COM_KUNENA_TOPIC_MARKED_SOLVED' : 'COM_KUNENA_TOPIC_MARKED_NOT_SOLVED'), 'success');
            $this->setRedirectBack();

            return;
        }

        $topic->icon_id = $solved ? 0 : KunenaTopic::ICON_SOLVED;

        // A topic marked as not solved has no accepted answer, as the removal of the answer takes the icon away
        // (KunenaTopicAnswer::toggle()): the box "Accepted answer" stayed on a topic marked as not solved.
        if ($solved) {
            $topic->answer_id = 0;
        }

        try {
            $topic->saveChange();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->config->logModeration) {
            KunenaLog::log(
                $moderator ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                KunenaLog::LOG_TOPIC_ICON,
                ['icon_id' => (int) $topic->icon_id],
                $category,
                $topic,
            );
        }

        $this->app->enqueueMessage(Text::_($solved ? 'COM_KUNENA_TOPIC_MARKED_NOT_SOLVED' : 'COM_KUNENA_TOPIC_MARKED_SOLVED'), 'success');
        $this->setRedirectBack();
    }

    /**
     * Accept a reply as the answer of its topic, or remove it when it is the answer: for the author of the topic (when it is not
     * locked) and the moderators. Accepting marks the topic as solved, removing marks it as not solved (with the topic icons).
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function answer()
    {
        if ($this->refusedInReadOnlyMode()) {
            return;
        }

        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $message = KunenaMessageHelper::get($this->mesid);

        try {
            $message->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        $topic     = $message->getTopic();
        $category  = $topic->getCategory();
        $moderator = $this->me->isModerator($category);
        $enabled   = !isset($this->config->acceptedAnswers) || (bool) $this->config->acceptedAnswers;

        if (!KunenaTopicAnswer::mayChoose($topic, $message, $this->me, $moderator, $enabled)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        // As in solved(): two times "Accept" of the same reply took the answer away again.
        $isAnswer = KunenaTopicAnswer::isAnswer($topic, $message);

        if ($this->app->getInput()->getInt('on', $isAnswer ? 0 : 1) === (int) $isAnswer) {
            $this->app->enqueueMessage(Text::_($isAnswer ? 'COM_KUNENA_TOPIC_ANSWER_ACCEPTED' : 'COM_KUNENA_TOPIC_ANSWER_REMOVED'), 'success');
            $this->setRedirect($message->getUrl($category, false));

            return;
        }

        $solvedIcon = $this->config->topicIcons && isset(KunenaFactory::getTemplate()->getUserTopicIcons()[KunenaTopic::ICON_SOLVED]);
        $accepted   = KunenaTopicAnswer::toggle($topic, $message, $solvedIcon);

        try {
            $topic->saveChange();
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->config->logModeration) {
            KunenaLog::log(
                $moderator ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                $accepted ? KunenaLog::LOG_POST_ANSWER : KunenaLog::LOG_POST_UNANSWER,
                ['mesid' => (int) $message->id],
                $category,
                $topic,
                $message->getAuthor(),
            );
        }

        $this->app->enqueueMessage(Text::_($accepted ? 'COM_KUNENA_TOPIC_ANSWER_ACCEPTED' : 'COM_KUNENA_TOPIC_ANSWER_REMOVED'), 'success');
        $this->setRedirect($message->getUrl($category, false));
    }

    /**
     * Lock the topic, with a reason of the list or without one: for the moderators, and for the author of the topic with a
     * reason when the setting lockByAuthor is on.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function lock()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Of the topic itself: a page which was opened before the topic was moved names the place where it was.
        $topic   = KunenaTopicHelper::get($this->id)->getTopic();
        $value   = $this->input->getRaw('reason', '');
        $reasons = KunenaTopicLockReason::fromConfig($this->config);
        $reason  = '';
        $denied  = '';

        try {
            $topic->tryAuthorise('lock');
            $moderator = true;
        } catch (Exception $e) {
            $moderator = false;
            $denied    = $e->getMessage();
        }

        if ($moderator) {
            // A moderator locks without a reason, or with one of the list.
            if (!\is_string($value) || trim($value) !== '') {
                $reason = KunenaTopicLockReason::clean($value, $reasons);

                if ($reason === null) {
                    $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_LOCK_REASON_INVALID'), 'error');
                    $this->setRedirectBack();

                    return;
                }
            }
        } else {
            // The author of the topic locks it only with a reason of the list.
            try {
                $topic->tryAuthorise('read');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return; // -- abort
            }

            $lockByAuthor = isset($this->config->lockByAuthor) && (bool) $this->config->lockByAuthor;

            if (!KunenaTopicLockReason::authorMayLock($topic, $this->me, $lockByAuthor, $reasons)) {
                $this->app->enqueueMessage($denied, 'error');
                $this->setRedirectBack();

                return; // -- abort
            }

            $reason = KunenaTopicLockReason::clean($value, $reasons);

            if ($reason === null) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
                $this->setRedirectBack();

                return;
            }
        }

        if ($topic->lock(1, $reason)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_LOCK_SET'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    $moderator ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                    KunenaLog::LOG_TOPIC_LOCK,
                    ['reason' => $reason],
                    $topic->getCategory(),
                    $topic,
                );
            }

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterLock($topic, 1);
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_LOCK_NOT_SET'), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function unlock()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Of the topic itself: a page which was opened before the topic was moved names the place where it was.
        $topic = KunenaTopicHelper::get($this->id)->getTopic();

        try {
            $topic->tryAuthorise('lock');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        if ($topic->lock(0)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_LOCK_UNSET'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_TOPIC_UNLOCK,
                    [],
                    $topic->getCategory(),
                    $topic,
                );
            }

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterLock($topic, 0);
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_LOCK_NOT_UNSET'), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * The page of the topic was opened before another moderator moved it: only the link in the old category was deleted, and the page
     * said that the topic was. The moderator gets the topic where it is now, and may have no rights there.
     *
     * @param   KunenaTopic  $topic  The topic of the request.
     *
     * @return  boolean  True when the topic was moved: the task ends.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function movedMeanwhile(KunenaTopic $topic): bool
    {
        if (!$topic->moved_id) {
            return false;
        }

        // The address of the topic names its category and its subject: only for who may read it there.
        try {
            $target = $topic->getTopic();
            $url    = $target->exists() && $target->isAuthorised('read') ? $target->getUrl(null, false) : null;
        } catch (Exception) {
            // Links which point to each other.
            $url = null;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
        $this->setRedirect($url ?? $topic->getCategory()->getUrl(null, false));

        return true;
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delete()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->mesid) {
            // Delete message
            $message = KunenaMessageHelper::get($this->mesid);
            $target  = $message;
            $topic   = $message->getTopic();
            $log     = KunenaLog::LOG_POST_DELETE;
            $hold    = KunenaForum::DELETED;
            $msg     = Text::_('COM_KUNENA_POST_SUCCESS_DELETE');
        } else {
            // Delete topic
            $topic  = KunenaTopicHelper::get($this->id);
            $target = $topic;
            $log    = KunenaLog::LOG_TOPIC_DELETE;
            $hold   = KunenaForum::TOPIC_DELETED;
            $msg    = Text::_('COM_KUNENA_TOPIC_SUCCESS_DELETE');

            if ($this->movedMeanwhile($topic)) {
                return;
            }
        }

        // Another moderator was first: it was logged again, and its time in the trash started again.
        if ((int) $target->hold >= KunenaForum::DELETED) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
            $this->setRedirectBack();

            return;
        }

        $category = $topic->getCategory();

        try {
            $target->tryAuthorise('delete');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        try {
            if (!$target->publish($hold)) {
                throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }

            if ($this->config->logModeration) {
                KunenaLog::log(
                    $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                    $log,
                    isset($message) ? ['mesid' => $message->id] : [],
                    $category,
                    $topic,
                );
            }

            $this->app->enqueueMessage($msg, 'success');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        $this->setRedirect($this->urlAfterDelete($target));
    }

    /**
     * Where the user goes after a delete: to what was deleted if he may see it, else to the last message of the topic or to the category.
     *
     * @param   KunenaMessage|KunenaTopic  $target  The deleted message or topic.
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    protected function urlAfterDelete(KunenaMessage|KunenaTopic $target): string
    {
        if (!$target->isAuthorised('read')) {
            if ($target instanceof KunenaMessage && $target->getTopic()->isAuthorised('read')) {
                $target = $target->getTopic();
                $target = KunenaMessageHelper::get($target->last_post_id);
            } else {
                $target = $target->getCategory();
            }
        }

        return (string) $target->getUrl($this->return, false);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function undelete()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->mesid) {
            // Undelete message
            $message = KunenaMessageHelper::get($this->mesid);
            $target  = $message;
            $topic   = $message->getTopic();
            $log     = KunenaLog::LOG_POST_UNDELETE;
            $msg     = Text::_('COM_KUNENA_POST_SUCCESS_UNDELETE');
        } else {
            // Undelete topic
            $topic  = KunenaTopicHelper::get($this->id);
            $target = $topic;
            $log    = KunenaLog::LOG_TOPIC_UNDELETE;
            $msg    = Text::_('COM_KUNENA_TOPIC_SUCCESS_UNDELETE');
        }

        $category = $topic->getCategory();

        try {
            $target->tryAuthorise('undelete');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        // Only what is deleted is restored: a message or a topic which waits for approval (an old link, a stale page) was published
        // without the approval, its notifications and the mails of its mentions.
        if ((int) $target->hold < KunenaForum::DELETED) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_UNDELETE_NOT_DELETED'), 'notice');
            $this->setRedirectBack();

            return;
        }

        // A message of a topic in the trash (the trash puts its messages there with it): restoring it published the topic again with
        // that message only, the other messages stayed in the trash and the topic had no button to restore them any more.
        if (isset($message) && (int) $topic->hold >= KunenaForum::DELETED) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_TOPIC_DELETED'), 'notice');
            $this->setRedirectBack();

            return;
        }

        if (isset($message) && $message->waitsForFirstMessage()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_FIRST_MESSAGE'), 'notice');
            $this->setRedirectBack();

            return;
        }

        try {
            if (!$target->publish(KunenaForum::PUBLISHED)) {
                throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }

            if ($this->config->logModeration) {
                KunenaLog::log(
                    $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                    $log,
                    isset($message) ? ['mesid' => $message->id] : [],
                    $category,
                    $topic,
                );
            }

            $this->app->enqueueMessage($msg, 'success');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        $this->setRedirect($target->getUrl($this->return, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function permdelete()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        if ($this->mesid) {
            // Delete message
            $message = KunenaMessageHelper::get($this->mesid);
            $target  = $message;
            $log     = KunenaLog::LOG_POST_DESTROY;
            $topic   = KunenaTopicHelper::get($target->getTopic());
        } else {
            // Delete topic
            $topic  = KunenaTopicHelper::get($this->id);
            $target = $topic;
            $log    = KunenaLog::LOG_TOPIC_DESTROY;

            if ($this->movedMeanwhile($topic)) {
                return;
            }
        }

        $category = $topic->getCategory();

        try {
            // The message itself, not only its topic: with the deleted posts for the administrators only, a moderator who may delete for good
            // destroyed a post of the trash which he may not see.
            $target->tryAuthorise('permdelete');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        try {
            if (!$target->delete()) {
                throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }

            if ($this->config->logModeration) {
                KunenaLog::log(
                    $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                    $log,
                    isset($message) ? ['mesid' => $message->id] : [],
                    $category,
                    $topic,
                );
            }

            if ($topic->exists()) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_DELETE'), 'success');
                $url = $topic->getUrl($this->return, false);
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_SUCCESS_DELETE'), 'success');
                $url = $topic->getCategory()->getUrl($this->return, false);
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }

        // Not deleted: back to the page, which was left empty.
        isset($url) ? $this->setRedirect($url) : $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function approve()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Load language file from the template.
        KunenaFactory::getTemplate()->loadLanguage();

        if ($this->mesid) {
            // Approve message
            $target  = KunenaMessageHelper::get($this->mesid);
            $message = $target;
            $log     = KunenaLog::LOG_POST_APPROVE;
        } else {
            // Approve topic
            $target  = KunenaTopicHelper::get($this->id);
            $message = KunenaMessageHelper::get($target->first_post_id);
            $log     = KunenaLog::LOG_TOPIC_APPROVE;
        }

        $topic    = $message->getTopic();
        $category = $topic->getCategory();

        try {
            $target->tryAuthorise('approve');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($target->getUrl($this->return, false));

            return; // -- abort
        }

        // Only an unapproved message tells its author that it was approved.
        $wasUnapproved = $target->hold == 1;

        // Only a message which waits for approval is approved: a deleted message came back published (an old link, a stale page),
        // and an approved one was approved again with its notifications. A reply which waits for its date (scheduled, not held
        // for review) does not wait for a moderator either: it was published at once, before the date which its author chose, and
        // the subscribers were told (the queue of the moderation leaves it out, KunenaModerationQueue).
        // A topic waits as long as one of its messages does: the first one can be a scheduled reply (the posts before it were deleted).
        $scheduled = $target instanceof KunenaMessage ? (int) $message->scheduled_time && !(int) $message->scheduled_review : !$target->waitsForApproval();

        if (!$wasUnapproved || $scheduled) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_NOT_WAITING'), 'notice');
            $this->setRedirect($target->getUrl($this->return, false));

            return;
        }

        // A message of a topic in the trash: approving it published the topic again with that message only (its other messages
        // stayed in the trash). The topic is restored first.
        if ($target instanceof KunenaMessage && (int) $topic->hold >= KunenaForum::DELETED) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_TOPIC_DELETED'), 'notice');
            $this->setRedirect($target->getUrl($this->return, false));

            return;
        }

        if ($target instanceof KunenaMessage && $target->waitsForFirstMessage()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_FIRST_MESSAGE'), 'notice');
            $this->setRedirect($target->getUrl($this->return, false));

            return;
        }

        try {
            if (!$target->publish(KunenaForum::PUBLISHED)) {
                throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($target->getUrl($this->return, false));

            return;
        }

        // The first post which is published now: before it can be a scheduled reply, which still waits (the subscribers were told twice about the next one).
        if ($target instanceof KunenaTopic) {
            $message = KunenaMessageHelper::get($target->first_post_id, true);
        }

        if ($this->config->logModeration) {
            KunenaLog::log(
                $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
                $log,
                ['mesid' => $message->id],
                $category,
                $topic,
                $message->getAuthor(),
            );
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_SUCCESS'), 'success');

        // The subscribers are told about a message once: a published message which an edit sent back to review (issue #1862) is
        // approved without telling them again. It was "not if its author changed it", which also left out the first approval of a
        // message which its author changed while it waited.
        // Before the notification below marks the message: the mentions of a message published before are told once.
        $publishedBefore = (bool) $message->notified;

        // The e-mails go into the queue, as for the approval of several posts: sent here, one which failed was lost (the message counts as
        // told), and the moderator read that all went well.
        if (!$message->notified) {
            // A topic sends the notification of its first post; a message (a reply) sends its own (KunenaMessage has no
            // sendNotification() anymore).
            if ($target instanceof KunenaMessage) {
                $target->processNotification(null, $wasUnapproved);
            } else {
                $target->sendNotification(null, $wasUnapproved);
            }
        }

        // The users mentioned in the message: a message which waits for approval tells none of them (sendMentionNotifications()).
        KunenaMessageHelper::get($message->id, true)->sendApprovalMentionNotifications($publishedBefore);

        if ($target instanceof KunenaTopic) {
            $target->notifyApprovedReplies();
        }

        $this->setRedirect($target->getUrl($this->return, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function move()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topicId        = $this->app->getInput()->getInt('id', 0);
        $messageId      = $this->app->getInput()->getInt('mesid', 0);
        $targetCategory = $this->app->getInput()->getInt('targetcategory', 0);
        $targetTopic    = $this->app->getInput()->getInt('targettopic', 0);

        if ($messageId) {
            $message = KunenaMessageHelper::get($messageId);
            $object  = $message;
            $topic   = $message->getTopic();
        } else {
            $topic   = KunenaTopicHelper::get($topicId);
            $object  = $topic;
            $message = KunenaMessageHelper::get($topic->first_post_id);

            // Moved meanwhile: this is the link which stays in the old category. The link was moved, the topic was not, and the page told that
            // the topic was moved.
            if ($topic->moved_id) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
                $this->setRedirect($topic->getTopic()->getUrl(null, false));

                return;
            }
        }

        // A message stays in its topic unless the moderator chose a target topic: submitting the form without a choice must not split it.
        if ($messageId && $targetTopic == -2) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
            $this->setRedirect($message->getUrl($this->return, false));

            return;
        }

        if ($targetTopic < 0) {
            $targetTopic = $this->app->getInput()->getInt('targetid', 0);

            // "Enter topic ID" without an id (or not a number): the message was moved into a new topic (a split which nobody asked
            // for), the topic into the category instead of the topic.
            if ($targetTopic <= 0) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NO_TARGET_ID'), 'notice');
                $this->setRedirect($message->getUrl($this->return, false));

                return;
            }
        }

        // The category of the form was not changed, and another moderator moved the topic meanwhile: it stays there (it was moved back).
        if (!$messageId && !$targetTopic && $targetCategory && $targetCategory === $this->app->getInput()->post->getInt('catid', 0)) {
            $targetCategory = (int) $topic->category_id;
        }

        if ($targetTopic) {
            $target = KunenaTopicHelper::get($targetTopic);
        } else {
            $target = KunenaCategoryHelper::get($targetCategory);
        }

        $redirect = $topic->getUrl($this->return, false, 'first');

        try {
            $object->tryAuthorise('move');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($redirect);

            return; // -- abort
        }

        try {
            $target->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($redirect);

            return; // -- abort
        }

        // The moderator may write in the target, or moderates it: else the move puts posts where he may not write (a locked
        // category, a topic which he may not answer in a category which he does not moderate).
        if ($target instanceof KunenaTopic) {
            $allowed = $target->isAuthorised('reply') || $target->getCategory()->isAuthorised('moderate');
        } else {
            $allowed = $target->isAuthorised('topic.create') || $target->isAuthorised('moderate');
        }

        if (!$allowed) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirect($redirect);

            return; // -- abort
        }

        $changesubject  = $this->app->getInput()->getBool('changesubject', false);
        // As it is written, as in a post: the form sends the subject of the topic with each save, and one with a "<" was cut.
        $subject        = trim($this->postedText('subject'));
        $shadow         = $this->app->getInput()->getBool('shadow', false);
        $topic_emoticon = $this->app->getInput()->getInt('topic_emoticon', null);
        $keep_poll      = $this->app->getInput()->getInt('keep_poll', false);

        // An icon which the forms offer, as for a post (an icon of the system, 500-505, or a number larger than the column was
        // taken from the form of the moderation): another one keeps the icon of the topic.
        if (!$this->isTopicIconOfForm($target instanceof KunenaTopic ? $target->getCategory() : $target, $topic_emoticon)) {
            $topic_emoticon = null;
        }

        if ($object instanceof KunenaMessage) {
            $mode = $this->app->getInput()->getWord('mode', 'selected');

            switch ($mode) {
                case 'newer':
                    $ids = new Date($object->time);
                    break;
                case 'selected':
                default:
                    $ids = $object->id;
                    break;
            }
        } else {
            $ids = false;
        }

        // A topic which stays in its category and is not merged is only changed (icon, subject), not moved.
        $onlyChanged = !$messageId && !$targetTopic && $targetCategory == $topic->category_id;

        try {
            // The category which the topic leaves, for the log: a topic moved without a shadow is in the target category after it.
            $sourceCategory = $topic->getCategory();
            $targetobject   = $topic->move($target, $ids, $shadow, $subject, $changesubject, $topic_emoticon, $keep_poll);
        } catch (Exception $e) {
            // Nothing was moved: only the error is shown (it was followed by the message of success) and nothing is logged.
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($redirect);

            return;
        }

        if ($this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_MODERATION,
                $messageId ? KunenaLog::LOG_POST_MODERATE : KunenaLog::LOG_TOPIC_MODERATE,
                [
                    'move'    => ['id' => $topicId, 'mesid' => $messageId, 'mode' => $mode ?? 'topic'],
                    'target'  => ['category_id' => $targetCategory, 'topic_id' => $targetTopic],
                    'options' => ['emo' => $topic_emoticon, 'subject' => $subject, 'changeAll' => $changesubject, 'shadow' => $shadow],
                ],
                // The category it came from (the target is in the data): the target was logged twice for a move without a shadow,
                // and the move was found in the logs of no source category.
                $sourceCategory,
                $topic,
                $message->getAuthor(),
            );
        }

        $this->app->enqueueMessage(Text::_($onlyChanged ? 'COM_KUNENA_MODERATION_TOPIC_SAVED' : 'COM_KUNENA_ACTION_TOPIC_SUCCESS_MOVE'), 'success');

        // Go to where the messages are now (the new or merged topic), not to the topic they left.
        if ($targetobject instanceof KunenaTopic) {
            $redirect = $targetobject->getUrl(null, false, 'last');
        }

        $this->setRedirect($redirect);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function resetvotes()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topic = KunenaTopicHelper::get($this->id);

        // Only moderators of the category may reset the votes of a poll. Not through the shadow of a moved topic: it keeps the
        // poll, and a moderator of the old category reset the votes of a poll of a category which he does not moderate.
        if (!$topic->exists() || $topic->moved_id || !$this->me->isModerator($topic->getCategory())) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Nothing is reset in a topic without a poll (an old link, a poll which was removed): it was told and logged as done.
        if (!$topic->resetvotes()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_NO_POLL'), 'error');
            $this->setRedirect($topic->getUrl($this->return, false));

            return;
        }

        if ($this->config->logModeration) {
            KunenaLog::log(
                KunenaLog::TYPE_MODERATION,
                KunenaLog::LOG_POLL_MODERATE,
                [],
                $topic->getCategory(),
                $topic,
                null,
            );
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_VOTE_RESET_SUCCESS'), 'success');
        $this->setRedirect($topic->getUrl($this->return, false));
    }
}
