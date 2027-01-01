<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Forum.Topic
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Topic;

\defined('_JEXEC') or die();

use DateTime;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Database\KunenaTransaction;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageLock;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageQuotes;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPoll;
use Kunena\Forum\Libraries\Forum\Topic\Poll\KunenaPollHelper;
use Kunena\Forum\Libraries\Forum\Topic\Rate\KunenaRateHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUser;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\Read\KunenaTopicUserReadHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Pagination\KunenaPagination;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;
use Throwable;

/**
 * Class \Kunena\Forum\Libraries\Forum\Topic\Topic
 *
 * @property int    $id
 * @property int    $categoryId
 * @property string $subject
 * @property int    $icon_id
 * @property int    $locked
 * @property string $lock_reason
 * @property int    $answer_id
 * @property int    $hold
 * @property int    $ordering
 * @property int    $posts
 * @property int    $hits
 * @property int    $attachments
 * @property int    $poll_id
 * @property int    $moved_id
 * @property int    $first_post_id
 * @property int    $first_post_time
 * @property int    $first_post_userid
 * @property string $first_post_message
 * @property string $first_post_guest_name
 * @property int    $last_post_id
 * @property int    $last_post_time
 * @property int    $last_post_userid
 * @property string $last_post_message
 * @property string $last_post_guest_name
 * @property string $params
 * @property int    $rating
 * @property int    $count
 * @since   Kunena 6.0
 */
class KunenaTopic extends KunenaDatabaseObject
{
    /**
     * The id of the topic icon "solved" of the topic icons of Kunena.
     *
     * @since   Kunena 8.0
     */
    public const int ICON_SOLVED = 8;

    /**
     * The rules of each action. A vote of a poll is not through the shadow of a moved topic (NotMoved): the shadow keeps the
     * poll, and the vote was checked against the old category and the shadow, which is never locked (a poll of a topic moved
     * to a category the user cannot read, or closed by a lock). Nor in a topic which waits for approval or is closed for
     * inactivity (NotHold, NotInactive), as the form of the vote, which needs the reply: the form showed only the results there,
     * a request was counted all the same.
     *
     * The poll is not read through the shadow of a moved topic either (poll.read has NotMoved): the shadow stays in the old
     * category with the poll of the topic, and showed the poll, its results and its voters to the readers of that category
     * after the topic went to a category they may not read.
     *
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $actions = [
        'none'                        => [],
        'read'                        => ['Read'],
        'create'                      => ['NotExists', 'GuestWrite'],
        'reply'                       => ['Read', 'NotHold', 'GuestWrite', 'NotMoved', 'Unlocked', 'NotInactive'],
        'edit'                        => ['Read', 'NotMoved', 'Unlocked', 'Own'],
        'move'                        => ['Read'],
        'approve'                     => ['Read', 'NotMoved'],
        'delete'                      => ['Read'],
        'undelete'                    => ['Read'],
        'permdelete'                  => ['Read', 'Permdelete'],
        'favorite'                    => ['Read'],
        'subscribe'                   => ['Read'],
        'sticky'                      => ['Read'],
        'lock'                        => ['Read'],
        'status'                      => ['Read', 'NotMoved'],
        'rate'                        => ['Read', 'NotMoved', 'Unlocked'],
        'poll.read'                   => ['Read', 'NotMoved', 'Poll'],
        'poll.create'                 => ['Own'],
        'poll.edit'                   => ['Read', 'Own', 'NoVotes'],
        'poll.delete'                 => ['Read', 'Own', 'Poll'],
        'poll.vote'                   => ['Read', 'NotHold', 'NotMoved', 'NotInactive', 'Poll', 'Vote'],
        'post.read'                   => ['Read'],
        'post.thankyou'               => ['Read', 'NotMoved', 'Unlocked'],
        'post.unthankyou'             => ['Read', 'Unlocked'],
        'post.reply'                  => ['Read', 'NotHold', 'GuestWrite', 'NotMoved', 'Unlocked', 'NotInactive'],
        'post.edit'                   => ['Read', 'Unlocked'],
        'post.move'                   => ['Read'],
        'post.approve'                => ['Read'],
        'post.delete'                 => ['Read', 'Unlocked'],
        'post.undelete'               => ['Read'],
        'post.permdelete'             => ['Read', 'Permdelete'],
        'post.attachment.read'        => ['Read'],
        'post.attachment.createimage' => ['Unlocked'],
        'post.attachment.createfile'  => ['Unlocked'],
        'post.attachment.delete'      => [],
        'post.attachment.private'     => [],
        // No Read and no Unlocked for post.attachment.delete and .private, on purpose (see topic.post.attachment.delete in
        // KunenaCategory): a user removes his own files also from a locked topic, from the list of his profile.
    ];

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $id;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $unread = 0;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $lastread = 0;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $hold = 0;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $posts = 0;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $category_id = 0;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $subject = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $icon_id = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $label_id = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $locked = null;

    /**
     * @var     string
     * @since   Kunena 8.0
     */
    public mixed $lock_reason = null;

    /**
     * The id of the reply which is the accepted answer of the topic (0: none). See KunenaTopicAnswer.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public mixed $answer_id = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $ordering = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $hits = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $attachments = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $poll_id = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $moved_id = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $first_post_id = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $first_post_time = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $first_post_userid = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $first_post_message = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $first_post_guest_name = null;

    /**
     * The language of the topic: all (*) or the code of a content language of Joomla.
     *
     * @var     string
     * @since   Kunena 8.0
     */
    public mixed $language = '*';

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $last_post_id = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $last_post_time = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $last_post_userid = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $last_post_message = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $last_post_guest_name = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $rating = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $params = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $typeAlias = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $categoryId = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $myposts = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $my_last_post_id = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $favorite = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $title = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $titleName = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $titleCount = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $count = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $link = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $percent = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $avatar = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_table = 'KunenaTopics';

    /**
     * @var     DatabaseDriver|void
     * @since   Kunena 6.0
     */
    protected mixed $_db = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_authcache = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_authccache = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_authfcache = [];

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected mixed $_hold = 1;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected mixed $_posts = 0;

    /**
     * What a moderator changes, as it was loaded or saved: another value in the object is a change of this request.
     *
     * @since   Kunena 8.0
     */
    protected array $_loaded = [];

    /**
     * @var     KunenaPagination|null
     * @since   Kunena 6.0
     */
    protected mixed $_pagination = null;

