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
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentFinder;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena Topics Controller
 *
 * @since   Kunena 2.0
 */
class TopicsController extends KunenaController
{
    /**
     * The tasks which change the forum: refused in read-only mode (KunenaController::execute()).
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    protected array $readOnlyRefusedTasks = [
        'permdel', 'delete', 'restore', 'approve', 'status', 'move', 'approve_posts', 'delete_posts', 'restore_posts',
        'permdel_posts',
    ];

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function none()
    {
        $this->app->enqueueMessage(Text::_('COM_KUNENA_CONTROLLER_NO_TASK'), 'error');
        $this->setRedirectBack();
    }

    /**
     * @return  boolean|null
     *
     * @throws  void
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function permdel()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return null;
        }

        $message = '';
        $ids     = array_keys($this->app->getInput()->get('topics', [], 'array'));
        $ids     = ArrayHelper::toInteger($ids);

        $topics = KunenaTopicHelper::getTopics($ids);
        // The topics on which the action was done, for the moderation log: it had an entry for every topic of the request once one of
        // them was done (also the refused ones and, for the approval, the ones which did not wait for it), as move() had.
        $done = [];

        if (!$topics) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_TOPICS_SELECTED'), 'notice');
            $this->setRedirectBack();
        } else {
            // The files of the topics which the user may delete for good, read before they are deleted. They were read for all the
            // ids of the request: the files of a topic whose delete was refused were deleted too (any member could delete the
            // files of the posts of others).
            $allowed  = array_filter($topics, static fn (KunenaTopic $topic): bool => !$topic->tryAuthorise('permdelete', null, false));
            $messages = KunenaMessageHelper::getMessagesByTopics(array_map(static fn (KunenaTopic $topic): int => (int) $topic->id, array_values($allowed))) ?: [];

            foreach ($topics as $topic) {
                try {
                    $topic->tryAuthorise('permdelete');

                    // A delete which fails (a database error) keeps the topic: it was counted as deleted, and the files of its posts
                    // were deleted below.
                    // The posts and the thanks of the users are counted once, below: for each topic it read all users of the forum.
                    if (!$topic->delete(false)) {
                        $this->app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');

                        continue;
                    }

                    $done[] = $topic;

                    $message = Text::_('COM_KUNENA_BULKMSG_DELETED');
                    KunenaCategoryHelper::recountBatch($topic->getCategory()->id);
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }

            if ($done) {
                KunenaUserHelper::recount();
                KunenaMessageThankyouHelper::recount();
            }

            // The files of the posts of the topics which were deleted.
            $deleted  = array_map(static fn ($topic): int => (int) $topic->id, $done);
            $messages = array_filter($messages, static fn (array $message): bool => \in_array((int) $message['thread'], $deleted, true));

            // Delete attachments in each message
            $finder = new KunenaAttachmentFinder();
            $finder->where('mesid', 'IN', array_keys($messages) ?: [0]);
            $attachments = $finder->find();

            if ($finder->count() > 0) {
                foreach ($attachments as $instance) {
                    $instance->exists(false);
                    unset($instance);
                }

                $query = $this->db->createQuery()->select(['a.id'])
                    ->from($this->db->quoteName('#__kunena_attachments', 'a'))
                    ->leftJoin($this->db->quoteName('#__kunena_messages', 'm') . ' ON ' . $this->db->quoteName('a.mesid') . '=' . $this->db->quoteName('m.id'))
                    // Not the uploads which wait for their message (mesid 0), as KunenaAttachmentHelper::cleanup(): the pending
                    // uploads of every user who was writing a post were removed.
                    ->where($this->db->quoteName('a.mesid') . ' > 0')
                    ->where($this->db->quoteName('m.id') . ' IS NULL');
                $this->db->setQuery($query);

                try {
                    $list = $this->db->loadObjectList('id');
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);

                    return false;
                }

                $orphanIds = array_keys($list);

                if ($orphanIds) {
                    $query = $this->db->createQuery()->delete($this->db->quoteName('#__kunena_attachments'))->where($this->db->quoteName('id') . ' IN (' . implode(',', array_map(intval(...), $orphanIds)) . ')');
                    $this->db->setQuery($query);

                    try {
                        $this->db->execute();
                    } catch (ExecutionFailureException $e) {
                        KunenaError::displayDatabaseError($e);

                        return false;
                    }
                }
            }
        }

        if ($message) {
            if ($this->config->logModeration) {
                foreach ($done as $topic) {
                    KunenaLog::log(
                        KunenaLog::TYPE_MODERATION,
                        KunenaLog::LOG_TOPIC_DESTROY,
                        ['topic_ids' => array_map(static fn ($topic): int => (int) $topic->id, $done)],
                        $topic->getCategory(),
                        $topic,
                        null
                    );
                }
            }

            $this->app->enqueueMessage($message, 'success');
        }

        $this->setRedirectBack();

        return null;
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delete()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids = array_keys($this->app->getInput()->get('topics', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $message = '';
        $topics  = KunenaTopicHelper::getTopics($ids);
        // The topics on which the action was done, for the moderation log: it had an entry for every topic of the request once one of
        // them was done (also the refused ones and, for the approval, the ones which did not wait for it), as move() had.
        $done    = [];
        $refused = false;

        if (!$topics) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_TOPICS_SELECTED'), 'notice');
            $this->setRedirectBack();
        } else {
            foreach ($topics as $topic) {
                // What is in the trash already stays as it is: its time in the trash started again, and it was logged again.
                if ((int) $topic->hold >= KunenaForum::DELETED) {
                    continue;
                }

                try {
                    $topic->tryAuthorise('delete');
                    if (!$topic->publish(KunenaForum::TOPIC_DELETED)) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }

                    $done[] = $topic;

                    $message = Text::_('COM_KUNENA_BULKMSG_DELETED');
                } catch (Exception $e) {
                    $refused = true;
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        }

        if ($message) {
            if ($this->config->logModeration) {
                foreach ($done as $topic) {
                    KunenaLog::log(
                        KunenaLog::TYPE_MODERATION,
                        KunenaLog::LOG_TOPIC_DELETE,
                        ['topic_ids' => array_map(static fn ($topic): int => (int) $topic->id, $done)],
                        $topic->getCategory(),
                        $topic,
                        null
                    );
                }
            }

            $this->app->enqueueMessage($message, 'success');
        } elseif ($topics && !$refused) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function restore()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids = array_keys($this->app->getInput()->get('topics', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $message = '';
        $topics  = KunenaTopicHelper::getTopics($ids);
        // The topics on which the action was done, for the moderation log: it had an entry for every topic of the request once one of
        // them was done (also the refused ones and, for the approval, the ones which did not wait for it), as move() had.
        $done    = [];
        $refused = false;

        if (!$topics) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_TOPICS_SELECTED'), 'notice');
            $this->setRedirectBack();
        } else {
            foreach ($topics as $topic) {
                // A topic which is not deleted is not restored: one which waits for its approval was published by "Restore", without
                // the approval (its mails, its log), as the restore of the posts leaves them already.
                if ((int) $topic->hold < KunenaForum::DELETED) {
                    continue;
                }

                try {
                    $topic->tryAuthorise('undelete');
                    if (!$topic->publish(KunenaForum::PUBLISHED)) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }

                    $done[] = $topic;

                    $message = Text::_('COM_KUNENA_POST_SUCCESS_UNDELETE');
                } catch (Exception $e) {
                    $refused = true;
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        }

        if ($message) {
            if ($this->config->logModeration) {
                foreach ($done as $topic) {
                    KunenaLog::log(
                        KunenaLog::TYPE_MODERATION,
                        KunenaLog::LOG_TOPIC_UNDELETE,
                        ['topic_ids' => array_map(static fn ($topic): int => (int) $topic->id, $done)],
                        $topic->getCategory(),
                        $topic,
                        null
                    );
                }
            }

            $this->app->enqueueMessage($message, 'success');
        } elseif ($topics && !$refused) {
            // Another moderator was first: the page came back without a word.
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function approve()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids = array_keys($this->app->getInput()->get('topics', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $message = '';
        $topics  = KunenaTopicHelper::getTopics($ids);
        // The topics on which the action was done, for the moderation log: it had an entry for every topic of the request once one of
        // them was done (also the refused ones and, for the approval, the ones which did not wait for it), as move() had.
        $done    = [];
        $refused = false;

        if (!$topics) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_TOPICS_SELECTED'), 'error');
            $this->setRedirectBack();
        } else {
            foreach ($topics as $topic) {
                try {
                    $topic->tryAuthorise('approve');
                    $wasUnapproved = $topic->hold == 1;

                    // Only a topic which waits for approval (a deleted one came back, an approved one notified again). One with only a reply which
                    // waits for its date does not, as in the approval of one topic: it was in the category without a post.
                    if (!$topic->waitsForApproval()) {
                        continue;
                    }

                    if (!$topic->publish(KunenaForum::PUBLISHED)) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }

                    $done[] = $topic;

                    $message = Text::_('COM_KUNENA_MODERATE_APPROVE_SUCCESS');

                    // The subscribers are told about a message once, as in the approval of one message: a topic which an edit
                    // of its first post sent back to review was mailed to all of them again.
                    $publishedBefore = (bool) KunenaMessageHelper::get($topic->first_post_id)->notified;

                    if (!$publishedBefore) {
                        $topic->sendNotification(null, $wasUnapproved);
                    }

                    // The users mentioned in its first post: a message which waits for approval tells none of them.
                    KunenaMessageHelper::get($topic->first_post_id, true)->sendApprovalMentionNotifications($publishedBefore);
                    $topic->notifyApprovedReplies();
                } catch (Exception $e) {
                    $refused = true;
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        }

        if ($message) {
            if ($this->config->logModeration) {
                foreach ($done as $topic) {
                    KunenaLog::log(
                        KunenaLog::TYPE_MODERATION,
                        KunenaLog::LOG_TOPIC_APPROVE,
                        ['topic_ids' => array_map(static fn ($topic): int => (int) $topic->id, $done)],
                        $topic->getCategory(),
                        $topic,
                        null
                    );
                }
            }

            $this->app->enqueueMessage($message, 'success');
        } elseif ($topics && !$refused) {
            // Another moderator was first: the page came back without a word.
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
        }

        $this->setRedirectBack();
    }

    /**
     * Set the status (the topic icon) of the selected topics: for the moderators of the category of the topic.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function status()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids    = ArrayHelper::toInteger(array_keys($this->app->getInput()->get('topics', [], 'array')));
        $icons  = KunenaFactory::getTemplate()->getUserTopicIcons();
        $iconId = $this->app->getInput()->post->getInt('status_icon', -1);

        if (!isset($icons[$iconId])) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_BULK_CHOOSE_STATUS'), 'error');
            $this->setRedirectBack();

            return;
        }

        $topics = KunenaTopicHelper::getTopics($ids);

        if (!$topics) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_TOPICS_SELECTED'), 'error');
            $this->setRedirectBack();

            return;
        }

        $count   = 0;
        $refused = false;

        foreach ($topics as $topic) {
            try {
                $topic->tryAuthorise('status');

                // It has this status already: not counted as changed, and not in the moderation log.
                if ((int) $topic->icon_id === $iconId) {
                    continue;
                }

                $topic->setIcon($iconId);
                $topic->saveChange();
                $count++;

                if ($this->config->logModeration) {
                    KunenaLog::log(
                        KunenaLog::TYPE_MODERATION,
                        KunenaLog::LOG_TOPIC_ICON,
                        ['icon_id' => $iconId],
                        $topic->getCategory(),
                        $topic
                    );
                }
            } catch (Exception $e) {
                $refused = true;
                $this->app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        if ($count) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_BULK_STATUS_CHANGED', $count), 'success');
        } elseif (!$refused) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
        }

        $this->setRedirectBack();
    }

    /**
     * Move posts or messages
     *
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

        $topics_ids   = array_keys($this->app->getInput()->get('topics', [], 'array'));
        $messages_ids = array_keys($this->app->getInput()->get('posts', [], 'array'));
        $topics       = [];
        $messages     = [];
        $success      = null;

        if (!empty($topics_ids)) {
            $topics_ids = ArrayHelper::toInteger($topics_ids);
            $topics     = KunenaTopicHelper::getTopics($topics_ids);
        } else {
            $messages_ids = ArrayHelper::toInteger($messages_ids);
            $messages     = KunenaMessageHelper::getMessages($messages_ids);
        }

        if (!$topics_ids && !$messages_ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_MESSAGES_OR_TOPICS_SELECTED'), 'notice');
            $this->setRedirectBack();

            return;
        }

        $target = KunenaCategoryHelper::get($this->app->getInput()->getInt('target', 0));

        if (empty($target->id)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ACTION_NO_CATEGORY_SELECTED'), 'notice');
            $this->setRedirectBack();

            return;
        }

        try {
            $target->tryAuthorise('read');
        } catch (Exception $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
            $this->setRedirectBack();

            return;
        }

        // The moderator may write in the target category, or moderates it (like the move of one topic).
        if (!$target->isAuthorised('topic.create') && !$target->isAuthorised('moderate')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_ACCESS'), 'error');
            $this->setRedirectBack();

            return;
        }

        // The topics which were moved, each with the category it came from, for the moderation log. The log had an entry for
        // every topic of the request once one of them was moved (also the refused ones), with the category after the move.
        $moved = [];

        if ($topics) {
            foreach ($topics as $topic) {
                try {
                    $source = $topic->getCategory();
                    $topic->tryAuthorise('move');

                    // The link of a topic which was moved: only the link went to the category, and the page told that the topic was moved.
                    if ($topic->moved_id) {
                        $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');

                        continue;
                    }

                    if ($topic->move($target) === false) {
                        continue;
                    }

                    $moved[] = [$topic, $source];
                    $success = Text::_('COM_KUNENA_ACTION_TOPIC_SUCCESS_MOVE');
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        } else {
            // The ticked posts of one topic go together into one new topic (or their topic moves when no post is left in it): moved one
            // by one, each of them became a topic of its own.
            $selected = [];

            foreach ($messages as $message) {
                try {
                    $message->tryAuthorise('move');
                    $selected[$message->thread][$message->id] = $message;
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }

            foreach ($selected as $posts) {
                $topic  = reset($posts)->getTopic();
                $source = $topic->getCategory();

                try {
                    if ($topic->move($target, array_keys($posts)) === false) {
                        continue;
                    }
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');

                    continue;
                }

                $success = Text::_('COM_KUNENA_ACTION_POST_SUCCESS_MOVE');

                // As the move of one post (TopicController::move()): the move of the ticked posts was not in the log.
                if ($this->config->logModeration) {
                    foreach ($posts as $message) {
                        KunenaLog::log(
                            KunenaLog::TYPE_MODERATION,
                            KunenaLog::LOG_POST_MODERATE,
                            [
                                'move'   => ['id' => $topic->id, 'mesid' => $message->id, 'mode' => 'selected'],
                                'target' => ['category_id' => $target->id],
                            ],
                            $source,
                            $topic,
                            $message->getAuthor()
                        );
                    }
                }
            }
        }

        if ($success !== null) {
            if ($this->config->logModeration) {
                foreach ($moved as [$topic, $source]) {
                    KunenaLog::log(
                        KunenaLog::TYPE_MODERATION,
                        KunenaLog::LOG_TOPIC_MODERATE,
                        [
                            'move'   => ['id' => $topic->id, 'mode' => 'topic'],
                            'target' => ['category_id' => $target->id],
                        ],
                        $source,
                        $topic,
                        null
                    );
                }
            }

            $this->app->enqueueMessage($success, 'success');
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
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids = array_keys($this->app->getInput()->get('topics', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $topics = KunenaTopicHelper::getTopics($ids);

        if (KunenaTopicHelper::favorite(array_keys($topics), 0)) {
            if ($this->config->logModeration) {
                foreach ($topics as $topic) {
                    // Never moderation: the user changes his own list. The moderation log told the moderators of the category which
                    // topics of others he had as favorites.
                    KunenaLog::log(
                        KunenaLog::TYPE_ACTION,
                        KunenaLog::LOG_TOPIC_UNFAVORITE,
                        ['topic_ids' => $ids],
                        $topic->getCategory(),
                        $topic,
                        null
                    );
                }
            }

            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_UNFAVORITE_YES'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_UNFAVORITED_TOPIC'), 'notice');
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
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        // Without a user id the current user is meant; the subscriptions of another user are removed by the moderators only.
        $userid = $this->app->getInput()->getInt('userid') ?: (int) $this->me->userid;

        $ids = array_keys($this->app->getInput()->get('topics', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $topics = KunenaTopicHelper::getTopics($ids);

        if ($userid != $this->me->userid) {
            $topics = array_filter($topics, fn (KunenaTopic $topic) => $this->me->isModerator($topic->getCategory()));
        }

        if ($this->me->exists() && $topics && KunenaTopicHelper::subscribe(array_keys($topics), 0, $userid)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_USER_UNSUBSCRIBE_YES'), 'success');
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_NO_UNSUBSCRIBED_TOPIC'), 'notice');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- the task name in the request (task=topics.approve_posts)
    public function approve_posts()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids = array_keys($this->app->getInput()->get('posts', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $success  = 0;
        $messages = KunenaMessageHelper::getMessages($ids);

        if (!$messages) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_MESSAGES_SELECTED'), 'notice');
        } else {
            // The first message of a topic before its replies.
            ksort($messages);

            foreach ($messages as $message) {
                try {
                    $message->tryAuthorise('approve');
                    $wasUnapproved = $message->hold == 1;

                    // Only a message which waits for approval (a deleted one came back, an approved one notified again), and not a
                    // reply which waits for its date: it was published before the date which its author chose.
                    if (!$wasUnapproved || ((int) $message->scheduled_time && !(int) $message->scheduled_review)) {
                        continue;
                    }

                    // Not a message of a topic in the trash: it published the topic again with that message only (as one approval).
                    if ((int) $message->getTopic()->hold >= KunenaForum::DELETED) {
                        $topicDeleted = true;

                        continue;
                    }

                    if ($message->waitsForFirstMessage()) {
                        $firstMessage = true;

                        continue;
                    }

                    if (!$message->publish(KunenaForum::PUBLISHED)) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }

                    $this->logPost(KunenaLog::LOG_POST_APPROVE, $message);

                    // The subscribers are told about a message once, as in the approval of one message: a reply which an edit sent
                    // back to review was mailed to all of them again (and its author got the mail of the approval again).
                    $publishedBefore = (bool) $message->notified;

                    if (!$publishedBefore) {
                        $message->processNotification(null, $wasUnapproved);
                    }

                    // The users mentioned in it: a message which waits for approval tells none of them.
                    $message->sendApprovalMentionNotifications($publishedBefore);
                    $success++;
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        }

        if ($success) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_SUCCESS'), 'success');
        }

        if (!empty($topicDeleted)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_TOPIC_DELETED'), 'notice');
        }

        if (!empty($firstMessage)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_FIRST_MESSAGE'), 'notice');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- the task name in the request (task=topics.delete_posts)
    public function delete_posts()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids = array_keys($this->app->getInput()->get('posts', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $success  = 0;
        $deleted  = false;
        $messages = KunenaMessageHelper::getMessages($ids);

        if (!$messages) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_MESSAGES_SELECTED'), 'notice');
        } else {
            foreach ($messages as $message) {
                // Deleted already, by itself or with its topic: a post which was deleted with the topic became one which was deleted by itself,
                // and stayed deleted when the topic was restored.
                if ((int) $message->hold >= KunenaForum::DELETED) {
                    $deleted = true;

                    continue;
                }

                try {
                    $message->tryAuthorise('delete');
                    if (!$message->publish(KunenaForum::DELETED)) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }

                    $this->logPost(KunenaLog::LOG_POST_DELETE, $message);

                    $success++;
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        }

        if ($success) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_DELETE'), 'success');
        } elseif ($deleted) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'), 'notice');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- the task name in the request (task=topics.restore_posts)
    public function restore_posts()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids = array_keys($this->app->getInput()->get('posts', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $success  = 0;
        $messages = KunenaMessageHelper::getMessages($ids);

        if (!$messages) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_MESSAGES_SELECTED'), 'notice');
        } else {
            foreach ($messages as $message) {
                try {
                    $message->tryAuthorise('undelete');

                    // Only a deleted message (as the restore of one message): a message which waits for a moderator (a reply held
                    // for review, a scheduled reply) was published without its approval, without the mails of the approval.
                    if ((int) $message->hold < KunenaForum::DELETED) {
                        $notDeleted = true;

                        continue;
                    }

                    // Not a message of a topic in the trash: it published the topic again with that message only (as one restore).
                    if ((int) $message->getTopic()->hold >= KunenaForum::DELETED) {
                        $topicDeleted = true;

                        continue;
                    }

                    if ($message->waitsForFirstMessage()) {
                        $firstMessage = true;

                        continue;
                    }

                    if (!$message->publish(KunenaForum::PUBLISHED)) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }

                    $this->logPost(KunenaLog::LOG_POST_UNDELETE, $message);

                    $success++;
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        }

        if ($success) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_POST_SUCCESS_UNDELETE'), 'success');
        }

        if (!empty($topicDeleted)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_TOPIC_DELETED'), 'notice');
        }

        if (!empty($firstMessage)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_APPROVE_FIRST_MESSAGE'), 'notice');
        }

        if (!empty($notDeleted)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_MODERATE_UNDELETE_NOT_DELETED'), 'notice');
        }

        $this->setRedirectBack();
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- the task name in the request (task=topics.permdel_posts)
    public function permdel_posts()
    {
        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirectBack();

            return;
        }

        $ids = array_keys($this->app->getInput()->get('posts', [], 'array'));
        $ids = ArrayHelper::toInteger($ids);

        $success  = 0;
        $messages = KunenaMessageHelper::getMessages($ids);

        if (!$messages) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_NO_MESSAGES_SELECTED'), 'notice');
        } else {
            foreach ($messages as $message) {
                try {
                    $message->tryAuthorise('permdelete');

                    // The topic counts its files again without the ones of the message (KunenaTopic::update()).
                    if (!$message->delete()) {
                        throw new Exception(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }

                    $this->logPost(KunenaLog::LOG_POST_DESTROY, $message);

                    $success++;
                } catch (Exception $e) {
                    $this->app->enqueueMessage($e->getMessage(), 'error');
                }
            }
        }

        if ($success) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_BULKMSG_DELETED'), 'success');
        }

        $this->setRedirectBack();
    }

    /**
     * The moderation log of an action on one of the selected messages of a list, as the action on one message writes it
     * (TopicController): the actions on the selected messages were not logged, a delete for good neither.
     *
     * @param   string         $log      The action (KunenaLog::LOG_POST_*).
     * @param   KunenaMessage  $message  The message.
     *
     * @since   Kunena 8.0
     */
    private function logPost(string $log, KunenaMessage $message): void
    {
        if (!$this->config->logModeration) {
            return;
        }

        $category = $message->getCategory();

        KunenaLog::log(
            $this->me->isModerator($category) ? KunenaLog::TYPE_MODERATION : KunenaLog::TYPE_ACTION,
            $log,
            ['mesid' => $message->id],
            $category,
            $message->getTopic()
        );
    }
}
