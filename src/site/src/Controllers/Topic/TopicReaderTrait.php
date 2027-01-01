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
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Event\GenericEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Forum\Libraries\Email\KunenaEmailUnsubscribe;
use Kunena\Forum\Libraries\Email\KunenaMailTemplate;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageBookmarks;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageReactions;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateStars;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Response\KunenaResponseJson;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use RuntimeException;
use Throwable;

/**
 * What a reader does with a topic or a message: thanks, reactions, ratings, votes, bookmarks, subscriptions and reports. A part
 * of the TopicController.
 *
 * @psalm-require-extends KunenaController
 *
 * @since   Kunena 8.0
 */
trait TopicReaderTrait
{
    /**
     * Load global rate for the topic
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function loadrate()
    {
        if (!Session::checkToken('get')) {
            throw new RuntimeException(Text::_('Forbidden'), 403);
        }

        $user = $this->app->getIdentity();

        $topicid  = $this->app->getInput()->get('topic_id', 0, 'int');
        $topic    = KunenaTopicHelper::get($topicid);

        // The rating of a topic which the user may not see (unapproved, deleted, in a closed category) is not given.
        if (!$topic->isAuthorised('read')) {
            throw new RuntimeException(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        if ($user->id == 0 || $topic->first_post_userid == $this->me->userid) {
            $response = KunenaRateHelper::getSelected($topicid);
        } else {
            $response = KunenaRateHelper::getRate($topicid, $user->id);
        }

        // Set the MIME type and header for JSON output.
        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        echo new KunenaResponseJson($response);

        jexit();
    }

    /**
     * Save rate for user logged in by JSON call
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function setrate()
    {
        if (!Session::checkToken('request')) {
            throw new RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }
        // One to five stars: the rating of the topic is the average of what is stored, so any other number of one member
        // (a million, a negative one) would decide the rating of the topic alone.
        $starid  = KunenaRateStars::clean($this->app->getInput()->get('starid', 0, 'int'));
        $topicid = $this->app->getInput()->get('topic_id', 0, 'int');

        if ($starid === null) {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        // Use the category of the topic, not the one sent by the client.
        $ratedTopic = KunenaTopicHelper::get($topicid);

        if (!$ratedTopic->exists()) {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        // The rule of the rating of a topic: the topic can be read and is not locked.
        if (!$ratedTopic->isAuthorised('rate')) {
            // With the reason ("Topic has been locked"): the message of the stars was "Forbidden". Without one in the read-only mode.
            $refusal = $ratedTopic->tryAuthorise('rate', null, false);

            throw new RuntimeException($refusal instanceof Throwable ? $refusal->getMessage() : Text::_('Forbidden'), 403);
        }

        $catid = $ratedTopic->category_id;

        // To use rating feature it should be enabled at same time in Kunena configuration and in the category
        if (!$this->config->ratingEnabled || !KunenaCategoryHelper::get($catid)->allowRatings) {
            throw new RuntimeException(Text::_('Bad Request'), 400);
        }

        $response = [];

        if ($this->me->exists()) {
            $rate           = KunenaRateHelper::get($topicid);
            $rate->rate     = $starid;
            $rate->topic_id = $topicid;

            $response = $rate->save($this->me);
        }

        // Set the MIME type and header for JSON output.
        header('Content-type: application/json');
        header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
        header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
        header("Cache-Control: no-store, no-cache, must-revalidate");
        header("Cache-Control: post-check=0, pre-check=0", false);
        header("Pragma: no-cache");

        while (@ob_end_clean()) {
        }

        // The answer is JSON: the object of the rating, or the list (empty for a guest).
        echo \is_array($response) ? json_encode($response) : $response;

        jexit();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function thankyou()
    {
        $type = $this->app->getInput()->getString('task');
        $this->setThankyou($type);
    }

    /**
     * @param   string  $type  type
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function setThankyou($type): void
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
            $message->tryAuthorise($type);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        // The category of the message (as react() takes it), not the one of the request: a request with another catid wrote the log
        // of the thank you into that category (the moderators of it saw it, with the subject of a topic which they may not read).
        $category            = $message->getCategory();
        $thankyou            = KunenaMessageThankyouHelper::get($this->mesid);
        $activityIntegration = KunenaFactory::getActivityIntegration();

        if ($type == 'thankyou') {
            try {
                // Not saved (the thank you of another request of the user was stored in the meantime, a double click): the
                // success, the log, the points of the activity integrations and the inbox are not given a second time.
                if (!$thankyou->save($this->me)) {
                    $this->setRedirectBack();

                    return;
                }
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_THANKYOU_SUCCESS'), 'success');

            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_ACTION,
                    KunenaLog::LOG_POST_THANKYOU,
                    ['mesid' => $message->id],
                    $category,
                    $message->getTopic(),
                    $message->getAuthor(),
                );
            }

            $activityIntegration->onAfterThankyou($this->me->userid, $message->userid, $message);

            // The author finds the thanks in his inbox (when an inbox is installed): not from a user whom he ignores (as the mentions,
            // the private messages and the popups leave them out), whose thanks still came to his inbox.
            if (
                $message->userid && $message->userid != $this->me->userid
                && !KunenaUserIgnore::isIgnoring((int) $message->userid, (int) $this->me->userid)
            ) {
                KunenaPrivate::getInstance()->notify($message, 'thanks', [(int) $message->userid], (int) $this->me->userid);
            }
        } else {
            // The link of a moderator next to a thanker names that user (userid): his thank you is removed. The own one of the
            // moderator was removed instead (or "you did not thank" was the error), and the one of the user stayed.
            $whose = $this->me;
            $other = $this->app->getInput()->getInt('userid', 0);

            if ($other > 0 && $other !== (int) $this->me->userid) {
                if (!$this->me->isModerator($message->getCategory())) {
                    $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
                    $this->setRedirectBack();

                    return;
                }

                $whose = KunenaUserHelper::get($other);
            }

            try {
                $thankyou->delete($whose);
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
                $this->setRedirectBack();

                return;
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_THANKYOU_REMOVED_SUCCESS'), 'success');

            if ($this->config->logModeration) {
                // A member who takes his own thank you back does not moderate: he was in the moderation log as a moderator.
                KunenaLog::log(
                    (int) $whose->userid === (int) $this->me->userid ? KunenaLog::TYPE_ACTION : KunenaLog::TYPE_MODERATION,
                    KunenaLog::LOG_POST_UNTHANKYOU,
                    // The user whose thank you was removed (a moderator removes the one of another user), not the author of the post.
                    ['mesid' => $message->id, 'userid' => (int) $whose->userid],
                    $category,
                    $message->getTopic(),
                    $message->getAuthor(),
                );
            }

            // The user whose thank you it was, as onAfterThankyou() names him: the moderator who removes the one of a member never gave one.
            $activityIntegration->onAfterUnThankyou((int) $whose->userid, $message->userid, $message);
        }

        $this->setRedirect($message->getUrl($category->exists() ? $category->id : $message->catid, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function unthankyou()
    {
        $type = $this->app->getInput()->getString('task');
        $this->setThankyou($type);
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function subscribe()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Of the topic itself: a page which was opened before the topic was moved names the place where it was.
        $topic = KunenaTopicHelper::get($this->id)->getTopic();

        try {
            // The rules of the action (switched off, banned), not only the right to read the topic.
            $topic->tryAuthorise('subscribe');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- aborts
        }

        try {
            if (!$topic->subscribe(1)) {
                throw new Exception(Text::_('COM_KUNENA_POST_NO_SUBSCRIBED_TOPIC'));
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUBSCRIBED_TOPIC'), 'success');

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterSubscribe($topic, 1);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_SUBSCRIBED_TOPIC') . ' ' . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function unsubscribe()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Of the topic itself: a page which was opened before the topic was moved names the place where it was.
        $topic = KunenaTopicHelper::get($this->id)->getTopic();

        try {
            $topic->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- aborts
        }

        try {
            if (!$topic->subscribe(0)) {
                throw new Exception(Text::_('COM_KUNENA_POST_NO_UNSUBSCRIBED_TOPIC'));
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_UNSUBSCRIBED_TOPIC'), 'success');

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterSubscribe($topic, 0);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_UNSUBSCRIBED_TOPIC') . ' ' . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function favorite()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Of the topic itself: a page which was opened before the topic was moved names the place where it was.
        $topic = KunenaTopicHelper::get($this->id)->getTopic();

        try {
            // The rules of the action (switched off, banned), not only the right to read the topic.
            $topic->tryAuthorise('favorite');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- aborts
        }

        try {
            if (!$topic->favorite(true)) {
                throw new Exception(Text::_('COM_KUNENA_POST_NO_FAVORITED_TOPIC'));
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_FAVORITED_TOPIC'), 'success');

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterFavorite($topic, 1);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_FAVORITED_TOPIC') . ' ' . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function unfavorite()
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Of the topic itself: a page which was opened before the topic was moved names the place where it was.
        $topic = KunenaTopicHelper::get($this->id)->getTopic();

        try {
            $topic->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- aborts
        }

        try {
            if (!$topic->favorite(false)) {
                throw new Exception(Text::_('COM_KUNENA_POST_NO_UNFAVORITED_TOPIC'));
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_UNFAVORITED_TOPIC'), 'success');

            // Activity integration
            $activity = KunenaFactory::getActivityIntegration();
            $activity->onAfterFavorite($topic, 0);
        } catch (Exception $e) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_UNFAVORITED_TOPIC') . ' ' . $e->getMessage(), 'error');
        }

        $this->setRedirectBack();
    }

    /**
     * Give a reaction (an emoji of the list of the setting) to a message of another user: it replaces the reaction of the user on
     * the message, or removes it when it is the same.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function react()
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

        $reactions = KunenaMessageReactions::parse(isset($this->config->reactions) ? (string) $this->config->reactions : '');
        $reaction  = KunenaMessageReactions::clean($this->app->getInput()->getString('reaction', ''), $reactions);
        $topic     = $message->getTopic();

        if ($reaction === null || !KunenaMessageReactions::mayReact($topic, $message, $this->me, $reactions)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        // The button names what it does (on), as in solved(): the same reaction chosen in two tabs was taken away by the second one.
        $isMine = KunenaMessageReactions::getMine((int) $message->id, (int) $this->me->userid) === $reaction;

        if ($this->app->getInput()->getInt('on', $isMine ? 0 : 1) === (int) $isMine) {
            $this->app->enqueueMessage(Text::_($isMine ? 'COM_KUNENA_REACTION_SAVED' : 'COM_KUNENA_REACTION_REMOVED'), 'success');
            $this->setRedirect($message->getUrl($topic->getCategory(), false));

            return;
        }

        try {
            $saved = KunenaMessageReactions::toggle((int) $message->id, (int) $this->me->userid, $reaction);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        $this->app->enqueueMessage(Text::_($saved ? 'COM_KUNENA_REACTION_SAVED' : 'COM_KUNENA_REACTION_REMOVED'), 'success');
        $this->setRedirect($message->getUrl($topic->getCategory(), false));
    }

    /**
     * Bookmark a message for the user (the list My bookmarks), or remove his bookmark.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function bookmark()
    {
        if ($this->refusedInReadOnlyMode()) {
            return;
        }

        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $enabled = !isset($this->config->bookmarks) || (bool) $this->config->bookmarks;

        if (!KunenaMessageBookmarks::mayBookmark($this->me, $enabled)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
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

        // As in react().
        $isBookmarked = KunenaMessageBookmarks::isBookmarked((int) $message->id, (int) $this->me->userid);

        if ($this->app->getInput()->getInt('on', $isBookmarked ? 0 : 1) === (int) $isBookmarked) {
            $this->app->enqueueMessage(Text::_($isBookmarked ? 'COM_KUNENA_BOOKMARK_SAVED' : 'COM_KUNENA_BOOKMARK_REMOVED'), 'success');
            $this->setRedirect($message->getUrl($message->getTopic()->getCategory(), false));

            return;
        }

        try {
            $bookmarked = KunenaMessageBookmarks::toggle((int) $message->id, (int) $this->me->userid);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        $this->app->enqueueMessage(Text::_($bookmarked ? 'COM_KUNENA_BOOKMARK_SAVED' : 'COM_KUNENA_BOOKMARK_REMOVED'), 'success');
        $this->setRedirect($message->getUrl($message->getTopic()->getCategory(), false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function report()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // A banned user may read, not write: his report is a topic or an e-mail for every moderator (he could send them one after
        // the other).
        if (!$this->me->exists() || $this->me->isBanned() || $this->config->reportMsg == 0) {
            // Deny access if report feature has been disabled or user is guest
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'warning');
            $this->setRedirectBack();

            return;
        }

        // Get target object for the report
        if ($this->mesid) {
            $message = KunenaMessageHelper::get($this->mesid);
            $target  = $message;
            $topic   = $target->getTopic();
            $log     = KunenaLog::LOG_POST_REPORT;
        } else {
            $topic   = KunenaTopicHelper::get($this->id);
            $target  = $topic;
            $message = KunenaMessageHelper::get($topic->first_post_id);
            $log     = KunenaLog::LOG_TOPIC_REPORT;
        }

        try {
            $target->tryAuthorise('read');

            // And the post which the report sends, when the target is the topic: the shadow of a moved topic (in its old category,
            // which the user may read) has the first post of the topic, which is in the new category now, and the report sent it
            // to the moderators of the old category.
            if ($message !== $target) {
                $message->tryAuthorise('read');
            }
        } catch (Exception $e) {
            // Deny access if user cannot read target
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return; // -- abort
        }

        // Not his own post when "User can send own report" is off (moderators may), as the button: only the button followed it.
        if (!$this->config->userReport && (int) $message->userid === (int) $this->me->userid && !$this->me->isModerator($topic->getCategory())) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'warning');
            $this->setRedirectBack();

            return;
        }

        $reason = $this->postedText('reason');
        $text   = $this->postedText('text');

        $template = KunenaTemplate::getInstance();

        if (method_exists($template, 'reportMessage')) {
            $template->reportMessage($message, $reason, $text);
        }

        // Load language file from the template.
        KunenaFactory::getTemplate()->loadLanguage();

        if (empty($reason) && empty($text)) {
            // Do nothing: empty subject or reason is empty
            $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORT_FORG0T_SUB_MES'), 'error');
            $this->setRedirectBack();

            return;
        }

        // A report which is not sent: what he wrote is in the form of the report again. It was lost, and he had to write it once more.
        $floodCache = null;
        $floodKey   = null;
        $keepReport = function () use (&$floodCache, &$floodKey, $topic, $reason, $text): void {
            // No report was made, so the next try does not wait.
            $floodCache?->remove($floodKey);
            $this->app->setUserState('com_kunena.reportfields', ['mesid' => (int) $this->mesid, 'id' => (int) $topic->id, 'reason' => $reason, 'text' => $text]);
            $this->setRedirect(KunenaRoute::_(
                "index.php?option=com_kunena&view=topic&layout=report&catid={$topic->category_id}&id={$topic->id}" . ($this->mesid ? '&mesid=' . (int) $this->mesid : ''),
                false,
            ));
        };

        // The flood protection of the forum is for the reports too (except for the moderators): each report sends the
        // moderators an e-mail and a notification. The time of the last report of the user is kept in a cache of its own.
        $flood = (int) $this->config->floodProtection;

        if ($flood > 0 && !$this->me->isModerator($topic->getCategory())) {
            $reportCache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController(
                'output',
                ['defaultgroup' => 'kunena_report_flood', 'caching' => true, 'lifetime' => (int) ceil($flood / 60) + 1],
            );
            $floodKey    = 'user' . (int) $this->me->userid;

            if ((int) $reportCache->get($floodKey) > time() - $flood) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_REPORT_FLOOD', $flood), 'error');
                $keepReport();

                return;
            }

            $floodCache = $reportCache;
            $floodCache->store((string) time(), $floodKey);
        }

        $acl         = KunenaAccess::getInstance();
        $emailToList = $acl->getSubscribers($topic->category_id, $topic->id, false, true, false, null, true);
        $msglink     = KunenaRoute::siteHost() . $target->getPermaUrl(null, false);

        // A plugin can handle the report (a topic in a category of the moderators, a message to them, ...).
        PluginHelper::importPlugin('kunena');

        $reportEvent = new GenericEvent(
            'onKunenaReportMessage',
            ['message' => $message, 'topic' => $topic, 'target' => $target, 'reporter' => $this->me, 'reason' => (string) $reason, 'text' => (string) $text, 'url' => $msglink, 'handled' => false],
        );
        $this->app->getDispatcher()->dispatch('onKunenaReportMessage', $reportEvent);
        $handled = (bool) $reportEvent->getArgument('handled', false);

        // An inbox stores the report for the moderators, and tells which of them do not want the e-mail as well.
        $moderatorIds = array_values(array_filter(array_map(static fn ($moderator): int => (int) ($moderator->id ?? 0), $emailToList)));
        $noMail       = [];

        if ($moderatorIds !== []) {
            // With what he wrote: without the e-mail the inbox is the only place where a moderator reads it, and it said only that a post was reported.
            $written = trim(implode("\n", array_filter([(string) $reason, (string) $text], strlen(...))));
            $noMail  = KunenaPrivate::getInstance()->notify($message, 'report', $moderatorIds, (int) $this->me->userid, $written);

            if ($noMail !== []) {
                $emailToList = array_values(array_filter($emailToList, static fn ($moderator): bool => !\in_array((int) ($moderator->id ?? 0), $noMail, true)));
            }
        }

        $emailToList = KunenaEmail::withSystemEmails($emailToList);

        // The e-mail to the moderators (it is an option) needs working mail settings.
        $mailWanted = !empty($this->config->reportMail);
        $canMail    = $mailWanted && $this->config->sendEmails && $this->config->email && MailHelper::isEmailAddress($this->config->email);

        // The moderators have the report in the inbox: it reached them. The reporter was told that it could not be sent (and it was not
        // logged) when they did not want the e-mail, or when no e-mail is sent. (The inbox gives no notification to the reporter himself.)
        $inboxed = $noMail !== [] || (array_diff($moderatorIds, [(int) $this->me->userid]) && KunenaPrivate::getInstance()->keepsNotifications());

        if (!$handled && !$canMail && !$inboxed) {
            // Without the option to mail the reports the address of the forum is not the reason.
            $reasonKey = !$this->config->sendEmails ? 'COM_KUNENA_EMAIL_DISABLED' : 'COM_KUNENA_EMAIL_INVALID';
            $this->app->enqueueMessage(Text::_($mailWanted ? $reasonKey : 'COM_KUNENA_REPORT_NOT_SEND'), 'warning');
            $keepReport();

            return;
        }

        $mailSent = false;

        if ($canMail && $emailToList !== []) {
            // The name as text (a header, not HTML): getName() escapes it, so a reporter "Tom & Jerry" was "Tom &amp; Jerry".
            $mailnamesender = !empty($this->config->emailSenderName) ? MailHelper::cleanAddress($this->config->emailSenderName) : MailHelper::cleanAddress($this->config->boardTitle . ': ' . $this->me->getName('', false));
            $mailsubject    = "[" . $this->config->boardTitle . " " . Text::_('COM_KUNENA_FORUM') . "] " . Text::_('COM_KUNENA_REPORT_MSG') . ": ";

            if ($reason) {
                $mailsubject .= $reason;
            } else {
                $mailsubject .= $topic->subject;
            }

            $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mail->setSender([$this->config->email, $mailnamesender]);
            $mail->setSubject($mailsubject);
            $mail->addReplyTo($this->me->email, $this->me->username);

            if (KunenaMailTemplate::isUsed('com_kunena.reportmessage')) {
                // The mail template of Joomla (Users, Mail Templates): one mail for each moderator.
                $poster = $message->getAuthor();
                $common = [
                    'sitename'   => $this->app->get('sitename'),
                    'boardtitle' => $this->config->boardTitle,
                    'title'      => $reason ?: $topic->subject,
                    'sender'     => $this->me->username . ' (' . $this->me->name . ')',
                    'reason'     => (string) $reason,
                    'report'     => (string) $text,
                    'poster'     => $poster->username . ' (' . $poster->name . ')',
                    'subject'    => $topic->subject,
                    'url'        => $msglink,
                ];
                // The addresses of the site with their host (emoticons, mentions): root-relative, they were broken in a mail program.
                $html   = $common + ['message' => '<div style="border-left:3px solid #dddddd;padding:4px 14px;margin:14px 0">' . KunenaParser::absoluteUrls((string) $message->displayField('message'), KunenaRoute::siteHost()) . '</div>'];
                $plain  = $common + ['message' => $message->displayField('message', false)];

                foreach ($emailToList as $emailTo) {
                    if (!MailHelper::isEmailAddress($emailTo->email)) {
                        continue;
                    }

                    $language = !empty($emailTo->id) ? KunenaUserHelper::getMailLanguage(KunenaUserHelper::get((int) $emailTo->id)) : '';

                    // A mail of its own: Joomla adds the logo and the attachments of the template at every send, the third moderator got them three times.
                    if (KunenaMailTemplate::send('com_kunena.reportmessage', $language, clone $mail, $html, $plain, ['sitename', 'boardtitle', 'title', 'sender', 'reason', 'report', 'poster', 'subject', 'url'], (string) $emailTo->email)) {
                        $mailSent = true;
                    }
                }
            } else {
                // The moderators by the language of their profile: the mail was made once, in the language of the reporter (a French
                // report went in French to every moderator), as the mail templates above do for each moderator.
                $groups = [];

                foreach ($emailToList as $emailTo) {
                    if (!MailHelper::isEmailAddress($emailTo->email)) {
                        continue;
                    }

                    $language            = !empty($emailTo->id) ? KunenaUserHelper::getMailLanguage(KunenaUserHelper::get((int) $emailTo->id)) : '';
                    $groups[$language][] = $emailTo->email;
                }

                $appLanguage     = $this->app->getLanguage();
                $currentLanguage = $appLanguage->getTag();

                foreach ($groups as $language => $receivers) {
                    $switch = $language !== '' && $language !== $currentLanguage;

                    if ($switch) {
                        KunenaFactory::loadLanguageMail('com_kunena', 'site', $language);
                    }

                    try {
                        $groupMail = clone $mail;
                        $groupMail->setSubject('[' . $this->config->boardTitle . ' ' . Text::_('COM_KUNENA_FORUM') . '] ' . Text::_('COM_KUNENA_REPORT_MSG') . ': ' . ($reason ?: $topic->subject));

                        // Render the email.
                        $layout = KunenaLayout::factory('Email/Report')->debug(false)
                            ->set('mail', $groupMail)
                            ->set('message', $message)
                            ->set('me', $this->me)
                            ->set('title', $reason)
                            ->set('content', $text)
                            ->set('messageLink', $msglink);

                        try {
                            $groupMail->setBody(trim($layout->render()));
                        } catch (Exception $e) {
                            // No mail without its text: the report is not sent, and the reporter is told.
                            $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORT_NOT_SEND') . ' ' . $e->getMessage(), 'error');
                            $keepReport();

                            return;
                        }

                        // One mail for each moderator, and the report is sent when one of them got it: the result was not read, and
                        // the reporter was told that a report was sent which the mail server had refused.
                        foreach ($receivers as $receiver) {
                            if (KunenaEmail::send($groupMail, [$receiver])) {
                                $mailSent = true;
                            }
                        }
                    } finally {
                        if ($switch) {
                            KunenaFactory::loadLanguageMail('com_kunena', 'site', $currentLanguage);
                        }
                    }
                }
            }
        }

        if ($handled || $mailSent || $inboxed) {
            if ($this->config->logModeration) {
                KunenaLog::log(
                    KunenaLog::TYPE_REPORT,
                    $log,
                    [
                        'mesid'   => $message->id,
                        'reason'  => $reason,
                        'message' => $text,
                    ],
                    $topic->getCategory(),
                    $topic,
                    $message->getAuthor(),
                );
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORT_SUCCESS'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_REPORT_NOT_SEND'), 'error');
            $keepReport();

            return;
        }

        $this->setRedirect($target->getUrl($this->return, false));
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function vote()
    {
        if ($this->refusedInReadOnlyMode()) {
            return;
        }

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $vote  = $this->app->getInput()->getInt('kpollradio', 0);
        $id    = $this->app->getInput()->getInt('id', 0);

        $topic = KunenaTopicHelper::get($id);
        $poll  = $topic->getPoll();

        try {
            $topic->tryAuthorise('poll.vote', null, true); // throw on failure
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect($topic->getUrl($this->return, false));

            return; // -- abort, do not vote
        }

        if (!$poll->getMyVotes()) {
            try {
                // Give a new vote
                $poll->saveVote($vote, $topic);
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_VOTE_SUCCESS'), 'success');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }
        } elseif (!$this->config->pollAllowVoteOne) {
            try {
                // Change existing vote
                $poll->saveVote($vote, $topic, true);
                $this->app->enqueueMessage(Text::_('COM_KUNENA_TOPIC_VOTE_CHANGED_SUCCESS'), 'success');
            } catch (Exception $e) {
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        $this->setRedirect($topic->getUrl($this->return, false));
    }

    /**
     * Unsubscribe from a topic or category with the link of a notification email.
     *
     * The link is signed, so the user does not need to log in. A request which only reads the link (GET) shows
     * the confirmation page, only a post (the confirmation form or the one-click unsubscribe of mail programs) changes anything.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function unsubscribemail()
    {
        $input = $this->app->getInput();
        $type  = $input->getCmd('type', '');
        $id    = $input->getInt('id', 0);
        $uid   = $input->getInt('uid', 0);
        $sig   = $input->getString('sig', '');

        // A list in the request (id[]=1) is no id, no type and no signature.
        if (\in_array(true, array_map(is_array(...), [$type, $id, $uid, $sig]), true) || !KunenaEmailUnsubscribe::verify($type, $id, $uid, $sig)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_INVALID'), 'error');
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena', false));

            return;
        }

        if (strtoupper($input->getMethod()) !== 'POST') {
            $query = http_build_query(['type' => $type, 'id' => $id, 'uid' => $uid, 'sig' => $sig]);
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena&view=topic&layout=unsubscribe&' . $query, false));

            return;
        }

        try {
            $done = KunenaEmailUnsubscribe::unsubscribe($type, $id, $uid);
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena', false));

            return;
        }

        if ($done) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_DONE'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_INVALID'), 'error');
        }

        $this->setRedirect(KunenaRoute::_('index.php?option=com_kunena', false));
    }
}