    /**
     * @param   mixed  $properties  properties
     *
     * @throws  Exception
     * @since   Kunena 6.0
     *
     * @internal
     */
    public function __construct($properties = null)
    {
        if (!empty($this->id)) {
            $this->_exists = true;
            $this->_hold   = $this->hold;
            $this->_posts  = $this->posts;
            $this->_loaded = $this->moderated();
        } else {
            parent::__construct($properties);
        }

        $this->_db = Factory::getContainer()->get('DatabaseDriver');
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseGuestWrite(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check if user is guest and they can create or reply topics
        if ($user->userid == 0 && !KunenaFactory::getConfig()->pubWrite) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN'), 401);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     */
    protected function authoriseNotExists(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that topic does not exist
        if ($this->_exists) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     */
    protected function authoriseNotHold(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that topic is not unapproved or deleted
        if ($this->hold) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        return null;
    }

    /**
     * A topic without a new message for a long time can not get a reply (moderators can): old topics are not raised.
     *
     * @param   KunenaUser  $user  user
     *
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function authoriseNotInactive(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        if ($this->isInactive() && !$user->isModerator($this->getCategory())) {
            return new KunenaExceptionAuthorise(Text::sprintf('COM_KUNENA_POST_ERROR_TOPIC_INACTIVE', $this->getInactiveLockDays()), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @since   Kunena 6.0
     */
    protected function authoriseNotMoved(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that topic is not moved
        if ($this->moved_id) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseNoVotes(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        $poll   = $this->getPoll();
        $config = KunenaFactory::getConfig();

        if ($poll->exists() && $poll->getUserCount() && !$config->allowUserEditPoll) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_ONGOING_POLL'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseOwn(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Guests cannot own a topic.
        if (!$user->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_NOT_MODERATOR'), 401);
        }

        // Check that topic owned by the user or user is a moderator
        $usertopic = $this->getUserTopic($user);

        // The row of a topic which waits for its approval has no owner (it counts the published posts only): the poll of a new topic in a
        // category with review was refused, and lost.
        if (!$usertopic->owner && !$this->isUnapprovedOf($user) && !$user->isModerator($this->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_NOT_MODERATOR'), 403);
        }

        return null;
    }

    /**
     * Check if user has the right to perm delete the message
     *
     * @param   KunenaUser  $user  user
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authorisePermdelete(KunenaUser $user): false|KunenaExceptionAuthorise|null
    {
        $config = KunenaFactory::getConfig();

        // The administrators always; a moderator (also a global one) when the option allows it to the moderators.
        if ($user->isAdmin()) {
            return false;
        }

        if (($user->isModerator($this->getCategory()) && !$config->moderatorPermDelete) || !$user->isModerator($this->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authorisePoll(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that user can vote
        $poll = $this->getPoll();

        if (!$poll->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_NO_POLL'), 404);
        }

        // The poll belongs to the first post: while that waits for its approval (after an edit) in a topic which stays public, only its
        // author and the moderators see the poll, which nobody has looked at.
        if ((int) $this->hold === KunenaForum::PUBLISHED && !$user->isModerator($this->getCategory())) {
            $first = $this->_db->setQuery(
                $this->_db->createQuery()
                    ->select($this->_db->quoteName(['hold', 'userid']))
                    ->from($this->_db->quoteName('#__kunena_messages'))
                    ->where($this->_db->quoteName('thread') . ' = ' . (int) $this->id)
                    ->where($this->_db->quoteName('hold') . ' < ' . KunenaForum::DELETED)
                    ->order($this->_db->quoteName('time') . ', ' . $this->_db->quoteName('id')),
                0,
                1,
            )->loadObject();

            if ($first && (int) $first->hold === KunenaForum::UNAPPROVED && (!$user->exists() || (int) $first->userid !== (int) $user->userid)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_NO_POLL'), 404);
            }
        }

        return null;
    }

    /**
     * Is the topic unapproved (hold 1) and started by this logged-in user? A topic started by a guest belongs to nobody.
     *
     * @param   KunenaUser  $user  user
     *
     * @since   Kunena 8.0
     */
    public function isUnapprovedOf(KunenaUser $user): bool
    {
        return (int) $this->hold === 1 && $user->exists() && (int) $user->userid > 0
            && (int) $this->first_post_userid === (int) $user->userid;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseRead(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that user can read topic
        if (!$this->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 404);
        }

        // In a category where the users only see their own topics, only the starter of the topic and the moderators can read it. His first
        // post can wait for approval again (an edit): the answer of a moderator is the first post then, and he was shut out of his topic.
        // Not a reply of his which waits: it opened the topic of another member which a moderator had moved here.
        if (
            $this->getCategory()->params->get('ownTopicsOnly') && !$user->isModerator($this->getCategory())
            && (!$user->exists() || ($this->first_post_userid != $user->userid && !KunenaTopicHelper::hasUnapprovedOf((int) $this->id, (int) $user->userid, true)))
        ) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), $user->exists() ? 403 : 401);
        }

        // The author reads his own topic while it waits for approval.
        if ($this->hold == 1 && $this->isUnapprovedOf($user)) {
            return null;
        }

        if ($this->hold) {
            if (!$user->exists()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 401);
            }

            $access = KunenaAccess::getInstance();
            $hold   = $access->getAllowedHold($user, $this->category_id, false);

            if (!\in_array($this->hold, $hold)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
            }
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseUnlocked(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that topic is not locked or user is a moderator
        if ($this->locked && !$user->isModerator($this->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_TOPIC_LOCKED'), 403);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseVote(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // Check that user can vote
        $config = KunenaFactory::getConfig();
        $poll   = $this->getPoll();
        $votes  = $poll->getMyVotes($user);

        if ($votes && $config->pollAllowVoteOne) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_VOTE_ONLY_ONCE'), 403);
        }

        // "Maximum Number of Votes Per User", when more than one vote is allowed: each vote counts, a changed one too. It was checked
        // only with "Single Vote Only", which refuses a second vote before, so the setting did nothing.
        if (KunenaPoll::isOutOfVotes((int) $votes, (bool) $config->pollAllowVoteOne, (int) $config->pollNbVotesByUser)) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_VOTE_TOO_MANY_TIMES'), 403);
        }

        if (!$config->pollAllowVoteOne && $votes) {
            // The time between two votes, "HH:MM:SS" (a number alone is seconds). The seconds are compared: the text of the
            // difference ("%H:%I:%S") started again at 00 after a day, and refused a vote a day later. (A second check added the
            // time of the last vote, a date, as a number: 2026 plus the setting, which never refused a vote.)
            $parts = array_reverse(array_map(intval(...), explode(':', (string) $config->pollTimeBtVotes)));
            $wait  = ($parts[0] ?? 0) + 60 * ($parts[1] ?? 0) + 3600 * ($parts[2] ?? 0);

            // The vote time is stored in UTC
            $objTimeZone = new DateTimeZone('UTC');
            $date_a      = new DateTime((string) $poll->getMyTime($user), $objTimeZone);
            $date_b      = new DateTime('now', $objTimeZone);

            if ($wait > 0 && $date_b->getTimestamp() - $date_a->getTimestamp() < $wait) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_TOPIC_VOTE_NEED_TO_WAIT_BEFORE_TO_CHANGE_VOTE'), 403);
            }
        }

        if ($this->locked) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_VOTE_POLL_TOPIC_LOCKED'), 403);
        }

        if ($poll->polltimetolive != '1000-01-01 00:00:00' && $poll->getTimeToLive() < Factory::getDate()->toUnix()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_LIB_TOPIC_AUTHORISE_FAILED_VOTE_POLL_EXPIRED'), 403);
        }

        return null;
    }

    /**
     * Method to delete the \Kunena\Forum\Libraries\Forum\Topic\Topic object from the database.
     *
     * @param   bool  $recount  recount
     *
     * @return  boolean  True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delete($recount = true): bool
    {
        if (!$this->exists()) {
            return true;
        }

        // The address has to be made while the topic still exists: the search engines get a 410 Gone for it.
        $goneUrl = $this->moved_id == 0 ? KunenaTopicRedirect::getOldUrl($this) : '';

        if (!parent::delete()) {
            return false;
        }

        if ($goneUrl !== '') {
            KunenaTopicRedirect::add($goneUrl);
        }

        if ($this->moved_id == 0) {
            KunenaTopicTags::delete((int) $this->id);
        }

        // Clear authentication cache
        $this->_authfcache = [];
        $this->_authccache = [];
        $this->_authcache  = [];

        // NOTE: shadow topic doesn't exist, DO NOT DELETE OR CHANGE ANY EXTERNAL INFORMATION
        if ($this->moved_id == 0) {
            $db = Factory::getContainer()->get('DatabaseDriver');

            // The files of the messages go with them (their row, and the file on the disk when the row is gone): they stayed, as rows
            // without a message and as files which the site serves without the protection (the purge of the trash in the backend).
            $mesids = $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__kunena_messages'))
                    ->where($db->quoteName('thread') . ' = ' . (int) $this->id),
            )->loadColumn();

            foreach (KunenaAttachmentHelper::getByMessage(array_map(intval(...), $mesids), 'none') as $attachment) {
                $attachment->delete();
            }

            // The shadows of the topic (left in the categories it was moved from) go with it: they stayed in the lists of their
            // category, as links to a page which is gone.
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_topics'))
                ->where($db->quoteName('moved_id') . ' = :moved_id');
            $query->bind(':moved_id', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete user topics
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_user_topics'))
                ->where($db->quoteName('topic_id') . ' = :topic_id');
            $query->bind(':topic_id', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete user read
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_user_read'))
                ->where($db->quoteName('topic_id') . ' = :topic_id');
            $query->bind(':topic_id', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            if ($this->poll_id) {
                // Delete poll (users)
                $query = $db->createQuery();
                $query->delete($db->quoteName('#__kunena_polls_users'))
                    ->where($db->quoteName('pollid') . ' = :pollid');
                $query->bind(':pollid', $this->poll_id, ParameterType::INTEGER);
                $queries[] = $query;

                // Delete poll (options)
                $query = $db->createQuery();
                $query->delete($db->quoteName('#__kunena_polls_options'))
                    ->where($db->quoteName('pollid') . ' = :pollid');
                $query->bind(':pollid', $this->poll_id, ParameterType::INTEGER);
                $queries[] = $query;

                // Delete poll
                $query = $db->createQuery();
                $query->delete($db->quoteName('#__kunena_polls'))
                    ->where($db->quoteName('id') . ' = :id');
                $query->bind(':id', $this->poll_id, ParameterType::INTEGER);
                $queries[] = $query;
            }

            // Delete thank yous
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_thankyou'))
                ->where($db->quoteName('postid') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE ' . $db->quoteName('thread') . ' = :thread)');
            $query->bind(':thread', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete the record of the rewarded thank yous
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_thankyou_rewards'))
                ->where($db->quoteName('message_id') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE ' . $db->quoteName('thread') . ' = :thread)');
            $query->bind(':thread', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete reactions
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_reactions'))
                ->where($db->quoteName('message_id') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE ' . $db->quoteName('thread') . ' = :thread)');
            $query->bind(':thread', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete the edit history
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_messages_history'))
                ->where($db->quoteName('message_id') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE ' . $db->quoteName('thread') . ' = :thread)');
            $query->bind(':thread', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete the posts collected for the digests
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_digest'))
                ->where($db->quoteName('message_id') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE ' . $db->quoteName('thread') . ' = :thread)');
            $query->bind(':thread', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete the bookmarks
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_bookmarks'))
                ->where($db->quoteName('message_id') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE ' . $db->quoteName('thread') . ' = :thread)');
            $query->bind(':thread', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete the private messages of the posts (their text was left in the database for good, shown nowhere)
            $queries[] = KunenaPrivateMessage::deleteOfMessagesQuery(
                'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE ' . $db->quoteName('thread') . ' = ' . (int) $this->id,
            );

            // Delete all messages text (first: the texts are found by their messages, which are deleted next)
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_messages_text'))
                ->where($db->quoteName('mesid') . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__kunena_messages') . ' WHERE ' . $db->quoteName('thread') . ' = :thread)');
            $query->bind(':thread', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete all messages
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_messages'))
                ->where($db->quoteName('thread') . ' = :thread');
            $query->bind(':thread', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            // Delete rating
            $query = $db->createQuery();
            $query->delete($db->quoteName('#__kunena_rate'))
                ->where($db->quoteName('topic_id') . ' = :topic_id');
            $query->bind(':topic_id', $this->id, ParameterType::INTEGER);
            $queries[] = $query;

            foreach ($queries as $query) {
                $db->setQuery($query);

                try {
                    $db->execute();
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);

                    return false;
                }
            }

            // A topic which was shown (not one of the trash, which its category counts no more) leaves the counters of its
            // category: the topics, the posts and the last post. They kept the deleted topic: the category still counted it and
            // named it its last topic, a link to a page which is gone.
            // The stored state counts too: the permanent delete of the last message of a topic marks it deleted first (update(), no
            // visible post), and the category kept the topic, its post and its last post.
            if ((int) $this->hold === KunenaForum::PUBLISHED || (int) $this->_hold === KunenaForum::PUBLISHED) {
                KunenaCategoryHelper::recountBatch([(int) $this->category_id]);
            }

            // The statistics of the forum (KunenaStatistics) are counted when they are shown, they have nothing to recount.
            if ($recount) {
                KunenaUserHelper::recount();
                KunenaMessageThankyouHelper::recount();
            }

            // The entries of the topic in the activity streams, wherever it is deleted for good: only the list of the topics on the site told
            // the integrations, not the page of the topic nor the trash of the backend.
            KunenaFactory::getActivityIntegration()->onAfterDeleteTopic($this);
        }

        return true;
    }

    /**
     * @since   Kunena 6.0
     */
    protected function delta(): int
    {
        if (!$this->hold && $this->_hold) {
            // Create or publish topic
            return 1;
        }

        if ($this->hold && !$this->_hold) {
            // Delete or unpublish topic
            return -1;
        }

        return 0;
    }

    /**
     * @param   string  $field  field
     *
     * @return  integer|string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function displayField(string $field)
    {
        return match ($field) {
            'id'      => \intval($this->id),
            'subject' => KunenaParser::parseText($this->subject),
            default   => '',
        };
    }

    /**
     * @param   null|bool  $exists  exists
     *
     * @since   Kunena 6.0
     */
    public function exists($exists = null): bool
    {
        if ($exists !== null) {
            $this->_hold   = $this->hold;
            $this->_posts  = $this->posts;
            $this->_loaded = $this->moderated();
        }

        return parent::exists($exists);
    }

    /**
     * Favorite / unfavorite user to this topic.
     *
     * @param   bool   $value  True for favorite, false for unfavorite.
     * @param   mixed  $user   user
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function favorite($value = true, $user = null): bool
    {
        $usertopic           = $this->getUserTopic($user);
        $usertopic->favorite = (int) $value;

        try {
            $saved = $usertopic->save();
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        return $saved;
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getActions(): string
    {
        $txt = '';

        if ($this->ordering) {
            $txt = $this->getCategory()->class_sfx ? $txt : $txt . '-stickymsg';
        }

        if ($this->hold == 1) {
            $txt .= ' unapproved';
        } else {
            if ($this->hold) {
                $txt .= ' deleted';
            }
        }

        if ($this->moved_id > 0) {
            $txt .= ' moved';
        }

        if ($this->locked) {
            $txt .= ' locked';
        }

        return $txt;
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAuthor(): KunenaUser
    {
        return KunenaUserHelper::getAuthor($this->first_post_userid, $this->first_post_guest_name);
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getCategory(): KunenaCategory
    {
        return KunenaCategoryHelper::get($this->category_id);
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getFirstPostAuthor(): KunenaUser
    {
        return KunenaUserHelper::getAuthor($this->first_post_userid, $this->first_post_guest_name);
    }

    /**
     * @since   Kunena 6.0
     */
    public function getFirstPostTime(): KunenaDate
    {
        return new KunenaDate($this->first_post_time);
    }

    /**
     * @since   Kunena 6.0
     */
    public function getHits(): int
    {
        return $this->hits;
    }

    /**
     * Give the topic an icon. A topic which is not solved any more has no accepted answer, as with "Mark as not solved": the box "Accepted answer"
     * stayed on a topic which got another icon in the list, in its form or as it was moved.
     *
     * @param   int  $iconId  The icon.
     *
     * @since   Kunena 8.0
     */
    public function setIcon(int $iconId): void
    {
        if ((int) $this->icon_id === self::ICON_SOLVED && $iconId !== self::ICON_SOLVED) {
            $this->answer_id = 0;
        }

        $this->icon_id = $iconId;
    }

    /**
     * @param   string  $category_icon  icon
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getIcon($category_icon = ''): string
    {
        return KunenaFactory::getTemplate()->getTopicIcon($this);
    }

    /**
     * The number of days without a new message after which the topic gets closed for replies: the setting of the
     * category, else the global one (0 is never).
     *
     * @since   Kunena 8.0
     */
    public function getInactiveLockDays(): int
    {
        $days = $this->getCategory()->params->get('inactiveLockDays', '');

        // An empty setting of the category uses the global one.
        if ($days === '' || $days === null) {
            // The option is not in the stored configuration until it has been saved once.
            $config = KunenaConfig::getInstance();
            $days   = $config->inactiveLockDays ?? 0;
        }

        return max(0, (int) $days);
    }

    /**
     * Returns \Kunena\Forum\Libraries\Forum\Topic\Topic object.
     *
     * @param   int   $identifier  The topic to load - Can be only an integer.
     * @param   bool  $reset       reset
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance($identifier = null, $reset = false): self
    {
        return KunenaTopicHelper::get($identifier, $reset);
    }

    /**
     * @param   mixed        $user  user
     * @param   bool|string  $glue  glue
     *
     * @since   Kunena 6.0
     */
    public function getKeywords($user = null, $glue = false): void
    {
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getLastPostAuthor(): KunenaUser
    {
        return KunenaUserHelper::getAuthor($this->last_post_userid, $this->last_post_guest_name);
    }

    /**
     * @since   Kunena 6.0
     */
    public function getLastPostTime(): KunenaDate
    {
        return new KunenaDate($this->last_post_time);
    }

    /**
     * @param   int     $limitstart  Null if all pages need to be active.
     * @param   int     $limit       limit
     * @param   int     $display     display
     * @param   string  $prefix      prefix
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function getPagination($limitstart = 0, $limit = 6, $display = 4, $prefix = ''): ?KunenaPagination
    {
        if (!$this->_pagination) {
            // The posts which the reader sees, as the page of the topic: for a moderator the waiting and deleted ones too. The last page of the
            // topic had no link in the lists.
            $this->_pagination = new KunenaPagination($this->getTotal(), $limitstart, $limit, $prefix);
            $this->_pagination
                ->setUri($this->getUri())
                ->setDisplayedPages($display);

            if ($limitstart == null) {
                $this->_pagination->pagesCurrent = 0;
            }
        }

        return $this->_pagination;
    }

    /**
     * Get permanent topic URL without domain.
     *
     * If you want to add domain (for email etc), you can prepend the output with this:
     * Uri::getInstance()->toString(array('scheme', 'host', 'port'))
     *
     * @param   KunenaCategory  $category  category
     * @param   bool            $xhtml     xhtml
     * @param   string          $action    action
     *
     * @return  bool|string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getPermaUrl($category = null, $xhtml = true, $action = null)
    {
        return $this->getUrl($category, $xhtml, $action);
    }

    /**
     * @return  KunenaPoll
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getPoll()
    {
        $poll           = KunenaPollHelper::get($this->poll_id);
        $poll->threadid = $this->id;

        return $poll;
    }

    /**
     * @param   int             $mesid      mesid
     * @param   string|null     $direction  direction
     * @param   mixed           $hold       hold
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getPostLocation(int $mesid, $direction = null, $hold = null): int
    {
        $direction ??= KunenaUserHelper::getMyself()->getMessageOrdering();

        if (!isset($this->lastread)) {
            $this->lastread = $this->last_post_id;
            $this->unread   = 0;
        }

        if ($mesid == 'unread') {
            $mesid = $this->lastread;
        }

        // The shortcuts count the published posts ($this->posts): not for a user who sees his own messages which wait for approval
        // in the topic too (KunenaMessageHelper::getLocation() counts them), the first and the last post were on another page.
        $me = KunenaUserHelper::getMyself();

        if (($this->moved_id || !$me->isModerator($this->getCategory())) && !($me->exists() && $this->hasUnapprovedOf((int) $me->userid))) {
            if ($mesid == $this->first_post_id) {
                return $direction == 'asc' ? 0 : $this->posts - 1;
            }

            if ($mesid == $this->last_post_id) {
                return $direction == 'asc' ? $this->posts - 1 : 0;
            }

            // Any other message is counted below. A third shortcut compared the id of the message with the number of the unread
            // messages: a message whose id was that number (a young forum) opened the page of the first unread message.
        }

        if ($mesid == 'first') {
            $direction = ($direction == 'asc' ? 0 : 'both');
        }

        if ($mesid == 'last') {
            $direction = ($direction == 'asc' ? 'both' : 0);
        }

        return KunenaMessageHelper::getLocation($mesid, $direction, $hold);
    }

    /**
     * Has the user messages in the topic which wait for approval (he sees them on the page of the topic)?
     *
     * @param   int  $userid  The user.
     *
     * @since   Kunena 8.0
     */
    public function hasUnapprovedOf(int $userid): bool
    {
        if (!$this->id) {
            return false;
        }

        return KunenaTopicHelper::hasUnapprovedOf((int) $this->id, $userid);
    }

    /**
     * @param   mixed  $hold  hold
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getReplies($hold = null): int
    {
        return max($this->getTotal($hold) - 1, 0);
    }

    /**
     * Return the number of rating given to the topic
     *
     * @since   Kunena 5.1.3
     */
    public function getReviewCount(): int
    {
        return (int) KunenaRateHelper::getCount($this->id);
    }

    /**
     * Get published state in text.
     *
     * @since   Kunena 4.0
     */
    public function getState(): string
    {
        switch ($this->hold) {
            case 0:
                return 'published';
            case 1:
                return 'unapproved';
            case 2:
            case 3:
                return 'deleted';
        }

        return 'unknown';
    }

    /**
     * Get the table relevant properties. Override for your specific Object
     *
     * @return array    Assocative array with the propertie values of table
     *
     * @since   Kunena 6.4
     */
    protected function getTableProperties(): array
    {
        return [
            'id'                    => $this->id,
            'category_id'           => $this->category_id,
            'subject'               => $this->subject,
            'icon_id'               => $this->icon_id,
            'label_id'              => $this->label_id,
            'locked'                => $this->locked,
            'lock_reason'           => $this->lock_reason,
            'answer_id'             => $this->answer_id,
            'hold'                  => $this->hold,
            'ordering'              => $this->ordering,
            'posts'                 => $this->posts,
            'hits'                  => $this->hits,
            'attachments'           => $this->attachments,
            'poll_id'               => $this->poll_id,
            'moved_id'              => $this->moved_id,
            'first_post_id'         => $this->first_post_id,
            'first_post_time'       => $this->first_post_time,
            'first_post_userid'     => $this->first_post_userid,
            'first_post_message'    => $this->first_post_message,
            'first_post_guest_name' => $this->first_post_guest_name,
            'last_post_id'          => $this->last_post_id,
            'last_post_time'        => $this->last_post_time,
            'last_post_userid'      => $this->last_post_userid,
            'last_post_message'     => $this->last_post_message,
            'last_post_guest_name'  => $this->last_post_guest_name,
            'rating'                => $this->rating,
            'params'                => $this->params,
            'language'              => $this->language ?: '*',
        ];
    }

    /**
     * Resolve/get current topic.
     *
     * @return  KunenaTopic  Returns this topic or move target if this was moved.
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getTopic(): self
    {
        $ids   = [];
        $topic = $this;

        // If topic has been moved, find the new topic
        while ($topic->moved_id) {
            if (isset($ids[$topic->moved_id])) {
                throw new RuntimeException(Text::_('COM_KUNENA_VIEW_TOPIC_ERROR_LOOP'), 500);
            }

            $ids[$topic->moved_id] = 1;
            $topic                 = KunenaTopicHelper::get($topic->moved_id);
        }

        return $topic;
    }

    /**
     * @param   mixed  $hold  hold
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getTotal($hold = null): int
    {
        if ($this->moved_id || !KunenaUserHelper::getMyself()->isModerator($this->getCategory())) {
            return max($this->posts, 0);
        }

        return KunenaMessageHelper::getLocation($this->last_post_id, 'both', $hold) + 1;
    }

    /**
     * @param   mixed                       $category  category
     * @param   KunenaMessage|string|null   $action    action
     * @param   int                         $Itemid    itemid
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getUri($category = null, $action = null, $Itemid = 0): Uri
    {
        // The place of a moved topic keeps no posts: its link to the last post (or to a page) opened the first post of the topic, as the
        // redirect to the new place has no page. The link goes to the new place itself, for who may read it there.
        if ($this->moved_id && ($action instanceof KunenaMessage || (string) $action !== '')) {
            try {
                $target = $this->getTopic();

                if ($target->exists() && $target->isAuthorised('read')) {
                    return $target->getUri(null, $action);
                }
            } catch (RuntimeException) {
                // Moved in a circle: the page of the topic tells it.
            }
        }

        $category = $category ? KunenaCategoryHelper::get($category) : $this->getCategory();
        if ($Itemid == 0) {
            $Itemid   = KunenaRoute::getCategoryItemid($category);
        }

        if ($action instanceof KunenaMessage) {
            $message = $action;
            $action  = 'post' . $message->id;
        }

        $uri = Uri::getInstance("index.php?option=com_kunena&view=topic&catid={$category->id}&id={$this->id}&action={$action}&Itemid={$Itemid}");

        if ($uri->getVar('action') !== null) {
            $uri->delVar('action');
            $mesid = 0;
            $limit = max(1, \intval(KunenaFactory::getConfig()->messagesPerPage));

            if (isset($message)) {
                $mesid = $message->id;
            } elseif ((string) $action === (string) (int) $action) {
                if ($action > 0) {
                    $uri->setVar('limitstart', $action * $limit);
                }
            } else {
                switch ($action) {
                    case 'first':
                        $mesid = $this->first_post_id;
                        break;
                    case 'last':
                        $mesid = $this->last_post_id;
                        break;
                    case 'unread':
                        // Special case, improves caching
                        $uri->setVar('layout', 'unread');

                        // $mesid = $this->lastread ? $this->lastread : $this->last_post_id;
                        break;
                }
            }

            if ($mesid) {
                $uri->setFragment((string) $mesid);

                // The threaded layout shows one post, and the server never sees the anchor: the link to a reply (the last post, a reply
                // which was just sent) opened the first post of the topic.
                if (Factory::getApplication()->isClient('site') && KunenaUserHelper::getMyself()->getTopicLayout() === 'threaded') {
                    $uri->setVar('mesid', $mesid);
                }

                $limitstart = \intval($this->getPostLocation($mesid) / $limit) * $limit;

                if ($limitstart) {
                    $uri->setVar('limitstart', $limitstart);
                }
            }
        }

        return $uri;
    }

    /**
     * @param   mixed                      $category  category
     * @param   bool                       $xhtml     xhtml
     * @param   KunenaMessage|string|null  $action    action
     * @param   int                        $itemid    itemid
     *
     * @return  bool|string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUrl($category = null, $xhtml = true, $action = null, $itemid = 0)
    {
        return KunenaRoute::getTopicUrl(
            $this,
            $xhtml,
            $action,
            $category ? KunenaCategoryHelper::get($category) : $this->getCategory(),
            $itemid,
        );
    }

    /**
     * @param   mixed  $user  user
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUserInfo($user = null): KunenaTopicUser
    {
        return KunenaTopicUserHelper::get($this->id, $user);
    }

    /**
     * @param   mixed  $user  user
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUserTopic($user = null): KunenaTopicUser
    {
        return KunenaTopicUserHelper::get($this, $user);
    }

    /**
     * @param   mixed  $user  user
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function hasNew($user = null): bool
    {
        $user = KunenaUserHelper::get($user);

        if (!KunenaFactory::getConfig()->showNew || !$user->exists()) {
            return false;
        }

        $session = KunenaFactory::getSession();

        if ($this->last_post_time <= $session->getAllReadTime()) {
            return false;
        }

        $userinfo = KunenaCategoryUserHelper::get($this->getCategory(), $user);

        if ($userinfo->allreadtime && $this->last_post_time <= $userinfo->allreadtime) {
            return false;
        }

        $read = KunenaTopicUserReadHelper::get($this, $user);

        return $this->last_post_time > $read->time;
    }

    /**
     * Increase hit counter for this topic.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function hit(): void
    {
        $app     = Factory::getApplication();
        $lasthit = $app->getUserState('com_kunena.topic.lasthit');

        if ($lasthit == $this->id) {
            return;
        }

        // Update only hit - not entire object
        $table     = $this->getTable();
        $table->id = $this->id;

        if ($table->hit()) {
            $this->hits++;
            $app->setUserState('com_kunena.topic.lasthit', $this->id);
        }
    }

    /**
     * Returns true if user is authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public function isAuthorised($action = 'read', ?KunenaUser $user = null): bool
    {
        if (KunenaFactory::getConfig()->readOnly) {
            // Special case to ignore authorisation. ('none' asks for no right: the posts of the trash and of a user were not found.)
            if ($action != 'read' && $action != 'none') {
                return false;
            }
        }

        return !$this->tryAuthorise($action, $user, false);
    }

    /**
     * Is the last message of the topic older than the days after which a topic is closed for replies.
     *
     * @since   Kunena 8.0
     */
    public function isInactive(): bool
    {
        $days = $this->getInactiveLockDays();

        return $days > 0 && $this->exists() && $this->last_post_time && $this->last_post_time < (time() - $days * 86400);
    }

    /**
     * Method to load a \Kunena\Forum\Libraries\Forum\Topic\Topic object by id.
     *
     * @param   int|null  $id  The topic id to be loaded.
     *
     * @return  boolean  True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function load($id = null): bool
    {
        $exists        = parent::load($id);
        $this->_hold   = $this->hold ?? 1;
        $this->_posts  = $this->posts;
        $this->_loaded = $this->moderated();

        return $exists;
    }

    /**
     * The first or the last message of the topic in its state (by time, then by id), with its text.
     *
     * The time is found first (MIN() or MAX() in the key of the topic, its state and the time), then the message at that time: with
     * ORDER BY time LIMIT 1, MySQL walked the key of the time of all the messages of the forum for a topic with many messages, and
     * read every message which is older (or newer) than the topic (0.5 s for a topic of 20,000 messages in 500,000).
     *
     * @param   bool  $last  The last message, else the first.
     *
     * @return  object|null  The message, null when the topic has none in its state.
     *
     * @since   Kunena 8.0
     */
    protected function loadEdgePost(bool $last): ?object
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $where = $db->quoteName('thread') . ' = ' . (int) $this->id . ' AND ' . $db->quoteName('hold') . ' = ' . (int) $this->hold;

        $time = $db->createQuery()
            ->select(($last ? 'MAX(' : 'MIN(') . $db->quoteName('time') . ')')
            ->from($db->quoteName('#__kunena_messages'))
            ->where($where);

        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__kunena_messages', 'm'))
            ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('t.mesid') . ' = ' . $db->quoteName('m.id'))
            ->where($db->quoteName('m.thread') . ' = ' . (int) $this->id)
            ->where($db->quoteName('m.hold') . ' = ' . (int) $this->hold)
            ->where($db->quoteName('m.time') . ' = (' . $time . ')')
            ->order($db->quoteName('m.id') . ($last ? ' DESC' : ' ASC'))
            ->setLimit(1);

        // An error of the database is no "topic without posts": the caller deleted the whole topic for good then.
        $post = $db->setQuery($query)->loadObject();

        if (!$post) {
            // No message at that time has a text (a message whose text is missing): the first or last message which has one,
            // as before.
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__kunena_messages', 'm'))
                ->innerJoin($db->quoteName('#__kunena_messages_text', 't') . ' ON ' . $db->quoteName('t.mesid') . ' = ' . $db->quoteName('m.id'))
                ->where($db->quoteName('m.thread') . ' = ' . (int) $this->id)
                ->where($db->quoteName('m.hold') . ' = ' . (int) $this->hold)
                ->order($db->quoteName('m.time') . ($last ? ' DESC' : ' ASC') . ', ' . $db->quoteName('m.id') . ($last ? ' DESC' : ' ASC'))
                ->setLimit(1);

            $post = $db->setQuery($query)->loadObject();
        }

        return $post ?: null;
    }

    /**
     * @param   int     $value   value
     * @param   string  $reason  The reason of the lock, cleared when the topic is unlocked
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function lock($value = 1, string $reason = ''): bool
    {
        $this->locked      = (int) $value;
        $this->lock_reason = $this->locked ? $reason : '';

        return $this->saveChange();
    }

    /**
     * @param   mixed  $user  user
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function markRead($user = null): bool
    {
        $user = KunenaUserHelper::get($user);

        // Nobody is logged in on the command line (the scheduler task): no identity.
        if (!KunenaFactory::getConfig()->showNew || !$user->exists() || (Factory::getApplication()->getIdentity()?->guest ?? true)) {
            return false;
        }

        // Read up to the last post which the page shows, not up to now: a reply which waited for approval, or which was being sent, has an
        // earlier time, so it never became new for who had opened the topic in between.
        $read             = KunenaTopicUserReadHelper::get($this, $user);
        $read->time       = max((int) $read->time, (int) $this->last_post_time);
        $read->message_id = $this->last_post_id;
        $read->save();

        return true;
    }

    /**
     * Move topic or parts of it into another category or topic.
     *
     * @param   object  $target        Target \Kunena\Forum\Libraries\Forum\Category\Category or
     *                                 \Kunena\Forum\Libraries\Forum\Topic\Topic
     * @param   mixed       $ids           false, array of message Ids or Joomla\CMS\Date\Date
     * @param   bool        $shadow        Leave visible shadow topic.
     * @param   string      $subject       New subject
     * @param   bool        $subjectall    Change subject from every message
     * @param   int|null    $topic_iconid  Define a new topic icon
     * @param   int         $keep_poll     Define if you want keep the poll to the original topic or to the split topic
     *
     * @return  boolean|KunenaCategory|KunenaTopic    Target \Kunena\Forum\Libraries\Forum\Category\Category or
     *                                    \Kunena\Forum\Libraries\Forum\Topic\Topic or false on failure
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function move(object $target, $ids = false, $shadow = false, $subject = '', $subjectall = false, $topic_iconid = null, $keep_poll = 0)
    {
        // A reply is counted under the same lock: the move writes the counts of the topics, and one posted meanwhile was not in them. In
        // the order of the ids, so that two merges never wait for each other.
        $topics = array_unique([(int) $this->id, $target instanceof self ? (int) $target->id : (int) $this->id]);
        sort($topics);

        // And the categories: their counts are written in the transaction, and a post of the same moment read the numbers of before it.
        $from       = $this->getCategory();
        $into       = $target instanceof self ? $target->getCategory() : $target;
        $categories = array_unique([(int) $from->id, (int) $into->id]);
        sort($categories);

        $changes = function () use ($target, $ids, $shadow, $subject, $subjectall, $topic_iconid, $keep_poll) {
            $this->stopWhenMoved($ids);
            $this->refreshCounts();

            if ($target instanceof self && $target->exists()) {
                $target->refreshCounts();
            }

            return $this->moveMessages($target, $ids, $shadow, $subject, $subjectall, $topic_iconid, $keep_poll);
        };

        // All or nothing: a merge which was stopped halfway left the poll with its votes, the ratings and the subscriptions at the emptied topic.
        $move = fn () => KunenaTransaction::run($this->_db, $changes);

        // The last one is taken first: the topics, then the categories, as a new post does.
        $locks = array_merge(
            array_map(static fn (int $id): string => 'category.' . $id, array_reverse($categories)),
            array_map(static fn (int $id): string => 'topic.' . $id, array_reverse($topics)),
        );

        foreach ($locks as $lock) {
            $move = fn () => KunenaMessageLock::run($this->_db, $lock, $move, false);
        }

        $done = false;

        try {
            $result = $move();
            $done   = $result !== false;
        } finally {
            if (!$done) {
                $this->readAgain($target, $from, $into);
            }
        }

        // The copies of the pages which another request made while the topic was moved show the forum of before.
        KunenaCacheHelper::clear();

        return $result;
    }

    /**
     * After a move which was undone: the objects of this request have the numbers of the move, and the next topic of the same request stored them.
     *
     * @param   object          $target  The category or the topic.
     * @param   KunenaCategory  $from    The category of this topic.
     * @param   KunenaCategory  $into    The category of the target.
     *
     * @since   Kunena 8.0
     */
    private function readAgain(object $target, KunenaCategory $from, KunenaCategory $into): void
    {
        try {
            foreach ([$this, $target, $from, $into] as $object) {
                if ($object->exists()) {
                    $object->load($object->id);
                }
            }

            foreach (array_filter([$this, $target], static fn (object $object): bool => $object instanceof self) as $topic) {
                KunenaTopicUserHelper::reloadTopic((int) $topic->id);
                KunenaTopicUserReadHelper::reloadTopic((int) $topic->id);
            }
        } catch (Throwable) {
            // The database is gone: the error of the move is told.
        }
    }

    /**
     * Stop a move which another request did already (a double click, two moderators): the topic was counted again in its new category, or
     * a second topic without a message was made.
     *
     * @param   mixed  $ids  The messages of the move, as for move().
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function stopWhenMoved(mixed $ids): void
    {
        $query = $this->_db->createQuery()
            ->select($this->_db->quoteName(['category_id', 'moved_id', 'hold']))
            ->from($this->_db->quoteName('#__kunena_topics'))
            ->where($this->_db->quoteName('id') . ' = ' . (int) $this->id);
        $row   = $this->_db->setQuery($query)->loadAssoc();
        $same  = $row && (int) $row['category_id'] === (int) ($this->_loaded['category_id'] ?? $this->category_id)
            && (int) $row['moved_id'] === (int) $this->moved_id && (int) $row['hold'] === (int) $this->hold;

        if ($same && $ids) {
            $query = $this->_db->createQuery()
                ->select('COUNT(*)')
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($this->_db->quoteName('thread') . ' = ' . (int) $this->id);

            if ($ids instanceof Date) {
                $query->where($this->_db->quoteName('time') . ' >= ' . (int) $ids->toUnix());
            } else {
                $query->whereIn($this->_db->quoteName('id'), array_map(intval(...), \is_array($ids) ? $ids : explode(',', (string) $ids)));
            }

            $same = (int) $this->_db->setQuery($query)->loadResult() > 0;
        }

        if (!$same) {
            throw new Exception(Text::_('COM_KUNENA_MODERATION_NOTHING_CHANGED'));
        }
    }

    /**
     * The move itself, see move().
     *
     * @param   object    $target        The category or the topic.
     * @param   mixed     $ids           The messages, all of them when it is empty.
     * @param   bool      $shadow        Leave a shadow.
     * @param   string    $subject       New subject.
     * @param   bool      $subjectall    Change the subject of every message.
     * @param   int|null  $topic_iconid  New topic icon.
     * @param   int       $keep_poll     Keep the poll with the original topic.
     *
     * @return  boolean|KunenaCategory|KunenaTopic
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function moveMessages(object $target, $ids, $shadow, $subject, $subjectall, $topic_iconid, $keep_poll)
    {
        // Warning: logic in this function is very complicated and even with full understanding its easy to miss some details!

        // Clear authentication cache
        $this->_authfcache = [];
        $this->_authccache = [];
        $this->_authcache  = [];

        // The categories count the topics which are published only (see save()): a topic which waits for approval or is deleted
        // changes no count when it is moved. It took its topic and posts from the old category and gave them to the new one.
        $published = (int) $this->hold === KunenaForum::PUBLISHED;
        $sameState = (int) $this->hold === (int) ($target->hold ?? -1);

        // Cleanup input
        if (!($ids instanceof Date)) {
            if (!\is_array($ids)) {
                $ids = explode(',', (string) $ids);
            }

            $mesids = [];

            foreach ($ids as $id) {
                $mesids[(int) $id] = (int) $id;
            }

            unset($mesids[0]);
            $ids = implode(',', $mesids);
        }

        // As long as the tables take it: they cut the subject of the new topic, but the one of all its messages below was refused by the database,
        // which left an empty topic in the target category (with the tags and the ratings of this one).
        $subject = mb_strcut((string) $subject, 0, 255, 'UTF-8');

        // First we need to check if there will be messages left in the old topic
        if ($ids) {
            $query = $this->_db->createQuery();
            $query->select('COUNT(*)')
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($this->_db->quoteName('thread') . ' = ' . $this->_db->quote($this->id));

            if ($ids instanceof Date) {
                // All older messages will remain (including unapproved, deleted)
                $query->where($this->_db->quoteName('time') . ' < ' . $this->_db->quote($ids->toUnix()));
            } else {
                // All messages that were not selected will remain
                $query->where($this->_db->quoteName('id') . ' NOT IN (' . $ids . ')');
            }

            $this->_db->setQuery($query);

            try {
                $oldcount = (int) $this->_db->loadResult();
            } catch (RuntimeException $e) {
                // Never fall back to moving the whole topic when the count is unknown
                throw new Exception($e->getMessage(), previous: $e);
            }

            // So are we moving the whole topic?
            if (!$oldcount) {
                $ids = '';
            }
        }

        $categoryFrom = $this->getCategory();
        $newTarget    = false;
        $starts       = null;

        // Find out where we are moving the messages
        if (!$target->exists()) {
            throw new Exception(Text::sprintf('COM_KUNENA_MODERATION_ERROR_NO_TARGET', $this->id));
        }

        if ($target instanceof self) {
            // Move messages into another topic (original topic will always remain, either as real one or shadow)

            // The same topic, also as another object with the same values (=== would only match this very object).
            /** @noinspection PhpNonStrictObjectEqualityInspection */
            if ($target == $this) {
                // We cannot move topic into itself
                throw new Exception(Text::sprintf('COM_KUNENA_MODERATION_ERROR_SAME_TARGET_THREAD', $this->id, $this->id));
            }

            if ($this->moved_id) {
                // Moved topic cannot be merged with another topic -- it has no posts to be moved
                throw new Exception(Text::sprintf('COM_KUNENA_MODERATION_ERROR_ALREADY_SHADOW', $this->id));
            }

            if ($target->moved_id) {
                // Nor into a shadow: it shows the topic it points to, so the messages moved into it were seen nowhere.
                throw new Exception(Text::sprintf('COM_KUNENA_MODERATION_ERROR_TARGET_SHADOW', $this->id, $target->id));
            }

            if ((int) $target->hold >= KunenaForum::DELETED) {
                // Nor into a topic in the trash: its messages were hidden with it, while the category counted them (and counted
                // them again when the topic was restored).
                throw new Exception(Text::sprintf('COM_KUNENA_MODERATION_ERROR_TARGET_DELETED', $this->id, $target->id));
            }

            if ((int) $target->hold === KunenaForum::UNAPPROVED && !$this->hold) {
                // Nor a published topic into a topic which waits for approval: its messages were hidden with it, while the category
                // counted them (and counted them again when the topic was approved).
                throw new Exception(Text::sprintf('COM_KUNENA_MODERATION_ERROR_TARGET_UNAPPROVED', $this->id, $target->id));
            }

            // We cannot currently have 2 polls in one topic -- fail. The poll goes with the first post only (see below): replies of a
            // topic with a poll were refused too.
            $movesFirstPost = !$ids || ($ids instanceof Date
                ? $this->first_post_time >= $ids->toUnix()
                : \in_array((int) $this->first_post_id, array_map(intval(...), explode(',', $ids)), true));

            // The posts which started the target and wait for approval again: only they stay its start (see repairParents()).
            $starts = $this->_db->setQuery(
                $this->_db->createQuery()
                    ->select($this->_db->quoteName('id'))
                    ->from($this->_db->quoteName('#__kunena_messages'))
                    ->where($this->_db->quoteName('thread') . ' = ' . (int) $target->id)
                    ->where($this->_db->quoteName('parent') . ' = 0')
                    ->where($this->_db->quoteName('hold') . ' = ' . KunenaForum::UNAPPROVED),
            )->loadColumn();

            if ($this->poll_id && $target->poll_id && $movesFirstPost) {
                throw new Exception(Text::_('COM_KUNENA_MODERATION_CANNOT_MOVE_TOPIC_WITH_POLL_INTO_ANOTHER_WITH_POLL'));
            }

            if ($subjectall) {
                $subject = $target->subject;
            }
        } elseif ($target instanceof KunenaCategory) {
            // Move messages into category

            if ($target->isSection()) {
                // Section cannot have any topics
                throw new Exception(Text::_('COM_KUNENA_MODERATION_ERROR_NOT_MOVE_SECTION'));
            }

            // Save category information for later use
            $categoryTarget = $target;

            if ($this->moved_id) {
                // Move shadow topic and we are done
                $this->category_id = $categoryTarget->id;

                if ($subject) {
                    $this->subject = $subject;
                }

                $this->save(false);

                return $target;
            }

            // A shadow is left only when the topic leaves its category: kept in it (the moderate page, to change only the icon or
            // the subject), a copy of the topic got its messages and the topic became a shadow of it in the same category.
            if ((int) $categoryTarget->id === (int) $this->category_id) {
                $shadow = false;
            }

            if ($shadow || $ids) {
                // Create new topic for the moved messages
                $target    = clone $this;
                $newTarget = true;
                $target->exists(false);
                $target->id     = 0;
                // The whole topic moved with a shadow keeps its views (a split starts at 0): they were lost.
                $target->hits   = $ids ? 0 : $this->hits;
                $target->params = '';

                // A split is a topic of its own: it is not sticky, and solved only with the answer in it.
                if ($ids) {
                    $target->ordering = 0;
                    $answered         = $ids instanceof Date
                        ? (int) KunenaMessageHelper::get((int) $this->answer_id)->time >= $ids->toUnix()
                        : \in_array((int) $this->answer_id, array_map(intval(...), explode(',', $ids)), true);

                    if (!$this->answer_id || !$answered) {
                        $target->answer_id = 0;
                        $target->icon_id   = (int) $this->icon_id === self::ICON_SOLVED ? 0 : $this->icon_id;
                    }
                }
            } else {
                // If we just move into another category, we can keep using the old topic
                $target = $this;
            }

            // Did user want to change the subject?
            if ($subject) {
                $target->subject = $subject;
            }

            // Did user want to change the topic icon?
            if ($topic_iconid !== null) {
                $target->setIcon((int) $topic_iconid);
            }

            // Did user want to change category?
            $target->category_id = $categoryTarget->id;

            // A category of one language has topics of that language (as a new topic takes it): a topic moved into it kept its own,
            // and the lists of the category, which show the topics of the language of the page, left it out on every page.
            if ($categoryTarget->language && $categoryTarget->language !== KunenaMultilanguage::ALL) {
                $target->language = $categoryTarget->language;
            }
        } else {
            throw new Exception(Text::_('COM_KUNENA_MODERATION_ERROR_WRONG_TARGET'));
        }

        // From here on at least one message is moved (the authorisation check ran on the topic or on the message)

        // We will soon need target topic id, so save if it doesn't exist
        if (!$target->exists()) {
            // A topic for some of the messages (a split) has no posts yet: the clone has the number of the old topic, and the recount below
            // would take posts from the category which were never added.
            if ($newTarget && $ids) {
                $target->posts = 0;

                // The votes stay with the old topic, so the new topic has no rating.
                $target->rating = 0;

                // The poll stays too, unless the first message goes (below). The stored one of the old topic was kept when the recount had nothing
                // to save, and the delete of the new topic for good took the poll of the old one.
                $target->poll_id = 0;

                // A reply which waits for approval, moved out of a topic of the trash: the new topic had the state of the old one, without a post
                // of that state. It was in the trash, empty, and nobody saw that the reply waits.
                if ((int) $target->hold >= KunenaForum::DELETED) {
                    $query = $this->_db->createQuery()
                        ->select('DISTINCT ' . $this->_db->quoteName('hold'))
                        ->from($this->_db->quoteName('#__kunena_messages'))
                        ->where($this->_db->quoteName('thread') . ' = ' . (int) $this->id)
                        ->where($ids instanceof Date
                            ? $this->_db->quoteName('time') . ' >= ' . (int) $ids->toUnix()
                            : $this->_db->quoteName('id') . ' IN (' . $ids . ')');
                    $holds = array_map(intval(...), $this->_db->setQuery($query)->loadColumn());

                    if ($holds && !\in_array((int) $target->hold, $holds, true)) {
                        $target->hold = min($holds);
                    }
                }
            }

            try {
                $target->save(false);
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }

            // A move with a shadow: the new topic is the one which the readers read, the shadow is hidden in every list. Its tags go
            // with it (they stayed on the shadow, and the topic was in the list of none of its tags).
            if ($newTarget && !$ids) {
                KunenaTopicTags::moveTo((int) $this->id, (int) $target->id);

                // And its ratings, as its stored rating: they stayed with the shadow, so the topic had no votes and every voter
                // could vote again.
                $query = $this->_db->createQuery()
                    ->update($this->_db->quoteName('#__kunena_rate'))
                    ->set($this->_db->quoteName('topic_id') . ' = ' . (int) $target->id)
                    ->where($this->_db->quoteName('topic_id') . ' = ' . (int) $this->id);
                $this->_db->setQuery($query)->execute();
            }

            // The category counts the new topic (its posts are counted by the recount of the topics): a shown one only. The new
            // topic has the state of the old one, and a split of an unapproved or trashed topic added a topic which the category
            // does not count (and counted it again when it was approved or restored).
            if ($newTarget && $ids && (int) $target->hold === KunenaForum::PUBLISHED) {
                $target->getCategory()->update($target, 1, 0);
            }
        }

        // Move messages (set new category and topic)

        $query = $this->_db->createQuery();
        $query->update($this->_db->quoteName('#__kunena_messages'))
            ->set($this->_db->quoteName('catid') . ' = ' . $this->_db->quote($target->category_id))
            ->set($this->_db->quoteName('thread') . ' = ' . $this->_db->quote($target->id))
            ->where($this->_db->quoteName('thread') . ' = ' . $this->_db->quote($this->id));

        // Did we want to change subject from all the messages?
        if ($subjectall && !empty($subject)) {
            $query->set($this->_db->quoteName('subject') . ' = ' . $this->_db->quote($subject));
        }

        if ($ids instanceof Date) {
            // Move all newer messages (includes unapproved, deleted messages)
            $query->where($this->_db->quoteName('time') . ' >= ' . $this->_db->quote($ids->toUnix()));
        } elseif ($ids) {
            // Move individual messages
            $query->where($this->_db->quoteName('id') . ' IN (' . $ids . ')');
        }

        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (RuntimeException $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        // "Deleted with the topic" (3) is about the topic which they left. In a topic which is not deleted they are deleted posts: with 3, a later
        // delete and restore of that topic made all of them public again.
        if ($target !== $this && (int) $target->hold < KunenaForum::DELETED) {
            $this->_db->setQuery(
                $this->_db->createQuery()
                    ->update($this->_db->quoteName('#__kunena_messages'))
                    ->set($this->_db->quoteName('hold') . ' = ' . KunenaForum::DELETED)
                    ->where($this->_db->quoteName('thread') . ' = ' . (int) $target->id)
                    ->where($this->_db->quoteName('hold') . ' = ' . KunenaForum::TOPIC_DELETED),
            )->execute();
        }

        // The messages of a split (some of the messages, into a new or another topic) are in the search of the site with their new
        // topic and category: the update above is SQL, and only the move of a whole topic (a change of its category) indexed its
        // messages again, so a reply split into a closed category stayed in the results of the search of everybody. The same for a topic
        // whose messages all got a new subject: without a change of its category they were found by the old one.
        if ($ids || ($subjectall && !empty($subject) && $target === $this)) {
            $moved = $this->_db->createQuery()
                ->select($this->_db->quoteName('id'))
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($this->_db->quoteName('thread') . ' = ' . (int) $target->id);

            if ($ids instanceof Date) {
                $moved->where($this->_db->quoteName('time') . ' >= ' . (int) $ids->toUnix());
            } elseif ($ids) {
                $moved->where($this->_db->quoteName('id') . ' IN (' . implode(',', array_map(intval(...), \is_array($ids) ? $ids : explode(',', $ids))) . ')');
            }

            KunenaMessageHelper::indexAgain((array) $this->_db->setQuery($moved)->loadColumn());
        }

        // Make sure that all messages in topic have unique time (deterministic without ORDER BY time, id)
        $query = "SET @ktime:=0";
        $this->_db->setQuery($query)->execute();

        // Plain SQL: the query builder drops ORDER BY from UPDATE queries, but the row order is essential here
        $query = 'UPDATE ' . $this->_db->quoteName('#__kunena_messages')
            . ' SET ' . $this->_db->quoteName('time') . ' = IF(' . $this->_db->quoteName('time') . ' <= @ktime, @ktime:=@ktime+1, @ktime:=' . $this->_db->quoteName('time') . ')'
            . ' WHERE ' . $this->_db->quoteName('thread') . ' = ' . (int) $target->id
            . ' ORDER BY ' . $this->_db->quoteName('time') . ' ASC, ' . $this->_db->quoteName('id') . ' ASC';
        $this->_db->setQuery($query)->execute();

        // A whole topic is not counted again below: it takes the new times of its first and last post from the update above. With the old one a
        // last post of the same second as the one before it was later than its topic, and stayed new to everybody at every visit.
        if (!$ids) {
            $this->takePostTimes($target);

            if ($target !== $this && $target->takePostTimes($target) && !empty($categoryTarget)) {
                $target->save(false);
            }
        }

        // Keep the poll with the old topic: for a split into a new topic only (the copy has the poll of the old topic). It emptied the
        // poll of the target in any move: a topic moved alone lost its poll, a merge the poll of the target topic.
        if ($keep_poll && $newTarget && $ids) {
            $target->poll_id = 0;
        } else {
            // If all messages were moved into another topic, we need to move poll as well
            if ($this->poll_id && !$ids && $target != $this) {
                // Note: We may already have saved cloned target (having poll_id already in there)
                $target->poll_id = $this->poll_id;

                // Note: Do not remove poll from shadow: information could still be used to show icon etc
                $query = $this->_db->createQuery();
                $query->update($this->_db->quoteName('#__kunena_polls'))
                    ->set($this->_db->quoteName('threadid') . ' = ' . $this->_db->quote($target->id))
                    ->where($this->_db->quoteName('threadid') . ' = ' . $this->_db->quote($this->id));

                $this->_db->setQuery($query)->execute();
            }

            // When moving only first message keep poll only on target topic
            if ($this->poll_id && $target != $this && $ids) {
                if ($ids instanceof Date) {
                    $movesFirstPost = $this->first_post_time >= $ids->toUnix();
                } else {
                    $movesFirstPost = \in_array((int) $this->first_post_id, array_map(intval(...), explode(',', $ids)), true);
                }

                if ($movesFirstPost) {
                    // The poll goes with the first message, and the poll names its new topic: it still named this topic, so the
                    // diagnostics found a topic whose poll belongs to another one (and the topic of a merge got no poll at all).
                    $target->poll_id = $this->poll_id;
                    $this->poll_id   = 0;

                    $query = $this->_db->createQuery();
                    $query->update($this->_db->quoteName('#__kunena_polls'))
                        ->set($this->_db->quoteName('threadid') . ' = ' . (int) $target->id)
                        ->where($this->_db->quoteName('id') . ' = ' . (int) $target->poll_id);
                    $this->_db->setQuery($query)->execute();
                } elseif ($newTarget) {
                    // The first message stays here, so the poll must stay here as well (the target is a clone of this topic).
                    $target->poll_id = 0;
                }
            }
        }

        if (!$ids && $target != $this) {
            // Leave shadow from old topic
            $this->moved_id = $target->id;
            // The topic (the target) stays sticky, its shadow not: it kept the ordering and stayed pinned at the top of the old category.
            $this->ordering = 0;

            // The link is on the pages where the topic opens: the topic got the language of its new category, and the others were refused behind the link.
            $language = (string) $target->getCategory()->language;

            if ($language !== '' && $language !== KunenaMultilanguage::ALL) {
                $this->language = $language;
            }

            if (!$shadow) {
                // Mark shadow topic as deleted
                $this->hold = 2;
            }
        }

        // Note: We already saved possible target earlier, now save only $this
        if (!$this->save(false)) {
            return false;
        }

        // The older shadows of this topic point to the topic of the messages: they pointed to this one, a shadow now, and to nothing
        // when it was deleted for good (its delete takes the shadows of a topic, not those of a shadow).
        if ($this->moved_id) {
            $query = $this->_db->createQuery()
                ->update($this->_db->quoteName('#__kunena_topics'))
                ->set($this->_db->quoteName('moved_id') . ' = :target')
                ->where($this->_db->quoteName('moved_id') . ' = :topic')
                ->bind(':target', $this->moved_id, ParameterType::INTEGER)
                ->bind(':topic', $this->id, ParameterType::INTEGER);
            $this->_db->setQuery($query)->execute();
        }

        if (!$ids && !empty($categoryTarget)) {
            // Move topic into another category

            // Moved back: the "moved" link which it left there before stood beside the topic. Hidden, not gone: its address still leads here.
            // Without the mark of publish(), as nobody deleted it: the trash does not show it.
            $this->_db->setQuery(
                $this->_db->createQuery()
                    ->update($this->_db->quoteName('#__kunena_topics'))
                    ->set($this->_db->quoteName('hold') . ' = ' . KunenaForum::DELETED)
                    ->set($this->_db->quoteName('params') . ' = ' . $this->_db->quote(''))
                    ->where($this->_db->quoteName('moved_id') . ' = ' . (int) $target->id)
                    ->where($this->_db->quoteName('category_id') . ' = ' . (int) $categoryTarget->id),
            )->execute();

            // The older links to the topic too: they are shown on the pages of the language of the topic.
            if ($categoryTarget->language && $categoryTarget->language !== KunenaMultilanguage::ALL) {
                $this->_db->setQuery(
                    $this->_db->createQuery()
                        ->update($this->_db->quoteName('#__kunena_topics'))
                        ->set($this->_db->quoteName('language') . ' = ' . $this->_db->quote($categoryTarget->language))
                        ->where($this->_db->quoteName('moved_id') . ' = ' . (int) $target->id),
                )->execute();
            }

            // Update user topic information (topic, category)
            KunenaTopicUserHelper::move($this, $target);

            // And the read marks of the users: their category stayed the old one, so the topic was missing from the unread topics
            // of the new category (Diagnostics found the rows as "user read in the wrong category").
            KunenaTopicUserReadHelper::move($this, $target);
            KunenaTopicUserReadHelper::followMessages((int) $target->id);

            // Remove topic and posts from the old category
            $categoryFrom->update($this, $published ? -1 : 0, $published ? -$this->posts : 0);

            // Add topic and posts into the new category
            $categoryTarget->update($target, $published ? 1 : 0, $published ? $this->posts : 0);
        } elseif (!$ids) {
            // Moving topic into another topic

            // Its tags go to the target, which has its messages now: they stayed on the topic which is a shadow (or deleted) after the
            // merge, so the merged discussion was in the list of none of its tags.
            KunenaTopicTags::moveTo((int) $this->id, (int) $target->id);

            // And its ratings: they stayed on the shadow, the merged discussion had none of them.
            $target->rating = KunenaRateHelper::moveTo((int) $this->id, (int) $target->id);

            // Add hits into the target topic
            $target->hits += $this->hits;

            // The time of the first message of the target before the merge, for the read marks (its first post can be one of this topic
            // after it).
            $targetFirstTime = (int) $target->first_post_time;

            // The messages of a topic which waits for approval or is deleted keep their state in the target topic: they are not
            // its posts and none of them is its first or last post (the last post of the topic showed a message waiting for approval). When the
            // target waits too they are: two waiting topics merged into one kept the number of posts and the first and last post of one of them.
            if ($published || $sameState) {
                // Add new posts and attachments into the target topic
                $target->posts += $this->posts;
                $target->attachments += $this->attachments;

                // Update first and last post information into the target topic
                $target->updatePostInfo(
                    $this->first_post_id,
                    $this->first_post_time,
                    $this->first_post_userid,
                    $this->first_post_message,
                    $this->first_post_guest_name,
                );
                $target->updatePostInfo(
                    $this->last_post_id,
                    $this->last_post_time,
                    $this->last_post_userid,
                    $this->last_post_message,
                    $this->last_post_guest_name,
                );
            }

            // The accepted answer of the merged topic is in the target now (all its messages are): the target takes it when it has
            // none. It stayed on the shadow, and the answer box was gone. An answer which was deleted or went to another topic is none: its
            // number is still there, and the good answer was lost.
            if ((int) $this->answer_id && !KunenaTopicAnswer::getAnswer($target)) {
                $target->answer_id = (int) $this->answer_id;
            }

            // Save target topic
            try {
                $target->save(false);
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }

            // Update user topic information (topic, category)
            KunenaTopicUserHelper::merge($this, $target);

            // And the read marks: they stayed on the shadow of the merged topic. A user who read both keeps the earlier of his two
            // marks, so that what he has not read is still new to him.
            KunenaTopicUserReadHelper::merge($this, $target, $targetFirstTime, $published || $sameState);

            // Remove topic and posts from the old category
            $this->getCategory()->update($this, $published ? -1 : 0, $published ? -$this->posts : 0);

            // Add posts into the new category
            $target->getCategory()->update($target, 0, $published ? $this->posts : 0);
        } else {
            // Both topics have changed and we have no idea how much: force full recount
            $answer = $newTarget || KunenaTopicAnswer::getAnswer($target) instanceof KunenaMessage ? 0 : (int) $this->answer_id;
            $this->recount();
            $target->recount();

            if ($newTarget) {
                KunenaTopicUserReadHelper::copy($this, $target);
            }

            KunenaTopicUserReadHelper::followMessages((int) $target->id);

            // The accepted answer goes with its question, as in a merge.
            if ($answer && $movesFirstPost && (int) KunenaMessageHelper::get($answer, true)->thread === (int) $target->id) {
                $target->answer_id = $answer;
                $target->save(false);
            }
        }

        // The first post of a topic answers nothing, every other one answers a message of its topic: the first post of a merged topic still
        // answered nothing, so it was a new topic for the statistics of today, the popups, the moderation queue and the e-mails, and the
        // messages of a split answered messages of the other topic.
        if ($target !== $this) {
            $this->repairParents($target, $starts);
            $this->repairParents($this);
        }

        // The activity streams keep a copy of the posts with the access of the category at that time: after a move into a closed
        // category, everybody could still read them there.
        KunenaTransaction::after(fn () => KunenaFactory::getActivityIntegration()->onAfterMove($this, $categoryFrom, $target));

        return $target;
    }

    /**
     * Take the times of the first and the last post from the messages.
     *
     * @param   KunenaTopic  $topic  The topic which has the messages now.
     *
     * @return  boolean  Was a time another one?
     *
     * @since   Kunena 8.0
     */
    private function takePostTimes(self $topic): bool
    {
        $times = $this->_db->setQuery(
            $this->_db->createQuery()
                ->select($this->_db->quoteName(['id', 'time']))
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($this->_db->quoteName('thread') . ' = ' . (int) $topic->id)
                ->whereIn($this->_db->quoteName('id'), [(int) $this->first_post_id, (int) $this->last_post_id]),
        )->loadAssocList('id', 'time');
        $first = (int) ($times[$this->first_post_id] ?? $this->first_post_time);
        $last  = (int) ($times[$this->last_post_id] ?? $this->last_post_time);

        if ($first === (int) $this->first_post_time && $last === (int) $this->last_post_time) {
            return false;
        }

        $this->first_post_time = $first;
        $this->last_post_time  = $last;

        return true;
    }

    /**
     * After a split or a merge: the first post of the topic answers nothing, and a message which answers nothing, or a message of
     * another topic, answers the first post (as the repair of Diagnostics does).
     *
     * @param   KunenaTopic  $topic   The topic, with its first post after the move.
     * @param   array|null   $starts  Merge: the waiting posts which started the topic before it (those of the other topic start nothing here).
     *
     * @since   Kunena 8.0
     */
    private function repairParents(self $topic, ?array $starts = null): void
    {
        $first = (int) $topic->first_post_id;

        // A topic without messages (they are all in the other one).
        if (!$first) {
            return;
        }

        $query = $this->_db->createQuery()
            ->update($this->_db->quoteName('#__kunena_messages', 'a'))
            ->leftJoin($this->_db->quoteName('#__kunena_messages', 'p') . ' ON ' . $this->_db->quoteName('p.id') . ' = ' . $this->_db->quoteName('a.parent'))
            ->set($this->_db->quoteName('a.parent') . ' = IF(' . $this->_db->quoteName('a.id') . ' = ' . $first . ', 0, ' . $first . ')')
            ->where($this->_db->quoteName('a.thread') . ' = ' . (int) $topic->id)
            ->where(
                '(' . $this->_db->quoteName('a.id') . ' = ' . $first
                . ' OR ' . $this->_db->quoteName('p.id') . ' IS NULL'
                . ' OR ' . $this->_db->quoteName('p.thread') . ' <> ' . (int) $topic->id . ')',
            )
            // The post which started the topic can wait for approval again (an edit): it stays the start, by which its author keeps his topic
            // in a category where the users only see their own ones (KunenaTopic::authoriseRead()).
            ->where(
                'NOT (' . $this->_db->quoteName('a.parent') . ' = 0 AND ' . $this->_db->quoteName('a.hold') . ' = ' . KunenaForum::UNAPPROVED
                . ' AND ' . $this->_db->quoteName('a.id') . ' <> ' . $first . ' AND ' . $this->_db->quoteName('a.time') . ' <= ' . (int) $topic->first_post_time
                . ($starts === null ? '' : ' AND ' . $this->_db->quoteName('a.id') . ' IN (' . implode(',', array_map(intval(...), $starts ?: [0])) . ')') . ')',
            );
        $this->_db->setQuery($query)->execute();
    }

    /**
     * @param   array|bool  $fields      fields
     * @param   mixed       $user        user
     * @param   array|void  $safefields  safefields
     *
     * @since   Kunena 6.0
     */
    public function newReply($fields = [], $user = null, $safefields = null): KunenaMessage
    {
        $user     = KunenaUserHelper::get($user);
        $category = $this->getCategory();

        $message = new KunenaMessage();
        $message->setTopic($this);
        $message->parent  = $this->first_post_id;
        $message->thread  = $this->id;
        $message->catid   = $this->category_id;
        $message->name    = $user->getName('');
        $message->userid  = $user->userid;
        $message->subject = $this->subject;
        $message->ip      = !empty(KunenaUserHelper::getUserIp()) ? KunenaUserHelper::getUserIp() : '';

        if ($this->hold) {
            // If topic was unapproved or deleted, use the same state for the new message
            $message->hold = $this->hold;
        } else {
            // Otherwise message is either unapproved or published depending on whether the category is moderated or not
            $message->hold = $category->review ? (int) !$category->isAuthorised('moderate', $user) : 0;
        }

        if ($fields === true) {
            // The quote of the first post as the quotes of the messages make it: without the confidential and the private text, and
            // without the text of [hide] for a visitor (the topic hides it from him, the editor of the reply gave it to him).
            $author           = KunenaUserHelper::get($this->first_post_userid);
            // An empty line below the quote takes the reply (as Multi-quote has it): the cursor could not leave the quote on a phone.
            $message->message = KunenaMessageQuotes::block(
                (int) $this->first_post_id,
                (int) $this->first_post_userid,
                $author->getName($this->first_post_guest_name, false),
                (string) $this->first_post_message,
                !$message->userid,
            ) . "\n\n";
        } else {
            if ($safefields) {
                $message->bind($safefields);
            }

            if ($fields) {
                $message->bind($fields, ['name', 'email', 'subject', 'message'], true);
            }
        }

        return $message;
    }

    /**
     * The replies which publish() approved with the topic: nobody was told about them yet.
     *
     * @var    int[]
     * @since  Kunena 8.0
     */
    private array $_approvedReplies = [];

    /**
     * Tell the subscribers, the authors and the mentioned users about the replies which were approved with the topic, after the
     * notification of its first message. They were published in silence, and never told about later either.
     *
     * @param   bool  $backend  Approved in the backend: the links of the e-mails are made for the site.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function notifyApprovedReplies(bool $backend = false): void
    {
        $ids                    = $this->_approvedReplies;
        $this->_approvedReplies = [];

        foreach ($ids as $id) {
            $message = KunenaMessageHelper::get($id);
            $url     = $backend ? $message->getMailUrl() : null;
            $message->processNotification($url, true);
            $message->sendApprovalMentionNotifications(false, (string) $url);
        }
    }

    /**
     * Does the topic wait for a moderator: not one where only replies which wait for their date (scheduled, not held for review) are left. One
     * without a waiting message does (old data, where the topic and its messages differ): the approval is the only way to show it.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function waitsForApproval(): bool
    {
        if ((int) $this->hold !== KunenaForum::UNAPPROVED) {
            return false;
        }

        $db    = $this->_db;
        $query = $db->createQuery()
            ->select('MAX(' . $db->quoteName('scheduled_time') . ' = 0 OR ' . $db->quoteName('scheduled_review') . ' <> 0)')
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('thread') . ' = ' . (int) $this->id)
            ->where($db->quoteName('hold') . ' = ' . KunenaForum::UNAPPROVED);

        return (bool) ($db->setQuery($query)->loadResult() ?? true);
    }

    /**
     * @param   int  $value  value
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function publish($value = KunenaForum::PUBLISHED): bool
    {
        if ($value < 0 || $value > 3) {
            $value = 0;
        }

        // A shadow which is deleted on its own, not with its topic: it does not come back with the restore of the topic.
        if ($this->moved_id && (int) $value === KunenaForum::TOPIC_DELETED) {
            $value = KunenaForum::DELETED;
        }

        $date  = new Date();
        $value = (int) $value;

        if ($this->exists() && (int) $this->_hold !== $value) {
            $before      = KunenaMessageLock::takeHold($this->_db, '#__kunena_topics', (int) $this->id, (int) $this->_hold, $value);
            $approved    = (int) $this->_hold === KunenaForum::UNAPPROVED && $value === KunenaForum::PUBLISHED;
            $this->_hold = $before;

            $changed     = $before !== $value;

            // Another request did it: it counts the topic and its posts, and tells the subscribers.
            if (!$changed) {
                $this->hold = $value;

                if ($approved) {
                    KunenaMessageHelper::get($this->first_post_id)->notified = 1;
                }

                return true;
            }
        }

        $wasDeleted = $this->_hold >= 2;

        $this->hold = $value;

        // For the trash: a link which was deleted, not one which a move or a merge hid.
        if ($this->moved_id) {
            $this->params = $value >= KunenaForum::DELETED ? '{"deletedLink":1}' : '';
        }

        // A deleted topic is gone for the search engines, a restored topic is there again.
        if ($this->exists() && $this->moved_id == 0) {
            if ($this->hold >= 2 && !$wasDeleted) {
                KunenaTopicRedirect::add(KunenaTopicRedirect::getOldUrl($this));
            } elseif ($this->hold < 2 && $wasDeleted) {
                KunenaTopicRedirect::remove(KunenaTopicRedirect::getOldUrl($this));
            }
        }

        // The time of the delete, for both deleted states. It was set for "deleted with the topic" (3) only: a topic put in the trash
        // as "deleted" (2, the tool "Topic manager") left its messages without a time, and the task which empties the trash
        // removed them for good at its next run, whatever the age it waits for.
        if ($this->hold >= 2) {
            $deletedTime = $date->toUnix();
        } else {
            $deletedTime = 0;
        }

        // The posts which are published for the first time with the topic, for the integrations below.
        $approved = (int) $this->_hold === KunenaForum::UNAPPROVED && $this->hold === KunenaForum::PUBLISHED
            ? $this->_db->setQuery(
                $this->_db->createQuery()
                    ->select($this->_db->quoteName('id'))
                    ->from($this->_db->quoteName('#__kunena_messages'))
                    ->where($this->_db->quoteName('thread') . ' = ' . (int) $this->id)
                    ->where($this->_db->quoteName('hold') . ' = ' . KunenaForum::UNAPPROVED)
                    ->where($this->_db->quoteName('notified') . ' = 0')
                    ->where('(' . $this->_db->quoteName('scheduled_time') . ' = 0 OR ' . $this->_db->quoteName('scheduled_review') . ' <> 0)')
                    ->order($this->_db->quoteName('id')),
            )->loadColumn()
            : [];

        // The delete of a topic which waits for approval leaves them too: the restore published them before their date. Only with a post for the
        // moderators: a topic with nothing but such replies came back empty.
        $keepsScheduled = (int) $this->_hold === KunenaForum::UNAPPROVED && $this->hold >= KunenaForum::DELETED && (int) $this->_db->setQuery(
            $this->_db->createQuery()
                ->select('COUNT(*)')
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($this->_db->quoteName('thread') . ' = ' . (int) $this->id)
                ->where($this->_db->quoteName('hold') . ' = ' . KunenaForum::UNAPPROVED)
                ->where('(' . $this->_db->quoteName('scheduled_time') . ' = 0 OR ' . $this->_db->quoteName('scheduled_review') . ' <> 0)'),
        )->loadResult() > 0;

        $query      = $this->_db->createQuery();
        $query->update($this->_db->quoteName('#__kunena_messages'))
            ->set($this->_db->quoteName('hold') . ' = ' . $this->_db->quote($this->hold))
            ->set($this->_db->quoteName('deleted_time') . ' = ' . $this->_db->quote($deletedTime))
            ->where($this->_db->quoteName('thread') . ' = ' . (int) $this->id . ' AND ' . $this->_db->quoteName('hold') . ' = ' . $this->_db->quote($this->_hold));

        // Not the replies which wait for their date (as in the approval of one reply): they were published with the topic at once, and
        // nobody was told.
        if ($keepsScheduled || ((int) $this->_hold === KunenaForum::UNAPPROVED && $this->hold === KunenaForum::PUBLISHED)) {
            $query->where('(' . $this->_db->quoteName('scheduled_time') . ' = 0 OR ' . $this->_db->quoteName('scheduled_review') . ' <> 0)');
        }

        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            // Not done: the topic is as it was.
            if ($this->exists()) {
                KunenaMessageLock::takeHold($this->_db, '#__kunena_topics', (int) $this->id, $value, (int) $this->_hold);
            }

            return false;
        }

        $saved = $this->_db->getAffectedRows() ? $this->recount() : $this->save();

        // Smart Search compares the state of the topic before its save, which is the new one already: its messages are told one by one.
        if ($saved && !empty($changed)) {
            $query = $this->_db->createQuery()
                ->select($this->_db->quoteName('id'))
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($this->_db->quoteName('thread') . ' = ' . (int) $this->id)
                ->order($this->_db->quoteName('id'));
            KunenaMessageHelper::indexAgain((array) $this->_db->setQuery($query)->loadColumn());
        }

        // The points and the entries of the activity stream of the posts, as with the approval of one post: the approval of the whole topic
        // changes the rows of its posts, and told the integrations nothing.
        foreach ($saved ? $approved : [] as $id) {
            $message  = KunenaMessageHelper::get((int) $id, true);
            $activity = KunenaFactory::getActivityIntegration();
            $message->parent == 0 ? $activity->onAfterPost($message) : $activity->onAfterReply($message);

            // A reply is published once now: its next approval (after an edit) is no new reply. Not the first post, whose mark is set with
            // the e-mail of the new topic.
            if ($message->parent != 0) {
                $this->_approvedReplies[] = (int) $id;
                $message->notified        = 1;
                $this->_db->setQuery(
                    $this->_db->createQuery()
                        ->update($this->_db->quoteName('#__kunena_messages'))
                        ->set($this->_db->quoteName('notified') . ' = 1')
                        ->where($this->_db->quoteName('id') . ' = ' . (int) $id),
                )->execute();
            }
        }

        return $saved;
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function recount(): bool
    {
        // Counted anew: always written, also when the result is the number which was loaded (another request may have changed it since).
        $this->_row = array_filter(
            $this->_row,
            static fn (string $column): bool => !\in_array($column, ['posts', 'attachments'], true) && !preg_match('/^(first|last)_post_/', $column),
            ARRAY_FILTER_USE_KEY,
        );

        if (!$this->moved_id) {
            // Recount total posts and attachments
            $query = $this->_db->createQuery();
            $query->select('COUNT(DISTINCT ' . $this->_db->quoteName('m.id') . ') AS ' . $this->_db->quoteName('posts') . ', COUNT(' . $this->_db->quoteName('a.id') . ') AS ' . $this->_db->quoteName('attachments'))
                ->from($this->_db->quoteName('#__kunena_messages', 'm'))
                ->leftJoin($this->_db->quoteName('#__kunena_attachments', 'a') . ' ON ' . $this->_db->quoteName('m.id') . ' = ' . $this->_db->quoteName('a.mesid'))
                ->where($this->_db->quoteName('m.hold') . ' = ' . $this->_db->quote($this->hold) . ' AND ' . $this->_db->quoteName('m.thread') . ' = ' . $this->_db->quote($this->id))
                ->group($this->_db->quoteName('m.thread'));
            $this->_db->setQuery($query);

            try {
                $result = $this->_db->loadAssoc();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            if (!$result) {
                $this->posts = 0;

                // Double check if all posts have been removed from the database
                $query = $this->_db->createQuery();
                $query->select('COUNT(' . $this->_db->quoteName('m.id') . ') AS ' . $this->_db->quoteName('posts') . ', MIN(' . $this->_db->quoteName('m.hold') . ') AS ' . $this->_db->quoteName('hold'))
                    ->from($this->_db->quoteName('#__kunena_messages', 'm'))
                    ->where($this->_db->quoteName('m.thread') . ' = ' . $this->_db->quote($this->id))
                    ->group($this->_db->quoteName('m.thread'));

                // A topic of the trash stays there. With a reply which still waits for approval it took the state of that reply when its own
                // posts were deleted for good, and came back in the list of the moderators. Without a post in the trash it goes (updateFrom()).
                if ((int) $this->_hold >= KunenaForum::DELETED) {
                    $query->where($this->_db->quoteName('m.hold') . ' >= ' . KunenaForum::DELETED);
                }

                $this->_db->setQuery($query);

                try {
                    $result = $this->_db->loadAssoc();
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);

                    return false;
                }

                if ($result) {
                    // Information in the database was wrong, recount topic
                    $this->hold = $result['hold'];
                    $this->recount();
                }

                return true;
            }

            $this->bind($result);
        }

        return $this->update();
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function resetvotes(): bool
    {
        if (!$this->poll_id) {
            return false;
        }

        $query = $this->_db->createQuery();
        $query->update($this->_db->quoteName('#__kunena_polls_options'))
            ->set($this->_db->quoteName('votes') . ' = 0')
            ->where($this->_db->quoteName('pollid') . ' = ' . $this->_db->quote($this->poll_id));
        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        $query = $this->_db->createQuery();
        $query->delete($this->_db->quoteName('#__kunena_polls_users'))
            ->where($this->_db->quoteName('pollid') . ' = ' . $this->_db->quote($this->poll_id));
        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return true;
    }

    /**
     * Method to save the \Kunena\Forum\Libraries\Forum\Topic\Topic object to the database.
     *
     * @param   bool  $cascade  cascade
     *
     * @return  boolean  True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function save($cascade = true): bool
    {
        $topicDelta = $this->delta();

        // The posts of a topic are the messages in the state of the topic (a deleted topic has its deleted messages as posts), but the
        // category counts the posts of the topics which are published only: before the change and after it.
        $countedBefore = $this->_hold == 0 ? (int) $this->_posts : 0;
        $countedAfter  = $this->hold == 0 ? (int) $this->posts : 0;
        $postDelta     = $countedAfter - $countedBefore;

        // A shadow of a moved topic counts nothing in its category (the recount leaves the shadows out, move() took the topic and its
        // posts from it), but it keeps the posts of the topic: its restore or its delete added or took a topic and those posts.
        if ($this->moved_id) {
            $topicDelta = 0;
            $postDelta  = 0;
        }

        $holdBefore = (int) $this->_hold;

        if (!parent::save()) {
            return false;
        }

        if (!$this->moved_id) {
            $this->updateShadows($holdBefore, (int) $this->hold);
        }

        // The saved state is the one a next save compares with: a second save in the same request does not count the change again.
        $this->_hold   = $this->hold;
        $this->_posts  = $this->posts;
        $this->_loaded = $this->moderated();

        // Clear authentication cache
        $this->_authfcache = [];
        $this->_authccache = [];
        $this->_authcache  = [];

        if ($cascade) {
            $category = $this->getCategory();

            try {
                $category->update($this, $topicDelta, $postDelta);
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }
        }

        return true;
    }

    /**
     * The shadows which a move left follow the state of the topic: the old category kept the title and the text of a topic which was
     * deleted, and the shadow of a topic which was moved before its approval stayed hidden. Not the shadows which were deleted on their own.
     *
     * @param   int  $before  The state of the topic before.
     * @param   int  $after   Its state now.
     *
     * @since   Kunena 8.0
     */
    private function updateShadows(int $before, int $after): void
    {
        $before = $before >= KunenaForum::DELETED ? KunenaForum::TOPIC_DELETED : $before;
        $after  = $after >= KunenaForum::DELETED ? KunenaForum::TOPIC_DELETED : $after;

        if ($before === $after) {
            return;
        }

        $this->_db->setQuery(
            $this->_db->createQuery()
                ->update($this->_db->quoteName('#__kunena_topics'))
                ->set($this->_db->quoteName('hold') . ' = ' . $after)
                ->where($this->_db->quoteName('moved_id') . ' = ' . (int) $this->id)
                ->where($this->_db->quoteName('hold') . ' = ' . $before),
        )->execute();
    }

    /**
     * Send email notifications from the first post in the topic.
     *
     * @param   null|string  $url  url
     * @param   bool         $approved
     * @param   boolean      $type  Default on false mean to store the notification in queue (in database)
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function sendNotification($url = null, $approved = false, $type = false): void
    {
        // Reload message just in case if it was published by bulk update.
        KunenaMessageHelper::get($this->first_post_id, true)->processNotification($url, $approved, $type);
    }

    /**
     * @param   int  $value  values
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function sticky($value = 1): bool
    {
        $this->ordering = (int) $value;

        return $this->saveChange();
    }

    /**
     * Subscribe / Unsubscribe user to this topic.
     *
     * @param   int    $value  True for subscribe, false for unsubscribe.
     * @param   mixed  $user   user
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function subscribe(int $value, $user = null): bool
    {
        $usertopic             = $this->getUserTopic($user);
        $usertopic->subscribed = $value;

        try {
            $saved = $usertopic->save();
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), previous: $e);
        }

        return $saved;
    }

    /**
     * Method to put the \Kunena\Forum\Libraries\Forum\Topic\Topic object on trash this is still present in database.
     *
     * @return  boolean  True on success.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function trash(): bool
    {
        if (!$this->exists()) {
            return true;
        }

        // Clear authentication cache
        $this->_authfcache = [];
        $this->_authccache = [];
        $this->_authcache  = [];

        $db        = Factory::getContainer()->get('DatabaseDriver');
        $queries   = [];
        $query     = $db->createQuery();
        $query->update($db->quoteName('#__kunena_messages'))
            ->set($db->quoteName('hold') . ' = 2')
            ->where($db->quoteName('thread') . ' = :thread')
            ->bind(':thread', $this->id, ParameterType::INTEGER);
        $queries[] = $query;
        $query     = $db->createQuery();
        $query->update($db->quoteName('#__kunena_topics'))
            ->set($db->quoteName('hold') . ' = 2')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $this->id, ParameterType::INTEGER);
        $queries[] = $query;

        foreach ($queries as $query) {
            $db->setQuery($query);

            try {
                $this->_db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }
        }

        return true;
    }

    /**
     * Throws an exception if user isn't authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     * @param   bool             $throw   throw
     *
     * @return  KunenaExceptionAuthorise|bool
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public function tryAuthorise($action = 'read', ?KunenaUser $user = null, $throw = true)
    {
        // Special case to ignore authorisation.
        if ($action == 'none') {
            return false;
        }

        // Load user if not given.
        $user ??= KunenaUserHelper::getMyself();

        // A user without an id (null) is a guest in the caches.
        $userid = $user->userid ?? 0;

        if (empty($this->_authcache[$userid][$action])) {
            // Unknown action - throw invalid argument exception.
            if (!isset(self::$actions[$action])) {
                throw new InvalidArgumentException(Text::sprintf('COM_KUNENA_LIB_AUTHORISE_INVALID_ACTION', $action), 500);
            }

            // Load category authorisation.
            if (!isset($this->_authccache[$userid][$action])) {
                $this->_authccache[$userid][$action] = $this->getCategory()->tryAuthorise('topic.' . $action, $user, false);
            }

            $this->_authcache[$userid][$action] = $this->_authccache[$userid][$action];

            if (empty($this->_authcache[$userid][$action])) {
                foreach (self::$actions[$action] as $function) {
                    if (!isset($this->_authfcache[$userid][$function])) {
                        $authFunction                          = 'authorise' . $function;
                        $this->_authfcache[$userid][$function] = $this->{$authFunction}($user);
                    }

                    $error = $this->_authfcache[$userid][$function];

                    if ($error) {
                        $this->_authcache[$userid][$action] = $error;
                        break;
                    }
                }
            }
        }

        $exception = $this->_authcache[$userid][$action];

        // Throw or return the exception.
        if ($throw && $exception) {
            throw $exception;
        }

        return $exception;
    }

    /**
     * @param   KunenaMessage  $message    message
     * @param   int            $postdelta  postdelta
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function update($message = null, $postdelta = 0): bool
    {
        if (!$message || !$postdelta || !$this->exists()) {
            return $this->updateFrom($message, $postdelta);
        }

        // One change of the counts of a topic at a time, from the numbers of now: the topic was loaded before the uploads and the spam
        // check, so of two replies which were sent together one was not counted.
        return KunenaMessageLock::run($this->_db, 'topic.' . (int) $this->id, function () use ($message, $postdelta): bool {
            $this->refreshCounts($message);

            return $this->updateFrom($message, $postdelta);
        }, false);
    }

    /**
     * Save what a moderator or the author changed in the topic itself (the lock, the status...): a save writes all columns, so it also took
     * the count and the last post back to the ones from before a reply which was posted meanwhile.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function saveChange(): bool
    {
        if (!$this->exists()) {
            return $this->save();
        }

        return KunenaMessageLock::run($this->_db, 'topic.' . (int) $this->id, function (): bool {
            $this->refreshCounts();

            return $this->save();
        }, false);
    }

    /**
     * The columns which a moderator changes while somebody writes a reply.
     *
     * @since   Kunena 8.0
     */
    private function moderated(): array
    {
        return ['locked' => (int) $this->locked, 'ordering' => (int) $this->ordering, 'category_id' => (int) $this->category_id];
    }

    /**
     * Read what another request saved since this topic was loaded: the save writes all columns, so it also undid the lock or the move
     * which a moderator made while the reply was being sent. What this request changed itself stays.
     *
     * @param   KunenaMessage|null  $message  The message which changes the counts.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function refreshCounts(?KunenaMessage $message = null): void
    {
        if ($this->moved_id || (int) $this->posts !== (int) $this->_posts || (int) $this->hold !== (int) $this->_hold) {
            return;
        }

        $counts = ['posts'];

        foreach (['first', 'last'] as $edge) {
            foreach (['id', 'time', 'userid', 'message', 'guest_name'] as $column) {
                $counts[] = $edge . '_post_' . $column;
            }
        }

        $query = $this->_db->createQuery()
            ->select($this->_db->quoteName(array_merge(['hold', 'moved_id'], $counts, array_keys($this->_loaded))))
            ->from($this->_db->quoteName('#__kunena_topics'))
            ->where($this->_db->quoteName('id') . ' = ' . (int) $this->id);
        $row = $this->_db->setQuery($query)->loadAssoc();

        // Deleted or moved away with a shadow meanwhile: other counts belong to it, the recount of the forum repairs them.
        if (!$row || (int) $row['hold'] !== (int) $this->hold || (int) $row['moved_id']) {
            return;
        }

        // The save compares with these: a reply and a delete of the same moment gave the number which was loaded, and it was not written.
        foreach ($counts as $column) {
            $this->{$column} = $this->_row[$column] = $row[$column];
        }

        $this->_posts = $this->posts;

        foreach ($this->_loaded as $column => $value) {
            if ((int) $this->{$column} === $value) {
                $this->{$column} = (int) $row[$column];
            }

            $this->_row[$column] = $row[$column];
        }

        // The reply follows its topic into the other category.
        if ($message?->exists() && (int) $message->thread === (int) $this->id && (int) $message->catid !== (int) $this->category_id) {
            $message->catid = (int) $this->category_id;
            $query          = $this->_db->createQuery()
                ->update($this->_db->quoteName('#__kunena_messages'))
                ->set($this->_db->quoteName('catid') . ' = ' . (int) $this->category_id)
                ->where($this->_db->quoteName('id') . ' = ' . (int) $message->id);
            $this->_db->setQuery($query)->execute();
        }
    }

    /**
     * The first or last post (see loadEdgePost()). A read which fails once (a deadlock) is done again: the split of a topic and the delete of
     * a post stopped halfway.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function edgePost(bool $last): ?object
    {
        try {
            return $this->loadEdgePost($last);
        } catch (ExecutionFailureException) {
            return $this->loadEdgePost($last);
        }
    }

    /**
     * @param   KunenaMessage|null  $message    message
     * @param   int                 $postdelta  postdelta
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function updateFrom($message, $postdelta): bool
    {
        // Update post count
        $this->posts += $postdelta;
        $exists      = $message && $message->exists();
        $firstPostId = (int) $this->first_post_id;

        // The topics of the trash and those which wait count their posts of the same state, but the delete of such a post for good is no change
        // of the visible ones: the count kept it. Nor is the move of such a post to the trash.
        if ($message && !$postdelta && (int) $this->hold !== KunenaForum::PUBLISHED && !$this->moved_id && $this->exists()) {
            $this->posts = (int) $this->_db->setQuery(
                $this->_db->createQuery()
                    ->select('COUNT(*)')
                    ->from($this->_db->quoteName('#__kunena_messages'))
                    ->where($this->_db->quoteName('thread') . ' = ' . (int) $this->id)
                    ->where($this->_db->quoteName('hold') . ' = ' . (int) $this->hold),
            )->loadResult();
        }

        if (!$this->exists()) {
            if (!$exists) {
                throw new Exception(Text::_('COM_KUNENA_LIB_TOPIC_NOT_EXISTS'));
            }

            $this->id = $message->id;
        }

        if ($exists && $message->thread == $this->id && $message->hold == $this->hold) {
            // If message belongs into this topic and has same state, we may need to update cache
            $this->updatePostInfo($message->id, $message->time, $message->userid, $message->message, $message->name);
        } elseif (!$this->moved_id) {
            $this->hold ??= KunenaForum::TOPIC_DELETED;

            // If message isn't visible anymore, check if we need to update cache
            if (!$exists || $this->first_post_id == $message->id) {
                // If message got deleted and was cached, we need to find new first post
                $first = $this->edgePost(false);

                if ($first) {
                    $this->first_post_time = 0;
                    $this->updatePostInfo($first->id, $first->time, $first->userid, $first->message, $first->name);
                } else {
                    $this->updatePostInfo(false);
                }
            }

            if (!$exists || $this->last_post_id == $message->id) {
                // If topic got deleted and was cached, we need to find new last post
                $last = $this->edgePost(true);

                if ($last) {
                    $this->last_post_time = 0;
                    $this->updatePostInfo($last->id, $last->time, $last->userid, $last->message, $last->name);
                } else {
                    $this->updatePostInfo(false);
                }
            }
        }

        if (!$this->first_post_id || !$this->last_post_id) {
            // If topic has no visible posts, mark it deleted and recount
            $this->hold = $exists ? $message->hold : KunenaForum::TOPIC_DELETED;

            // The last visible post went into the trash, and the topic with it: "deleted with the topic", as the delete of a topic. With
            // the state of a deleted post, the restore of the topic also published the posts which a moderator had deleted before.
            if ($exists && (int) $message->hold === KunenaForum::DELETED) {
                $this->hold    = KunenaForum::TOPIC_DELETED;
                $message->hold = KunenaForum::TOPIC_DELETED;
                $this->_db->setQuery(
                    $this->_db->createQuery()
                        ->update($this->_db->quoteName('#__kunena_messages'))
                        ->set($this->_db->quoteName('hold') . ' = ' . KunenaForum::TOPIC_DELETED)
                        ->where($this->_db->quoteName('id') . ' = ' . (int) $message->id),
                )->execute();
            }

            $recounted  = $this->recount();

            // The recount saved the topic and counted its users again from the database (update() without a message): the delta of
            // the message was taken off after that once more, so the author of the last visible post of a topic lost two posts, and
            // his row of the topic had -1. A message which is gone (permdelete) still needs the delete of the topic below.
            if ($exists) {
                return $recounted;
            }
        }

        if (!($message && $message->exists()) && !$this->posts) {
            return $this->delete();
        }

        // The files of the visible posts: a post which went into the trash, came back or was approved left the old number (the paperclip
        // of the lists), and its delete for good took its files off twice.
        // In a topic which waits for approval the change of a post is no change of the number of posts (0): count there always.
        if (($postdelta || !$exists || (int) $this->hold !== KunenaForum::PUBLISHED) && !$this->moved_id) {
            $this->attachments = $this->countAttachments();
            unset($this->_row['attachments']);
        }

        if (!$this->save()) {
            return false;
        }

        // A user who is deleted has no row of the topic: the change of his post ended in an error ("invalid user"), after it was made.
        if ($exists && $message->userid && abs($postdelta) <= 1 && KunenaUserHelper::get($message->userid)->exists()) {
            // Update user topic
            $usertopic = $this->getUserTopic($message->userid);

            try {
                $usertopic->update($message, $postdelta);
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }

            // Another post is the first one now (the old one went into the trash, waits for approval or came back): its author is the
            // owner. Only the row of the author of this message changed, so the topic stayed with the ones "started" by the old author.
            if ($firstPostId && (int) $this->first_post_id !== $firstPostId) {
                KunenaTopicUserHelper::recount($this->id);
            }

            // Update post count from user
            $user = KunenaUserHelper::get($message->userid);

            try {
                $user->addTo('posts', (int) $postdelta);
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }
        } elseif ($exists && !$message->userid && abs($postdelta) <= 1) {
            // The post of a guest is counted for nobody: only the owner of the topic can be another one. All authors of the topic were
            // counted again for each of them, over all their topics.
            if ($firstPostId && (int) $this->first_post_id !== $firstPostId) {
                KunenaTopicUserHelper::recount($this->id);
            }
        } else {
            // The users whose posts are in the topic, also those whose last post in it is gone (their row of the topic is still
            // there): only their counts change. The posts of every user of the forum were counted again, for each post of a guest.
            $userids = $this->getUserIdsForRecount();

            KunenaTopicUserHelper::recount($this->id);

            if ($userids !== []) {
                KunenaUserHelper::recount($userids);
            }
        }

        return true;
    }

    /**
     * The number of the files of the posts which have the state of the topic, as recount() counts them.
     *
     * @since   Kunena 8.0
     */
    private function countAttachments(): int
    {
        $query = $this->_db->createQuery()
            ->select('COUNT(*)')
            ->from($this->_db->quoteName('#__kunena_attachments', 'a'))
            ->innerJoin($this->_db->quoteName('#__kunena_messages', 'm') . ' ON ' . $this->_db->quoteName('m.id') . ' = ' . $this->_db->quoteName('a.mesid'))
            ->where($this->_db->quoteName('m.thread') . ' = ' . (int) $this->id)
            ->where($this->_db->quoteName('m.hold') . ' = ' . (int) $this->hold);

        return (int) $this->_db->setQuery($query)->loadResult();
    }

    /**
     * The users of the topic whose post counts a recount of the topic can change: the authors of its messages and the users who
     * have a row of the topic (#__kunena_user_topics).
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    protected function getUserIdsForRecount(): array
    {
        $db = $this->_db;

        // GROUP BY instead of SELECT DISTINCT (the same rows): the query of Joomla has no distinct(), and "DISTINCT x" in select() is no column.
        $authors = $db->createQuery()
            ->select($db->quoteName('userid'))
            ->from($db->quoteName('#__kunena_messages'))
            ->where($db->quoteName('thread') . ' = ' . (int) $this->id)
            ->where($db->quoteName('userid') . ' > 0')
            ->group($db->quoteName('userid'));

        $users = $db->createQuery()
            ->select($db->quoteName('user_id'))
            ->from($db->quoteName('#__kunena_user_topics'))
            ->where($db->quoteName('topic_id') . ' = ' . (int) $this->id)
            ->group($db->quoteName('user_id'));

        try {
            $ids = array_merge((array) $db->setQuery($authors)->loadColumn(), (array) $db->setQuery($users)->loadColumn());
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return [];
        }

        return array_values(array_unique(array_filter(array_map(intval(...), $ids))));
    }

    /**
     * @param   int|false  $id       id
     * @param   int        $time     time
     * @param   int        $userid   userid
     * @param   string     $message  message
     * @param   string     $name     name
     *
     * @since   Kunena 6.0
     */
    public function updatePostInfo($id, $time = 0, $userid = 0, $message = '', $name = ''): void
    {
        if ($id === false) {
            $this->first_post_id         = 0;
            $this->first_post_time       = 0;
            $this->first_post_userid     = 0;
            $this->first_post_message    = '';
            $this->first_post_guest_name = '';
            $this->last_post_id          = 0;
            $this->last_post_time        = 0;
            $this->last_post_userid      = 0;
            $this->last_post_message     = '';
            $this->last_post_guest_name  = '';

            return;
        }

        if (!$this->first_post_time || ($this->first_post_time > $time || ($this->first_post_time == $time && $this->first_post_id >= $id))) {
            $this->first_post_id         = $id;
            $this->first_post_time       = $time;
            $this->first_post_userid     = $userid;
            $this->first_post_message    = $message;
            $this->first_post_guest_name = $name;
        }

        if ($this->last_post_time < $time || ($this->last_post_time == $time && $this->last_post_id <= $id)) {
            $this->last_post_id         = $id;
            $this->last_post_time       = $time;
            $this->last_post_userid     = $userid;
            $this->last_post_message    = $message;
            $this->last_post_guest_name = $name;
        }
    }
}
