<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Forum.Message
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Forum\Message;

\defined('_JEXEC') or die();

use ArgumentCountError;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Email\KunenaDigest;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Forum\Libraries\Email\KunenaEmailUnsubscribe;
use Kunena\Forum\Libraries\Email\KunenaMailTemplate;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaCheckSpamEvent;
use Kunena\Forum\Libraries\Event\KunenaDeleteEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUser;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\Read\KunenaTopicUserReadHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaGuestName;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserFollow;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use Kunena\Forum\Libraries\User\KunenaUserName;
use RuntimeException;
use StdClass;
use Throwable;
use UnexpectedValueException;
use ValueError;

/**
 * Class \Kunena\Forum\Libraries\Forum\Message\Message
 *
 * @property int    $parent
 * @property int    $thread
 * @property int    $catid
 * @property string $name
 * @property int    $userid
 * @property string $email
 * @property string $subject
 * @property int    $time
 * @property string $ip
 * @property int    $topic_emoticon
 * @property int    $locked
 * @property int    $hold
 * @property int    $ordering
 * @property int    $hits
 * @property int    $moved
 * @property int    $deleted_time
 * @property int    $modified_by
 * @property string $modified_time
 * @property string $modified_reason
 * @property int    $scheduled_time
 * @property int    $scheduled_review
 * @property int    $notified
 * @property string $message
 * @since   Kunena 6.0
 */
class KunenaMessage extends KunenaDatabaseObject
{
    /**
     * The most bytes of the text of a message. In bytes, not in characters: the lists, the pages of a topic and the API load the
     * whole texts of many messages, and the memory of PHP is what they run out of.
     *
     * @since   Kunena 8.0
     */
    public const int MAX_LENGTH = 65535;

    /**
     * The rules of each action. A thank you is for a published message only (NotHold), as a reaction: a moderator, who reads the
     * messages which wait or are in the trash, thanked them, and the counter of the author counted a message nobody else saw.
     *
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $actions = [
        'none'                   => [],
        'read'                   => ['Read'],
        'reply'                  => ['Read', 'NotHold', 'GuestWrite'],
        'edit'                   => ['Read', 'Own', 'EditTime'],
        'move'                   => ['Read'],
        'approve'                => ['Read'],
        'delete'                 => ['Read', 'Own', 'Delete'],
        'thankyou'               => ['Read', 'NotHold', 'Thankyou'],
        'unthankyou'             => ['Read', 'ThankyouEnabled'],
        'undelete'               => ['Read'],
        'permdelete'             => ['Read', 'Permdelete'],
        'attachment.read'        => ['Read'],
        'attachment.createimage' => ['Read', 'AttachmentsImage'],
        'attachment.createfile'  => ['Read', 'AttachmentsFile'],
        'attachment.delete'      => [],
        'attachment.private'     => [],
    ];

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $id = null;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    public mixed $thankyou = [];

    public mixed $replynum = null;

    /**
     * The edges of the message in the tree of the threaded and indented topic layouts (set by the topic page).
     *
     * @var     array|null
     * @since   Kunena 8.0
     */
    public mixed $indent = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $typeAlias = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $parent = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $thread = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $catid = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $name = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public $userid;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $email = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $subject = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $time = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $ip = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $topic_emoticon = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $locked = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $hold = null;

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
    public mixed $moved = null;

    /**
     * @var     integer
     * @since   Kunena 7.0
     */
    public mixed $deleted_time = null;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public mixed $modified_by = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $modified_time = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $modified_reason = null;

    /**
     * Unix time at which the scheduled reply is published, 0 when it is not scheduled.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public mixed $scheduled_time = null;

    /**
     * 1 when the scheduled reply was held for review: it is not published at its time.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public mixed $scheduled_review = null;

    /**
     * 1 when the subscribers were told about the message (it was published): an edit which sends it back to review does not tell them
     * again when it is approved.
     *
     * @var     integer
     * @since   Kunena 8.0
     */
    public mixed $notified = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $params = null;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $message;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public mixed $pm = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_table = 'KunenaMessages';

    /**
     * @var     DatabaseDriver|null
     * @since   Kunena 6.0
     */
    protected mixed $_db = null;

    /**
     * @var     KunenaConfig|null
     * @since   Kunena 7.1
     */
    protected mixed $_config = null;

    /**
     * @var     KunenaAttachment[]
     * @since   Kunena 6.0
     */
    protected $_attachments_add = [];

    /**
     * @var     KunenaAttachment[]
     * @since   Kunena 6.0
     */
    protected mixed $_attachments_del = [];

    /**
     * @var     KunenaTopic|null
     * @since   Kunena 6.0
     */
    protected $_topic = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected mixed $_hold = 1;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected mixed $_thread = 0;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_authcache = [];

    /**
     * @var boolean
     * @since Kunena 5.2
     */
    protected mixed $_approved = false;

    /**
     * The subject and the text before an edit (edit()), kept in the edit history when the edit is saved; null when there is none.
     *
     * @var    array|null
     * @since  Kunena 8.0
     */
    protected ?array $_previousVersion = null;

    /**
     * The author of a message which was made anonymous (makeAnonymous()), whose name the edit history loses when it is saved.
     *
     * @var    int
     * @since  Kunena 8.0
     */
    protected int $_anonymousAuthor = 0;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_authtcache = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected mixed $_authfcache = [];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $urlNotification = null;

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
        $this->_db     = Factory::getContainer()->get('DatabaseDriver');
        $this->_config = KunenaFactory::getConfig();

        parent::__construct($properties);

        // A message made from a row of the database (the lists of the helper: the messages of a topic, the latest messages, a set
        // of ids) is in the state and in the topic of that row. Only load() said so, so such a message counted as one which was
        // never shown: putting it in the trash took nothing off the counters of its topic, its category and its author, and
        // saving it while it was shown added a post to them.
        if ($properties !== null && !empty($this->id)) {
            $this->_hold   = $this->hold;
            $this->_thread = $this->thread;
        }
    }

    /**
     * Destruct
     *
     * @since   Kunena 6.0
     */
    public function __destruct()
    {
        unset($this->_db, $this->_topic);
    }

    /**
     * Add listed attachments to the message.
     *
     * If attachment is already pointing to the message, this function has no effect.
     * Currently only orphan attachments can be added.
     *
     * @param   array  $ids  ids
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function addAttachments(array $ids): void
    {
        $attachments = $this->getAttachments($ids, 'none');

        // A file which is in no message yet is the upload of a user: only his own uploads go into his message (the numbers come
        // from the form, and an upload of somebody else would be taken away from him).
        $me = KunenaUserHelper::getMyself();

        // A guest: the uploads of his session only. Every guest has the user id 0, so a guest took the pending upload of
        // another guest by sending its number.
        $guestUploads = $me->exists() ? [] : KunenaPendingAttachment::guestUploads();

        foreach ($attachments as $id => $attachment) {
            if (!$attachment->mesid && !KunenaPendingAttachment::mayAttach((int) $attachment->id, (int) $attachment->userid, (int) $me->userid, $guestUploads)) {
                unset($attachments[$id]);
            }
        }

        $this->_attachments_add += $attachments;
    }

    /**
     * Add the own uploads of the user which the text of the message names ([attachment=ID]) but the form did not list, for
     * example because the browser restored only the text after going back and forward.
     *
     * @param   array  $skip  The ids which the form lists (checked or not): the form decides about them.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function addAttachmentsFromText(array $skip = []): void
    {
        $userid = (int) KunenaUserHelper::getMyself()->userid;

        if (!$userid) {
            return;
        }

        $skip = array_map('intval', $skip);
        $ids  = array_diff(self::getAttachmentIdsInText((string) $this->message), $skip, array_keys($this->_attachments_add));

        if (!$ids) {
            return;
        }

        $this->_attachments_add += self::selectOwnPendingAttachments($this->getAttachments(array_values($ids), 'none'), $userid, $skip);
    }

    /**
     * The ids of the attachments which are inserted in a text: [attachment=ID]name[/attachment].
     *
     * @param   string  $text  The text of a message.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function getAttachmentIdsInText(string $text): array
    {
        if (!preg_match_all('/\[attachment=(\d+)\]/i', $text, $matches)) {
            return [];
        }

        return array_values(array_filter(array_unique(array_map('intval', $matches[1]))));
    }

    /**
     * The uploads of a user which are in no message yet, keyed by id.
     *
     * @param   KunenaAttachment[]  $attachments  The loaded attachments.
     * @param   int                 $userid       The id of the user (0 for a guest: no upload is his).
     * @param   int[]               $skip         The ids to leave out.
     *
     * @return  KunenaAttachment[]
     *
     * @since   Kunena 8.0
     */
    public static function selectOwnPendingAttachments(array $attachments, int $userid, array $skip): array
    {
        if (!$userid) {
            return [];
        }

        $skip     = array_map('intval', $skip);
        $selected = [];

        foreach ($attachments as $attachment) {
            if (
                $attachment->exists() && !(int) $attachment->mesid && (int) $attachment->userid === $userid
                && !\in_array((int) $attachment->id, $skip, true)
            ) {
                $selected[(int) $attachment->id] = $attachment;
            }
        }

        return $selected;
    }

    /**
     * Add the headers which describe the message (X-Forum-*) and the ones which let the mail program thread the e-mails
     * of a topic (Message-ID, In-Reply-To and References), so filters and threads can be made.
     *
     * @param   Mail  $mail  The mail.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function addForumHeaders(Mail $mail): void
    {
        // On by default: the option is not in the stored configuration until it has been saved once.
        if (isset($this->_config->emailForumHeaders) && !$this->_config->emailForumHeaders) {
            return;
        }

        $topic    = $this->getTopic();
        $category = $this->getCategory();

        // A header is one line, and a value with other characters than ASCII is encoded. It is text: the name of the author is not
        // escaped for HTML ("Tom &amp; Jerry").
        $clean = static function ($value) use ($mail): string {
            $value = trim(preg_replace('/\s+/', ' ', strip_tags((string) $value)));

            return $mail->encodeHeader(MailHelper::cleanLine($value));
        };

        $headers = [
            'X-Forum'             => 'kunena',
            'X-Forum-URL'         => Uri::root(),
            'X-Forum-Name'        => $this->_config->boardTitle,
            'X-Forum-Category'    => $category->name,
            'X-Forum-Category-Id' => (int) $category->id,
            'X-Forum-Topic'       => $topic->subject,
            'X-Forum-Topic-Id'    => (int) $topic->id,
            'X-Forum-Post-Id'     => (int) $this->id,
            'X-Forum-Type'        => $this->parent ? 'reply' : 'new-topic',
            'X-Forum-Who'         => $this->getAuthor()->getName($this->name, false),
        ];

        foreach ($headers as $name => $value) {
            $mail->addCustomHeader($name, $clean($value));
        }

        // The threading: the first message of a topic starts the thread, a reply points to the message it answers and to the start.
        $firstPostId     = (int) $topic->first_post_id;
        $mail->MessageID = $this->getEmailMessageId((int) $this->id, (int) $topic->id, $firstPostId);

        if ($this->parent && $firstPostId && (int) $this->id !== $firstPostId) {
            $start  = $this->getEmailMessageId($firstPostId, (int) $topic->id, $firstPostId);
            $parent = $this->getEmailMessageId((int) $this->parent, (int) $topic->id, $firstPostId);

            $mail->addCustomHeader('In-Reply-To', $parent);
            $mail->addCustomHeader('References', $parent === $start ? $start : $start . ' ' . $parent);
        }
    }

    /**
     * The headers of the e-mail of a notification (the unsubscribe headers and the headers of the forum).
     *
     * @param   Mail   $mail         The mail.
     * @param   int    $subscription 1 for a subscriber, 0 for a moderator.
     * @param   int    $recipientId  The user who gets the mail.
     * @param   bool   $follower     The recipient follows the author.
     *
     * @return  string  The address to unsubscribe (empty when the mail has none).
     *
     * @since   Kunena 8.0
     */
    protected function addNotificationHeaders(Mail $mail, int $subscription, int $recipientId, bool $follower): string
    {
        // Subscribers can unsubscribe from the email itself: a reply is a topic subscription, a new topic a category subscription.
        $unsubscribeUrl = '';

        if ($subscription && $recipientId > 0) {
            // A reply also goes to the subscribers of the category (categorySubscriptions "post"): one who did not subscribe to the
            // topic gets the link of the category (the link of the topic unsubscribed him from nothing, the e-mails kept coming).
            $topicSubscriber = $this->parent && KunenaTopicUserHelper::get((int) $this->thread, $recipientId)->subscribed;
            $type            = $topicSubscriber ? KunenaEmailUnsubscribe::TOPIC : KunenaEmailUnsubscribe::CATEGORY;
            $id              = $topicSubscriber ? (int) $this->thread : (int) $this->catid;

            if ($follower) {
                // The recipient gets this e-mail because he follows the author.
                $type = KunenaEmailUnsubscribe::FOLLOW;
                $id   = (int) $this->userid;
            }

            $unsubscribeUrl = KunenaEmailUnsubscribe::getUrl($type, $id, $recipientId);

            // One-click unsubscribe of mail programs (RFC 8058).
            $mail->addCustomHeader('List-Unsubscribe', '<' . KunenaEmailUnsubscribe::getPostUrl($type, $id, $recipientId) . '>');
            $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }

        $this->addForumHeaders($mail);

        return $unsubscribeUrl;
    }

    /**
     * @param   Mail    $mail          mail
     * @param   int     $subscription  subscription
     * @param   string  $subject       subject
     * @param   string  $url           url
     * @param   bool    $once          once
     * @param   int     $recipientId   The user who gets the mail.
     * @param   bool    $follower      The recipient follows the author.
     * @param   bool    $approvedAuthor  The recipient is the author of the message which a moderator approved.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function attachEmailBody(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId = 0, bool $follower = false, bool $approvedAuthor = false): void
    {
        if ($approvedAuthor) {
            // The author did not subscribe to this e-mail: nothing to unsubscribe from.
            $this->addForumHeaders($mail);
            $unsubscribeUrl = '';
        } else {
            $unsubscribeUrl = $this->addNotificationHeaders($mail, $subscription, $recipientId, $follower);
        }

        $layout = KunenaLayout::factory('Email/Subscription')->debug(false)
            ->set('mail', $mail)
            ->set('message', $this)
            ->set('messageUrl', $url)
            ->set('once', $once)
            ->set('unsubscribeUrl', $unsubscribeUrl)
            ->set('approved', $approvedAuthor);

        try {
            $msg = trim($layout->render($subscription || $approvedAuthor ? 'default' : 'moderator'));
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }

        $mail->setBody($msg);
    }

    /**
     * Check if user has the right to upload file attachment
     *
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseAttachmentsFile(KunenaUser $user)
    {
        if (empty($this->_config->fileUpload)) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_NOT_ALLOWED'), 403);
        }

        if ($this->_config->fileUpload == 'admin') {
            if (!$user->isAdmin()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_FILE_ONLY_FOR_ADMINISTRATORS'), 403);
            }
        }

        if ($this->_config->fileUpload == 'registered') {
            if (!$user->userid) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_FILE_ONLY_FOR_REGISTERED_USERS'), 403);
            }
        }

        if ($this->_config->fileUpload == 'moderator') {
            $category = $this->getCategory();

            if (!$user->isModerator($category)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_FILE_ONLY_FOR_MODERATORS'), 403);
            }
        }

        return;
    }

    /**
     * Check if user has the right to upload image attachment
     *
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseAttachmentsImage(KunenaUser $user)
    {
        if (empty($this->_config->imageUpload)) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_NOT_ALLOWED'), 403);
        }

        if ($this->_config->imageUpload == 'admin') {
            if (!$user->isAdmin()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_IMAGE_ONLY_FOR_ADMINISTRATORS'), 403);
            }
        }

        if ($this->_config->imageUpload == 'registered') {
            if (!$user->userid) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_IMAGE_ONLY_FOR_REGISTERED_USERS'), 403);
            }
        }

        if ($this->_config->imageUpload == 'moderator') {
            $category = $this->getCategory();

            if (!$user->isModerator($category)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ATTACHMENTS_IMAGE_ONLY_FOR_MODERATORS'), 403);
            }
        }

        return;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseDelete(KunenaUser $user)
    {

        if (!$user->isModerator($this->getCategory()) && $this->_config->userDeleteMessage != '2') {
            // Never
            if ($this->_config->userDeleteMessage == '0') {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER'), 403);
            }

            // When no replies
            if ($this->_config->userDeleteMessage == '1' && ($this->getTopic()->first_post_id != $this->id || $this->getTopic()->getReplies())) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER'), 403);
            }

            // All except the first message of the topic
            if ($this->_config->userDeleteMessage == '3' && $this->id == $this->getTopic()->first_post_id) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_ONLY_FIRST_MESSAGE'), 403);
            }

            // Only the last message
            if ($this->_config->userDeleteMessage == '4' && $this->id != $this->getTopic()->last_post_id) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_ONLY_LAST_MESSAGE'), 403);
            }
        }
    }

    /**
     * This function check the edit time from the author of the post and return if the user is allowed to edit his post.
     *
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|boolean|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseEditTime(KunenaUser $user)
    {
        // Do not perform rest of the checks to moderators and admins
        if ($user->isModerator($this->getCategory())) {
            return false;
        }

        // User is only allowed to edit post within time specified in the configuration

        if (\intval($this->_config->userEdit) != 1) {
            // Edit never allowed
            if (\intval($this->_config->userEdit) == 0) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
            }

            // Edit allowed if replies
            if (\intval($this->_config->userEdit) == 2 && $this->getTopic()->getReplies()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_ALLOWED_IF_REPLIES'), 403);
            }

            // Edit allowed for the first message of the topic
            if (\intval($this->_config->userEdit) == 4 && $this->id != $this->getTopic()->first_post_id) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_ALLOWED_ONLY_FIRST_MESSAGE_OF_TOPIC'), 403);
            }

            // Edit allowed for the last message of the topic
            if (\intval($this->_config->userEdit) == 3 && $this->id != $this->getTopic()->last_post_id) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_ALLOWED_ONLY_LAST_MESSAGE_OF_TOPIC'), 403);
            }
        }

        if (\intval($this->_config->userEditTime) != 0) {
            // Check whether edit is in time: from the post or from the last edit of its author. The edit of a moderator gave the
            // author a new time for his old post (also to undo the correction).
            $ownEdit = $this->modified_time && (int) $this->modified_by === (int) $this->userid;
            $modtime = $ownEdit ? $this->modified_time : $this->time;

            if ($modtime + \intval($this->_config->userEditTime) < Factory::getDate()->toUnix() && \intval($this->_config->userEditTimeGrace) == 0) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
            } elseif (\intval($this->_config->userEditTimeGrace) != 0 && $modtime + \intval($this->_config->userEditTime) + \intval($this->_config->userEditTimeGrace) < Factory::getDate()->toUnix()) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
            }
        }

        return;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseGuestWrite(KunenaUser $user)
    {
        // Check if user is guest and they can create or reply topics
        if ($user->userid == 0 && !$this->_config->pubWrite) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN'), 401);
        }

        return;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @since   Kunena 6.0
     */
    protected function authoriseNotHold(KunenaUser $user)
    {
        if ($this->hold) {
            // Nobody can reply to unapproved or deleted post
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
        }

        return;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseOwn(KunenaUser $user)
    {
        // Guests cannot own posts.
        if (!$user->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 401);
        }

        // The message is his (its author is the user) or he moderates its category. Not the owner of the topic in
        // #__kunena_user_topics: who started the topic does not own the replies of the others, he must not edit or delete them.
        if ($this->userid != $user->userid && !$user->isModerator($this->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
        }

        return;
    }

    /**
     * Check if user has the right to perm delete the message
     *
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|bool|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authorisePermdelete(KunenaUser $user)
    {
        // The administrators always; a moderator (also a global one) when the option allows it to the moderators.
        if ($user->isAdmin()) {
            return false;
        }

        if (($user->isModerator($this->getTopic()->getCategory()) && !$this->_config->moderatorPermDelete) || !$user->isModerator($this->getTopic()->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER'), 403);
        }

        return;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseRead(KunenaUser $user)
    {
        // A message of a topic the user can not read, in a category where the users only see their own topics.
        if ($this->getCategory()->params->get('ownTopicsOnly')) {
            $topic = $this->getTopic();

            if ($topic && $topic->exists() && !$topic->isAuthorised('read', $user)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), $user->exists() ? 403 : 401);
            }
        }

        if ($this->hold && !$user->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 401);
        }

        // Check that user has the right to see the post (user can see his own unapproved posts)
        if ($this->hold > 1 || ($this->hold == 1 && $this->userid != $user->userid)) {
            $access = KunenaAccess::getInstance();
            $hold   = $access->getAllowedHold($user->userid, $this->catid, false);

            if (!\in_array($this->hold, $hold)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_NO_ACCESS'), 403);
            }
        }

        return;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function authoriseThankyouEnabled(KunenaUser $user)
    {
        // The removal of a thank you too, when the thank yous are off: only the button followed the option, a request removed the
        // thank yous (of anybody, for a moderator) all the same.
        if (!$this->_config->showThankYou) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_DISABLED'), 403);
        }

        return;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|void
     *
     * @since   Kunena 6.0
     */
    protected function authoriseThankyou(KunenaUser $user)
    {
        // Check that message is not your own
        if (!$this->_config->showThankYou) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_DISABLED'), 403);
        }

        if (!$user->userid) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_LOGIN'), 401);
        }

        if (!$this->userid || $this->userid == $user->userid) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_NOT_OWN'), 403);
        }

        return;
    }

    /**
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function check(): bool
    {
        $author = KunenaUserHelper::get($this->userid);

        // Check username
        if (!$this->userid) {
            // Without invisible characters and other spaces, which would let the name of an account through below.
            $this->name = KunenaGuestName::clean((string) $this->name);

            // Unregistered or anonymous users: Do not allow existing username, nor the real name of a user (the forum can show
            // the real names instead of the usernames, and the post of a guest would look like a post of that user).
            $nicktaken = UserHelper::getUserId($this->name);

            if (!$nicktaken && $this->name !== '') {
                $query = $this->_db->createQuery()
                    ->select($this->_db->quoteName('id'))
                    ->from($this->_db->quoteName('#__users'))
                    ->where('LOWER(' . $this->_db->quoteName('name') . ') = LOWER(' . $this->_db->quote($this->name) . ')');
                $this->_db->setQuery($query, 0, 1);
                $nicktaken = (int) $this->_db->loadResult();
            }

            // Nor the nickname of a user (when the forum shows the nicknames): the name of an anonymous post of a logged-in
            // user is his own name by default, which is his nickname then.
            $nicknameField = KunenaUserName::getDisplayNameField();

            if (!$nicktaken && $this->name !== '' && $nicknameField) {
                $query = $this->_db->createQuery()
                    ->select($this->_db->quoteName('item_id'))
                    ->from($this->_db->quoteName('#__fields_values'))
                    ->where($this->_db->quoteName('field_id') . ' = ' . (int) $nicknameField)
                    ->where('LOWER(' . $this->_db->quoteName('value') . ') = LOWER(' . $this->_db->quote($this->name) . ')');
                $this->_db->setQuery($query, 0, 1);
                $nicktaken = (int) $this->_db->loadResult();
            }

            if (empty($this->name) || $nicktaken) {
                $this->name = Text::_('COM_KUNENA_USERNAME_ANONYMOUS');
            }
        } else {
            // The name as it is, not escaped for HTML: it is text of the database, escaped where it is shown. It was stored escaped
            // ("Tom &amp; Jerry"), and shown escaped again where the stored name is used (the post of a deleted user, the API, a feed).
            $this->name = $author->getName('', false);
        }

        if (!empty($this->email)) {
            // Check email address
            $this->email = trim($this->email);

            // Email address must be valid
            if (!MailHelper::isEmailAddress($this->email)) {
                throw new Exception(Text::sprintf('COM_KUNENA_LIB_MESSAGE_ERROR_EMAIL_INVALID'));
            }
        } elseif (!KunenaUserHelper::getMyself()->exists() && $this->_config->askEmail) {
            throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_EMAIL_EMPTY'));
        }

        // Do not allow no posting date or dates from the future
        $now = Factory::getDate()->toUnix();

        if (!$this->time || $this->time > $now) {
            $this->time = $now;
        }

        // Do not allow identical posting times inside topic (simplifies logic)
        $topic = $this->getTopic();

        if (!$this->exists() && $topic->exists() && $this->time <= $topic->last_post_time) {
            $this->time = $topic->last_post_time + 1;
        }

        if ($this->modified_time > $now) {
            $this->modified_time = $now;
        }

        if ($this->modified_time && $this->modified_time < $this->time) {
            $this->modified_time = $this->time;
        }

        if ($this->hold < 0 || $this->hold > 3) {
            throw new Exception(Text::_('COM_KUNENA_LIB_MESSAGE_ERROR_HOLD_INVALID'));
        }

        if ($this->modified_by !== null) {
            if (!$this->modified_by) {
                $this->modified_time   = 0;
                $this->modified_reason = '';
            } elseif (!$this->modified_time) {
                $this->modified_time = Factory::getDate()->toUnix();
            }
        }

        // A deleted message (2) or one deleted with its topic (3) has the time of its delete, which a later save keeps; any other
        // message has none. Only the number 2 counted: a message read from the database has its state as text, and one deleted
        // with its topic has the state 3, so a save of a message in the trash (an edit, a move) took its time away, and the task
        // which empties the trash removed it for good at its next run, whatever the age it waits for.
        if ((int) $this->hold === 2 || (int) $this->hold === 3) {
            if (!(int) $this->deleted_time) {
                $this->deleted_time = Factory::getDate()->toUnix();
            }
        } else {
            $this->deleted_time = 0;
        }

        // Only an unapproved message can wait for its scheduled time: publishing, deleting or restoring it clears the schedule
        if ((int) $this->hold !== 1) {
            $this->scheduled_time   = 0;
            $this->scheduled_review = 0;
        }

        // Flood protection

        // The last post of the member (as the API checks), or of the address of a guest. The posts were found by the address only:
        // without IP tracking (and for anonymous posts) every address is empty, so any post of anybody counted, and a member was
        // refused because another member had posted in the last seconds.
        $floodUser = (int) $this->userid > 0;

        if ($this->_config->floodProtection && !$this->getCategory()->isAuthorised('moderate') && !$this->exists() && ($floodUser || (string) $this->ip !== '')) {
            $query = $this->_db->createQuery();
            $query->select('MAX(time)')
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($floodUser
                    ? $this->_db->quoteName('userid') . ' = ' . (int) $this->userid
                    : $this->_db->quoteName('userid') . ' = 0 AND ' . $this->_db->quoteName('ip') . ' = ' . $this->_db->quote($this->ip));
            $this->_db->setQuery($query);

            try {
                $lastPostTime = $this->_db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            if ((int) $lastPostTime + (int) $this->_config->floodProtection > Factory::getDate()->toUnix()) {
                throw new Exception(Text::sprintf('COM_KUNENA_LIB_MESSAGE_ERROR_FLOOD', (int) $this->_config->floodProtection), 429);
            }
        }

        if (!$this->exists() && !$this->getCategory()->isAuthorised('moderate')) {
            // Ignore identical messages (posted within 5 minutes)
            $duplicatetimewindow = Factory::getDate()->toUnix() - 5 * 60;
            $query               = $this->_db->createQuery();
            $query->select('m.id')
                ->from($this->_db->quoteName('#__kunena_messages', 'm'))
                ->innerJoin($this->_db->quoteName('#__kunena_messages_text', 't') . ' ON m.id = t.mesid')
                ->where($this->_db->quoteName('m.userid') . ' = ' . $this->_db->quote($this->userid))
                ->andWhere($this->_db->quoteName('m.ip') . ' = ' . $this->_db->quote($this->ip))
                ->andWhere($this->_db->quoteName('t.message') . ' = ' . $this->_db->quote($this->message))
                ->andWhere($this->_db->quoteName('m.time') . ' >= ' . $this->_db->quote($duplicatetimewindow));

            // Without a user and an address (a visitor without IP tracking, an anonymous post) every poster is the same one: the second
            // who wrote "Thanks!", in any topic, was refused and lost his post. Only the same topic and name are a double post then.
            if (!(int) $this->userid && (string) $this->ip === '') {
                $query->andWhere($this->_db->quoteName('m.thread') . ' = ' . (int) $this->thread)
                    ->andWhere($this->_db->quoteName('m.name') . ' = ' . $this->_db->quote((string) $this->name));
            }

            $this->_db->setQuery($query);

            try {
                $id = $this->_db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            if ($id) {
                throw new Exception(Text::_('COM_KUNENA_POST_DUPLICATE_IGNORED'), 409);
            }
        }

        return true;
    }

    /**
     * Refuses a text which is longer than a message may be. A message which was longer before there was a maximum can still be
     * saved, when its text does not grow: a moderator approves it or moves it to the trash, and its author makes it shorter.
     *
     * @param   string  $text   The text of the message (BBCode).
     * @param   int     $saved  The number of bytes of the text which the message has already (0: a new message).
     *
     * @return  void
     *
     * @throws  UnexpectedValueException  400, the text is too long.
     * @since   Kunena 8.0
     */
    public static function checkLength(string $text, int $saved = 0): void
    {
        $length = \strlen(trim($text));

        if ($length > max(self::MAX_LENGTH, $saved)) {
            throw new UnexpectedValueException(Text::sprintf('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_TOO_LONG', $length, self::MAX_LENGTH), 400);
        }
    }

    /**
     * Method to delete the \Kunena\Forum\Libraries\Forum\Message\Message object from the database.
     *
     * @return  boolean  True on success
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function delete(): bool
    {
        if (!$this->exists()) {
            return true;
        }

        if (!parent::delete()) {
            return false;
        }

        $this->hold = 1;

        // All the files of the message, whatever the user who deletes may see (the purge task runs as a guest). The attachment removes
        // its own file from its own folder when its row is deleted: the path made here (the folder of the user) missed the files of
        // other folders, and File::delete() threw on a missing file after the message row was gone.
        $attachments = $this->getAttachments(false, 'none');

        foreach ($attachments as $attachment) {
            try {
                $attachment->delete();
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }
        }

        // Delete thank yous
        $query = $this->_db->createQuery();
        $query->delete($this->_db->quoteName('#__kunena_thankyou'))
            ->where($this->_db->quoteName('postid') . ' = ' . $this->_db->quote($this->id));
        $queries[] = $query;

        // Delete the record of the rewarded thank yous
        $query = $this->_db->createQuery();
        $query->delete($this->_db->quoteName('#__kunena_thankyou_rewards'))
            ->where($this->_db->quoteName('message_id') . ' = ' . (int) $this->id);
        $queries[] = $query;

        // Delete reactions
        $query = $this->_db->createQuery();
        $query->delete($this->_db->quoteName('#__kunena_reactions'))
            ->where($this->_db->quoteName('message_id') . ' = ' . (int) $this->id);
        $queries[] = $query;

        // Delete the edit history
        $query = $this->_db->createQuery();
        $query->delete($this->_db->quoteName('#__kunena_messages_history'))
            ->where($this->_db->quoteName('message_id') . ' = ' . (int) $this->id);
        $queries[] = $query;

        // Delete the posts collected for the digests
        $query = $this->_db->createQuery();
        $query->delete($this->_db->quoteName('#__kunena_digest'))
            ->where($this->_db->quoteName('message_id') . ' = ' . (int) $this->id);
        $queries[] = $query;

        // Delete the bookmarks
        $query = $this->_db->createQuery();
        $query->delete($this->_db->quoteName('#__kunena_bookmarks'))
            ->where($this->_db->quoteName('message_id') . ' = ' . (int) $this->id);
        $queries[] = $query;

        // Delete the private message of the post (its text was left in the database for good, shown nowhere)
        $queries[] = KunenaPrivateMessage::deleteOfMessagesQuery((string) (int) $this->id);

        // Delete message
        $query = $this->_db->createQuery();
        $query->delete($this->_db->quoteName('#__kunena_messages_text'))
            ->where($this->_db->quoteName('mesid') . ' = ' . $this->_db->quote($this->id));
        $queries[] = $query;

        // Cascade changes into other tables
        $this->update();

        foreach ($queries as $query) {
            $this->_db->setQuery($query);

            try {
                $this->_db->execute();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);
            }
        }

        KunenaMessageThankyouHelper::recount();

        return true;
    }

    /**
     * Send the e-mail of a notification to one address: from the mail template of Joomla (the setting of the forum), or from the
     * layout of the template of the forum.
     *
     * @param   Mail    $mail          The mail (the sender is set).
     * @param   int     $subscription  1 for a subscriber, 0 for a moderator.
     * @param   string  $subject       The subject (for the layout).
     * @param   string  $url           The address of the message.
     * @param   bool    $once          Only the first message is mailed.
     * @param   int     $recipientId   The user who gets the mail.
     * @param   bool    $follower      The recipient follows the author.
     * @param   string  $email         The address.
     * @param   string  $language      The language of the recipient.
     * @param   bool    $approvedAuthor  The recipient is the author of the message which a moderator approved.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected function deliverNotification(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId, bool $follower, string $email, string $language, bool $approvedAuthor = false): bool
    {
        $templateId = $subscription || $approvedAuthor ? 'com_kunena.subscription' : 'com_kunena.moderator';

        // The option "UTM Source": the link of the mail says that the visit comes from an e-mail of the forum.
        $url = KunenaEmail::utm($url);

        if (KunenaMailTemplate::isUsed($templateId)) {
            if ($approvedAuthor) {
                // The author did not subscribe to this e-mail: nothing to unsubscribe from.
                $this->addForumHeaders($mail);
                $unsubscribeUrl = '';
            } else {
                $unsubscribeUrl = $this->addNotificationHeaders($mail, $subscription, $recipientId, $follower);
            }

            $data = $this->getMailTemplateData($subscription, $url, $once, $unsubscribeUrl, $approvedAuthor);

            return KunenaMailTemplate::send($templateId, $language, $mail, $data['html'], $data['plain'], ['sitename', 'boardtitle', 'heading', 'subject', 'topic', 'category', 'author', 'url'], $email);
        }

        $this->attachEmailBody($mail, $subscription, $subject, $url, $once, $recipientId, $follower, $approvedAuthor);

        return KunenaEmail::send($mail, [$email]);
    }

    /**
     * @return  integer
     *
     * @since   Kunena 6.0
     */
    protected function delta(): int
    {
        if (!$this->hold && ($this->_hold || $this->thread != $this->_thread)) {
            // Publish message or move it into new topic
            return 1;
        }

        if (!$this->_hold && $this->hold) {
            // Unpublish message
            return -1;
        }

        return 0;
    }

    /**
     * Display required field from message table
     *
     * @param   string   $field    field
     * @param   boolean  $html     html
     * @param   string   $context  context
     *
     * @return  integer|string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function displayField(string $field, $html = true, $context = '')
    {
        switch ($field) {
            case 'id':
                return \intval($this->id);
            case 'subject':
                return KunenaParser::parseText($this->subject);
            case 'message':
                return $html ? KunenaParser::parseBBCode($this->message, $this, 0, $context) : KunenaParser::stripBBCode($this->message, 0, $html);
        }

        return '';
    }

    /**
     * @param   array  $fields  fields
     * @param   mixed  $user    user
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function edit($fields = [], $user = null): void
    {
        $user = KunenaUserHelper::get($user);

        // The version before the edit, for the edit history (kept when the edit is saved).
        if ($this->exists()) {
            $this->_previousVersion = ['subject' => (string) $this->subject, 'message' => (string) $this->message];
        }

        $this->bind($fields, ['name', 'email', 'subject', 'message', 'modified_reason'], true);

        // Update rest of the information
        $category            = $this->getCategory();
        $this->hold          = $category->review && !$category->isAuthorised('moderate', $user) ? 1 : $this->hold;
        $this->modified_by   = $user->userid;
        $this->modified_time = Factory::getDate()->toUnix();
    }

    /**
     * Gather necessary data to be able to send the notification mail
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    private function gatherNotificationData()
    {
        if ($this->hold > 1) {
            return [[], false, []];
        } elseif ($this->hold == 1) {
            $mailsubs   = 0;
            $mailmods   = $this->_config->mailModerators >= 0;
            $mailadmins = $this->_config->mailAdministrators >= 0;
        } else {
            $mailsubs   = (bool) $this->_config->allowSubscriptions;
            $mailmods   = $this->_config->mailModerators >= 1;
            $mailadmins = $this->_config->mailAdministrators >= 1;
        }

        $once = false;

        // In the mode where the category subscribers get every post, "only the first post" is for the topic subscribers only.
        $markCategorySubscribers = false;

        if ($mailsubs) {
            if (!$this->parent) {
                // New topic: Send email only to category subscribers
                $mailsubs = $this->_config->categorySubscriptions != 'disabled' ? KunenaAccess::CATEGORY_SUBSCRIPTION : 0;
                $once     = $this->_config->categorySubscriptions == 'topic';
            } elseif ($this->_config->categorySubscriptions != 'post') {
                // Existing topic: Send email only to topic subscribers
                $mailsubs = $this->_config->topicSubscriptions != 'disabled' ? KunenaAccess::TOPIC_SUBSCRIPTION : 0;
                $once     = $this->_config->topicSubscriptions == 'first';
            } else {
                // Existing topic: Send email to both category and topic subscribers
                $mailsubs = $this->_config->topicSubscriptions == 'disabled'
                    ? KunenaAccess::CATEGORY_SUBSCRIPTION
                    : KunenaAccess::CATEGORY_SUBSCRIPTION | KunenaAccess::TOPIC_SUBSCRIPTION;

                // The topic subscribers get the first new post only, the category subscribers every post: the recipients who
                // subscribed to the category are marked below, their e-mail does not say that it is the last one.
                $once                    = $this->_config->topicSubscriptions == 'first';
                $markCategorySubscribers = $once;
            }
        }

        // Get all subscribers, moderators and admins who should get the email.
        $emailToList = KunenaAccess::getInstance()->getSubscribers(
            $this->catid,
            $this->thread,
            $mailsubs,
            $mailmods,
            $mailadmins,
            self::notificationExcludeList((int) KunenaUserHelper::getMyself()->userid, (int) $this->userid)
        );

        if ($markCategorySubscribers && $emailToList) {
            $categorySubscribers = array_map('intval', KunenaAccess::getInstance()->loadSubscribers($this->getTopic(), KunenaAccess::CATEGORY_SUBSCRIPTION));

            foreach ($emailToList as $emailTo) {
                if (\in_array((int) $emailTo->id, $categorySubscribers, true)) {
                    $emailTo->categorySubscriber = 1;
                }
            }
        }

        // The followers of the author get an e-mail about a new topic of him (if they may read the category and do not
        // get the e-mail already as subscribers of the category).
        if (!$this->parent && !$this->hold && KunenaUserFollow::isEnabled()) {
            $known    = array_map(static fn ($recipient) => (int) $recipient->id, (array) $emailToList);
            $category = $this->getCategory();

            foreach (KunenaUserFollow::getRecipients((int) $this->userid) as $follower) {
                $followerId = (int) $follower->id;

                // Nor the current user (as the subscribers, notificationExcludeList()): the moderator who approved the topic of a user
                // whom he follows got the e-mail of the topic which he had just approved.
                if (
                    $followerId === (int) $this->userid || \in_array($followerId, $known, true)
                    || $followerId === (int) KunenaUserHelper::getMyself()->userid
                    || !$category->isAuthorised('read', KunenaUserHelper::get($followerId))
                ) {
                    continue;
                }

                $follower->subscription = 1;
                $follower->moderator    = 0;
                $follower->admin        = 0;
                $follower->follower     = 1;
                $emailToList[]          = $follower;
                $known[]                = $followerId;
            }
        }

        // Nobody gets subscription e-mails about the posts of a user whom he ignores (moderators and administrators
        // still get the e-mails they get because of their task).
        $ignoredBy = $emailToList ? KunenaUserIgnore::getIgnoredBy((int) $this->userid) : [];

        if ($ignoredBy) {
            foreach ($emailToList as $key => $emailTo) {
                if (!\in_array((int) $emailTo->id, $ignoredBy, true)) {
                    continue;
                }

                if ($emailTo->moderator || $emailTo->admin) {
                    $emailTo->subscription = 0;
                } else {
                    unset($emailToList[$key]);
                }
            }

            $emailToList = array_values($emailToList);
        }

        // Only who may read the message: the access of the category does not say it in a category where the users see only their
        // own topics (a follower of such a category would get the topics of the others).
        if ($emailToList && $this->getCategory()->params->get('ownTopicsOnly')) {
            $emailToList = array_values(array_filter(
                $emailToList,
                fn ($emailTo) => !empty($emailTo->id) && $this->isAuthorised('read', KunenaUserHelper::get((int) $emailTo->id))
            ));
        }

        $sentusers = [];

        if ($emailToList) {
            foreach ($emailToList as $emailTo) {
                if (!$emailTo->email || !MailHelper::isEmailAddress($emailTo->email)) {
                    continue;
                }

                if (
                    $this->_config->emailVisibleAddress != $emailTo->email ||
                    (
                        \count($emailToList) == 1 &&
                        ($emailTo->moderator || $emailTo->subscription)
                    )
                ) {
                    // A category subscriber gets the next posts of the topic anyway: his topic subscription is not marked as sent.
                    if (empty($emailTo->categorySubscriber)) {
                        $sentusers[] = $emailTo->id;
                    }
                }
            }
        }

        return [$emailToList, $once, $sentusers];
    }

    /**
     * @param   bool|array  $ids     ids
     * @param   string      $action  action
     *
     * @return  KunenaAttachment[]
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAttachments($ids = false, $action = 'read'): array
    {
        if ($ids === false) {
            $attachments = KunenaAttachmentHelper::getByMessage($this->id, $action);
        } else {
            $attachments = KunenaAttachmentHelper::getById($ids, $action);

            foreach ($attachments as $id => $attachment) {
                if ($attachment->mesid && $attachment->mesid != $this->id) {
                    unset($attachments[$id]);
                }
            }
        }

        return $attachments;
    }

    /**
     * Get the list of attachments that have been marked to be added to this message.
     *
     * @return  KunenaAttachment[]
     *
     * @since   Kunena 7.1
     */
    public function getAttachmentsToAdd(): array
    {
        return $this->_attachments_add;
    }

    /**
     * @return  KunenaUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAuthor(): KunenaUser
    {
        return KunenaUserHelper::getAuthor($this->userid, $this->name);
    }

    /**
     * @return  KunenaCategory
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getCategory(): KunenaCategory
    {
        return KunenaCategoryHelper::get($this->catid);
    }

    /**
     * The Message-ID of the e-mail of a message: the first message of a topic has the id of the topic, the other messages
     * have the id of the message, so the e-mail of a reply can point to the e-mail of the message it answers.
     *
     * @param   int   $messageId    The message id.
     * @param   int   $topicId      The topic id.
     * @param   int   $firstPostId  The id of the first message of the topic.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function getEmailMessageId(int $messageId, int $topicId, int $firstPostId): string
    {
        $local = $messageId === $firstPostId || !$firstPostId ? 'kunena-topic-' . $topicId : 'kunena-post-' . $messageId;

        return '<' . $local . '@' . $this->getMessageIdDomain() . '>';
    }

    /**
     * Returns \Kunena\Forum\Libraries\Forum\Message\Message object.
     *
     * @param   int   $identifier  The message to load - Can be only an integer.
     * @param   bool  $reload      reload
     *
     * @return  KunenaMessage
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance($identifier = null, $reload = false): KunenaMessage
    {
        return KunenaMessageHelper::get($identifier, $reload);
    }

    /**
     * The values of the tags of the mail template of a notification: for the html body and for the plain text body.
     *
     * @param   int     $subscription    1 for a subscriber, 0 for a moderator.
     * @param   string  $url             The address of the message.
     * @param   bool    $once            Only the first message is mailed.
     * @param   string  $unsubscribeUrl  The address to unsubscribe (empty when there is none).
     * @param   bool    $approvedAuthor  The recipient is the author of the message which a moderator approved.
     *
     * @return  array  html and plain.
     *
     * @since   Kunena 8.0
     */
    protected function getMailTemplateData(int $subscription, string $url, bool $once, string $unsubscribeUrl, bool $approvedAuthor = false): array
    {
        $topic   = $this->getTopic();
        $subject = $this->subject ?: $topic->subject;

        $authorName = $this->getAuthor()->getName('???', false);

        if ($approvedAuthor) {
            $heading = Text::_(self::subscriptionHeadingKey((bool) $this->parent, true));
            $note    = '';
        } elseif ($subscription) {
            $heading = self::formatEmailHeading(Text::_(self::subscriptionHeadingKey((bool) $this->parent, false)), $this->_config->boardTitle, $authorName);
            $note    = Text::_($this->parent ? 'COM_KUNENA_POST_EMAIL_NOTIFICATION2' : 'COM_KUNENA_POST_EMAIL_NOTIFICATION2_CAT');
        } else {
            $heading = self::formatEmailHeading(Text::_(empty($this->modified_time) ? 'COM_KUNENA_POST_EMAIL_MOD1' : 'COM_KUNENA_POST_EMAIL_MOD3'), $this->_config->boardTitle, $authorName);
            $note    = Text::_('COM_KUNENA_POST_EMAIL_MOD2');
        }

        $more   = $once && !$approvedAuthor ? Text::_($this->parent ? 'COM_KUNENA_POST_EMAIL_NOTIFICATION_MORE_READ' : 'COM_KUNENA_POST_EMAIL_NOTIFICATION_MORE_SUBSCRIBE') : '';
        $footer = Text::_('COM_KUNENA_POST_EMAIL_NOTIFICATION3');
        $esc    = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        $common = [
            'sitename'   => Factory::getApplication()->get('sitename'),
            'boardtitle' => $this->_config->boardTitle,
            'heading'    => $heading,
            'subject'    => $subject,
            'topic'      => $topic->subject,
            'category'   => $this->getCategory()->name,
            'author'     => $authorName,
            'url'        => $url,
        ];

        $html = $common + [
            'message'     => $this->_config->mailFull ? '<p style="margin:18px 0 4px;color:#888888">' . $esc(Text::_('COM_KUNENA_MESSAGE')) . ':</p><div style="border-left:3px solid #dddddd;padding:4px 14px;margin:0 0 6px">' . $this->displayField('message', true, 'subscription') . '</div>' : '',
            'more'        => $more ? '<p style="font-size:14px">' . $esc($more) . '</p>' : '',
            'footer'      => $esc($footer) . ($note !== '' ? '<br>' . $esc($note) : ''),
            'unsubscribe' => self::unsubscribeHtml($unsubscribeUrl, Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_DESC'), Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE')),
        ];

        $plain = $common + [
            'message'     => $this->_config->mailFull ? Text::_('COM_KUNENA_MESSAGE') . ":\n" . $this->displayField('message', false) . "\n" : '',
            'more'        => $more ? $more . "\n" : '',
            'footer'      => $footer . ($note !== '' ? "\n" . $note : ''),
            'unsubscribe' => self::unsubscribePlain($unsubscribeUrl, Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_DESC')),
        ];

        return ['html' => $html, 'plain' => $plain];
    }

    /**
     * The tag {UNSUBSCRIBE} of the HTML of a notification: the text and a link which the recipient clicks (nothing when there
     * is no address: a mail which the recipient did not subscribe to).
     *
     * @param   string  $url          The address to unsubscribe (KunenaEmailUnsubscribe::getUrl()).
     * @param   string  $description  The text before the link (COM_KUNENA_EMAIL_UNSUBSCRIBE_DESC).
     * @param   string  $label        The text of the link (COM_KUNENA_EMAIL_UNSUBSCRIBE).
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function unsubscribeHtml(string $url, string $description, string $label): string
    {
        if ($url === '') {
            return '';
        }

        $esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        return '<p style="font-size:12px;color:#999999">' . $esc($description) . ' <a href="' . $esc($url) . '" style="color:#999999">' . $esc($label) . '</a></p>';
    }

    /**
     * The tag {UNSUBSCRIBE} of the text of a notification: the text, then the address on its own line (which mail programs
     * make a link of).
     *
     * @param   string  $url          The address to unsubscribe.
     * @param   string  $description  The text before the address.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function unsubscribePlain(string $url, string $description): string
    {
        return $url === '' ? '' : $description . "\n" . $url;
    }

    /**
     * The heading of a notification email: the translated text with the forum name (%1$s) and the name of the author (%2$s).
     * A text without a placeholder, or with a placeholder which cannot be filled, gets the forum name appended.
     *
     * @param   string  $text        The translated text.
     * @param   string  $boardTitle  The name of the forum.
     * @param   string  $author      The name of the author of the message.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function formatEmailHeading(string $text, string $boardTitle, string $author): string
    {
        if (preg_match('/%(\d+\$)?s/', $text)) {
            try {
                return \sprintf($text, $boardTitle, $author);
            } catch (ValueError | ArgumentCountError) {
                // A broken translation must not stop the notification.
            }
        }

        return $text . ' ' . $boardTitle;
    }

    /**
     * The ids of the users which are mentioned in a text: [mention userid=1]name[/mention].
     *
     * @param   string  $text  The text of a message.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function getMentionedUserIds(string $text): array
    {
        if (!preg_match_all('/\[mention userid=(\d+)\]/i', $text, $matches)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    /**
     * The text whose mentions tell the mentioned users (e-mail, inbox, popup): without the quotes (withoutQuotes()), and without
     * the blocks which a reader may not see ([hide], [confidential], [private]) nor the code ([code] shows the mention as text).
     * A mention in a block of the moderators told the user that something about him was there, which he could not read.
     *
     * @param   string  $text  The text of a message.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function mentionText(string $text): string
    {
        $text = self::withoutQuotes($text);

        foreach (['hide', 'confidential', 'private', 'code'] as $tag) {
            $text = KunenaParser::removeClosedBlocks($text, '/^\[(?:(' . $tag . ')[= \]]|\/(' . $tag . ')\])/i');
        }

        return $text;
    }

    /**
     * A text without its [quote] blocks (also the nested ones): what the author wrote himself.
     *
     * @param   string  $text  The text of a message.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function withoutQuotes(string $text): string
    {
        return KunenaParser::removeClosedBlocks($text, '/^\[(?:(quote)[= \]]|\/(quote)\])/i');
    }

    /**
     * The users who get no notification of a message: the current user and the author of the message.
     *
     * @param   int  $currentUserId  The id of the current user (the poster or the approving moderator).
     * @param   int  $authorId       The id of the author of the message.
     *
     * @return  int[]
     *
     * @since   Kunena 8.0
     */
    public static function notificationExcludeList(int $currentUserId, int $authorId): array
    {
        return array_values(array_unique(array_filter([$currentUserId, $authorId], static fn (int $id) => $id > 0)));
    }

    /**
     * The language key of the heading of a notification e-mail for a subscriber, or for the author of an approved message.
     *
     * @param   bool  $isReply         The message is a reply (not the first message of a topic).
     * @param   bool  $approvedAuthor  The recipient is the author of the message which a moderator approved.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function subscriptionHeadingKey(bool $isReply, bool $approvedAuthor): string
    {
        if ($approvedAuthor) {
            return 'COM_KUNENA_POST_EMAIL_NOTIFICATION_APPROVED_MESSAGE';
        }

        return $isReply ? 'COM_KUNENA_POST_EMAIL_NOTIFICATION1' : 'COM_KUNENA_POST_EMAIL_NOTIFICATION1_CAT';
    }

    /**
     * Whether the author of an approved message gets the e-mail which tells him that his message was approved.
     *
     * @param   int     $authorId       The id of the author (0 for a guest).
     * @param   int     $approverId     The id of the moderator who approves the message.
     * @param   bool    $authorExists   The user of the author exists.
     * @param   bool    $authorBlocked  The user of the author is blocked.
     * @param   string  $authorEmail    The address of the author.
     * @param   bool    $authorMayRead  The author may read the message.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function authorGetsApprovalEmail(int $authorId, int $approverId, bool $authorExists, bool $authorBlocked, string $authorEmail, bool $authorMayRead): bool
    {
        return $authorId > 0
            && $authorExists
            && !$authorBlocked
            && MailHelper::isEmailAddress($authorEmail)
            && $authorId !== $approverId
            && $authorMayRead;
    }

    /**
     * Add the author of an approved message to the recipients of the notification, once, flagged as the approved author.
     *
     * @param   array   $emailToList  The recipients.
     * @param   object  $author       The author (userid and email).
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public static function addApprovedAuthor(array $emailToList, object $author): array
    {
        $authorId = (int) $author->userid;

        $emailToList = array_values(array_filter($emailToList, static fn ($emailTo) => (int) ($emailTo->id ?? 0) !== $authorId));

        $emailToList[] = (object) [
            'id'             => $authorId,
            'email'          => (string) $author->email,
            'subscription'   => 0,
            'moderator'      => 0,
            'admin'          => 0,
            'approvedAuthor' => 1,
        ];

        return $emailToList;
    }

    /**
     * The address part of the Message-ID of the e-mails of the forum: the domain of the site.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function getMessageIdDomain(): string
    {
        $host = (string) parse_url(Uri::root(), PHP_URL_HOST);
        $host = strtolower(preg_replace('/[^a-z0-9.-]/i', '', $host));

        // The Message-ID needs a domain with a dot.
        return $host !== '' && strpos($host, '.') !== false ? $host : ($host ?: 'localhost') . '.localdomain';
    }

    /**
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getModifiedTime(): KunenaDate
    {
        return new KunenaDate($this->modified_time);
    }

    /**
     * @return  KunenaUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getModifier(): KunenaUser
    {
        return KunenaUserHelper::get($this->modified_by);
    }

    /**
     * Get the number of attachments into a message
     *
     * @return  StdClass
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getNbAttachments()
    {
        $attachments = KunenaAttachmentHelper::getNumberAttachments($this->id);

        $attachs                       = new StdClass();
        $attachs->inline               = 0;
        $attachs->image                = 0;
        $attachs->file                 = 0;
        $attachs->totalNonProtected    = 0;
        $attachs->readable             = 0;
        $attachs->totalProtected       = 0;
        $attachs->totalPrivate         = 0;

        foreach ($attachments as $attach) {
            if ($attach->inline) {
                $attachs->inline = $attachs->inline + 1;
            }

            if ($attach->isImage()) {
                $attachs->image = $attachs->image + 1;
            } else {
                $attachs->file = $attachs->file + 1;
            }

            if ($attach->protected == 0) {
                $attachs->totalNonProtected = $attachs->totalNonProtected + 1;
            }

            if ($attach->isAuthorised('read')) {
                if (!$attach->inline) {
                    $attachs->readable = $attachs->readable + 1;
                }
            }

            if ($attach->protected != 32) {
                $attachs->totalProtected = $attachs->totalProtected + 1;
            }

            if ($attach->protected == 32) {
                $attachs->totalPrivate = $attachs->totalPrivate + 1;
            }
        }

        return $attachs;
    }

    /**
     * @return  KunenaMessage
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getParent(): KunenaMessage
    {
        return KunenaMessageHelper::get($this->parent);
    }

    /**
     * @param   null|KunenaCategory  $category  category
     *
     * @return  Uri|boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getPermaUri($category = null)
    {
        $category = $category ? KunenaCategoryHelper::get($category) : $this->getCategory();

        if (!$this->exists() || !$category->exists()) {
            return false;
        }

        return Uri::getInstance("index.php?option=com_kunena&view=topic&catid={$category->id}&id={$this->thread}&mesid={$this->id}");
    }

    /**
     *  Get permanent topic URL without domain.
     *
     * If you want to add domain (for email etc), you can prepend the output with this:
     * Uri::getInstance()->toString(array('scheme', 'host', 'port'))
     *
     * @param   null|KunenaCategory  $category  Fake category if needed. Used for aliases.
     * @param   bool                 $xhtml     xhtml
     *
     * @return  string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getPermaUrl($category = null, $xhtml = true): string
    {
        $uri = $this->getPermaUri($category);

        return KunenaRoute::_($uri, $xhtml);
    }

    /**
     * Get published state in text.
     *
     * @return  string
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
     * Get the substring
     *
     * @param   string   $string  string
     * @param   integer  $start   start
     * @param   integer  $length  length
     *
     * @return  string
     *
     * @since   Kunena 5.0.2
     */
    public function getsubstr(string $string, int $start, int $length): string
    {
        $mbString = \extension_loaded('mbstring');

        if ($mbString) {
            $title = mb_substr($string, $start, $length);
        } else {
            $title2 = substr($string, $start, $length);
            $title  = preg_replace(
                '/[\x00-\x08\x10\x0B\x0C\x0E-\x19\x7F]' .
                    '|[\x00-\x7F][\x80-\xBF]+' .
                    '|([\xC0\xC1]|[\xF0-\xFF])[\x80-\xBF]*' .
                    '|[\xC2-\xDF]((?![\x80-\xBF])|[\x80-\xBF]{2,})' .
                    '|[\xE0-\xEF](([\x80-\xBF](?![\x80-\xBF]))|(?![\x80-\xBF]{2})|[\x80-\xBF]{3,})/S',
                '',
                $title2
            );
        }

        return $title;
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
        $properties = [
            'id'               => $this->id,
            'parent'           => $this->parent,
            'thread'           => $this->thread,
            'catid'            => $this->catid,
            'name'             => $this->name,
            'userid'           => $this->userid,
            'email'            => $this->email,
            'subject'          => $this->subject,
            'time'             => $this->time,
            'ip'               => $this->ip,
            'topic_emoticon'   => $this->topic_emoticon,
            'locked'           => $this->locked,
            'hold'             => $this->hold,
            'ordering'         => $this->ordering,
            'hits'             => $this->hits,
            'moved'            => $this->moved,
            'deleted_time'     => $this->deleted_time,
            'modified_by'      => $this->modified_by,
            'modified_time'    => $this->modified_time,
            'modified_reason'  => $this->modified_reason,
            'scheduled_time'   => $this->scheduled_time,
            'scheduled_review' => $this->scheduled_review,
            'message'          => $this->message,
        ];

        return $properties;
    }

    /**
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getTime(): KunenaDate
    {
        return new KunenaDate($this->time);
    }

    /**
     * @return KunenaTopic|null
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public function getTopic(): ?KunenaTopic
    {
        if (!$this->_topic) {
            $this->_topic = KunenaTopicHelper::get($this->thread);
        }

        return $this->_topic;
    }

    /**
     * @param   null|KunenaCategory  $category  Fake category if needed. Used for aliases.
     *
     * @return  Uri
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUri($category = null)
    {
        return $this->getTopic()->getUri($category, $this);
    }

    /**
     * @param   null|KunenaCategory  $category  Fake category if needed. Used for aliases.
     * @param   bool                 $xhtml     xhtml
     * @param   int                  $itemid    itemid
     *
     * @return string
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getUrl($category = null, $xhtml = true, $itemid = 0): string
    {
        return $this->getTopic()->getUrl($category, $xhtml, $this, $itemid);
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  KunenaTopicUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUserTopic($user = null)
    {
        return $this->getTopic()->getUserTopic($user);
    }

    /**
     * Returns true if user is authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public function isAuthorised(string $action = 'read', ?KunenaUser $user = null)
    {
        if ($this->_config->readOnly) {
            // Special case to ignore authorisation.
            if ($action != 'read') {
                return false;
            }
        }

        return !$this->tryAuthorise($action, $user, false);
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function isNew($user = null): bool
    {
        $user = KunenaUserHelper::get($user);

        if (!$this->_config->showNew || !$user->exists()) {
            return false;
        }

        $session = KunenaFactory::getSession();

        if ($this->time < $session->getAllReadTime()) {
            return false;
        }

        $allreadtime = KunenaCategoryUserHelper::get($this->getCategory()->id, $user)->allreadtime;

        if ($allreadtime && $this->time < $allreadtime) {
            return false;
        }

        $read = KunenaTopicUserReadHelper::get($this->getTopic(), $user);

        if ($this->id == $read->message_id || $this->time < $read->time) {
            return false;
        }

        return true;
    }

    /**
     * Method to load a \Kunena\Forum\Libraries\Forum\Message\Message object by id.
     *
     * @param   mixed  $id  The message id to be loaded
     *
     * @return  boolean  True on success
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function load($id = null): bool
    {
        $exists        = parent::load($id);
        $this->_hold   = $exists ? $this->hold : 1;
        $this->_thread = $this->thread;

        return $exists;
    }

    /**
     * @param   mixed  $user  user
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function makeAnonymous($user = null): void
    {
        $user = KunenaUserHelper::get($user);

        if ($user->userid == $this->userid && $this->modified_by == $this->userid) {
            // I am the author and previous modification was made by me => delete modification information to hide my personality
            $this->modified_by     = 0;
            $this->modified_time   = 0;
            $this->modified_reason = '';
        } elseif ($user->userid == $this->userid) {
            // I am the author, but somebody else has modified the message => leave modification information intact
            $this->modified_by     = null;
            $this->modified_time   = null;
            $this->modified_reason = null;
        }

        // The author, for the edit history (see save()).
        $this->_anonymousAuthor = (int) $this->userid;

        // Remove userid, email and ip address
        $this->userid = 0;
        $this->ip     = '';
        $this->email  = null;
    }

    /**
     * @param   array       $fields      fields
     * @param   int         $useridfromparent
     * @param   null|array  $safefields  safefields
     *
     * @return  array
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function newReply($fields = [], $useridfromparent = 0, $safefields = null): array
    {
        $user     = KunenaUserHelper::get();
        $topic    = $this->getTopic();
        $category = $this->getCategory();

        $message = new KunenaMessage();
        $message->setTopic($topic);
        $message->parent  = $this->id;
        $message->thread  = $topic->id;
        $message->catid   = $topic->category_id;
        $message->name    = $user->getName('');
        $message->userid  = $user->userid;
        $message->subject = $this->subject;
        $message->ip      = KunenaUserHelper::getUserIp();

        // Add IP to user.
        if (KunenaConfig::getInstance()->ipTracking) {
            if (empty($user->ip)) {
                $user->ip = KunenaUserHelper::getUserIp();
            }
        }

        // The author of the topic: a member. A guest (0) was the author of every topic of a guest or of an anonymous member, so any
        // visitor who may write renamed such a topic with a reply.
        // A moderator of this category (of any category was enough). The topic is renamed only by a subject which the poster changed:
        // the forms send the subject of the message replied to, so a reply to an older post renamed the topic back to its subject.
        if ((KunenaConfig::getInstance()->allowChangeSubject && (int) $message->userid > 0 && $topic->first_post_userid == $message->userid) || KunenaUserHelper::getMyself()->isModerator($category)) {
            if (isset($fields['subject']) && (string) $fields['subject'] !== (string) $this->subject) {
                $topic->subject = $fields['subject'];
            }
        }

        if ($topic->hold) {
            // If topic was unapproved or deleted, use the same state for the new message
            $message->hold = $topic->hold;
        } else {
            // Otherwise message is either unapproved or published depending on whether the category is moderated or not
            $message->hold = $category->review ? (int) !$category->isAuthorised('moderate', $user) : 0;
        }

        if ($fields['quote'] === true && !KunenaMessageQuotes::hiddenForGuest($this)) {
            // The [quote] block of the message, without its confidential and private parts (KunenaMessageQuotes::block).
            $message->message = KunenaMessageQuotes::block(
                (int) $this->id,
                (int) $useridfromparent,
                // The author of the message, as Multi-quote names him: the name of the user (userid) was empty for the message of
                // a visitor, and the quote was "anonymous wrote:".
                (string) $this->getAuthor()->getName(),
                (string) $this->message,
                !KunenaUserHelper::getMyself()->exists()
            );
        } else {
            if (\is_array($safefields)) {
                $message->bind($safefields);
            }

            if (\is_array($fields)) {
                $message->bind($fields, ['name', 'email', 'subject', 'message'], true);
            }
        }

        return [$topic, $message];
    }

    /**
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function notificationCloseConnection(): void
    {
        $app = Factory::getApplication();
        $app->setHeader('Connection', 'close');
    }

    /**
     * Mark a published message as told to its subscribers (the column notified), once.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function markNotified(): void
    {
        if ((int) $this->hold !== KunenaForum::PUBLISHED || !empty($this->notified) || !$this->id) {
            return;
        }

        try {
            $this->_db->setQuery(
                $this->_db->createQuery()
                    ->update($this->_db->quoteName('#__kunena_messages'))
                    ->set($this->_db->quoteName('notified') . ' = 1')
                    ->where($this->_db->quoteName('id') . ' = ' . (int) $this->id)
            )->execute();

            $this->notified = 1;
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }
    }

    /**
     * Choose how to handle the notification : store in queue for later in task plugin or send it now
     *
     * @param   null|string  $url       url
     * @param   boolean      $approved  false
     * @param   boolean      $type  Default on false mean to store the notification in queue (in database)
     *
     * @return  boolean|false
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public function processNotification($url = null, $approved = false, $type = false)
    {
        $this->_approved = $approved;

        // A published message: its subscribers are told now, once (see TopicController::approve()).
        $this->markNotified();

        // Gather data to be able to the handle to send the notification
        list($emailToList, $once, $sentusers) = $this->gatherNotificationData();

        // An inbox stores the notification for the users, and tells which of them do not want the e-mail as well.
        if (!empty($emailToList)) {
            $inboxUsers = [];

            foreach ($emailToList as $emailTo) {
                if (!empty($emailTo->id)) {
                    $inboxUsers[(int) $emailTo->id] = !empty($emailTo->follower) ? 'follow' : ($emailTo->subscription ? 'subscription' : 'moderation');
                }
            }

            foreach (array_unique($inboxUsers) as $inboxType) {
                $noMail = KunenaPrivate::getInstance()->notify($this, $inboxType, array_keys(array_filter($inboxUsers, static fn ($type) => $type === $inboxType)));

                if ($noMail) {
                    $emailToList = array_values(array_filter($emailToList, static fn ($emailTo) => !\in_array((int) ($emailTo->id ?? 0), $noMail, true)));
                }
            }
        }

        // No need to go further if mail settings are not configured
        $joomlaConfig = Factory::getApplication()->getConfig();

        if (!$joomlaConfig->get('mailonline') || !$this->_config->sendEmails) {
            return false;
        }

        // The author of an approved message gets one e-mail which tells him that a moderator approved it.
        if ($approved) {
            $author = KunenaUserHelper::get($this->userid);

            if (self::authorGetsApprovalEmail((int) $this->userid, (int) KunenaUserHelper::getMyself()->userid, $author->exists(), $author->isBlocked(), (string) $author->email, $this->isAuthorised('read', $author))) {
                $emailToList = self::addApprovedAuthor($emailToList, $author);
            }
        }

        // The subscribers who chose a daily or weekly digest: the post is collected for their digest, they get no e-mail now.
        // Only when a task of the scheduler sends the digests: without that task they would get no e-mail at all.
        if (!empty($emailToList) && (int) ($this->_config->digestEmails ?? 1) && KunenaDigest::isAvailable()) {
            [$emailToList, $digestUsers] = KunenaDigest::split($emailToList, KunenaDigest::frequencies(array_column($emailToList, 'id')));

            if ($digestUsers) {
                try {
                    KunenaDigest::collect((int) $this->id, $digestUsers, (int) $this->time);
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);
                }
            }
        }

        // Nobody to notify: do not queue or send an empty notification
        if (empty($emailToList)) {
            return false;
        }

        if (!$url) {
            // The address itself, not escaped for HTML: the mail escapes it where it is HTML. On a site without SEF addresses
            // the link of the mail of an approved post had "&amp;" between its values, and led nowhere.
            $url = KunenaRoute::siteHost() . $this->getPermaUrl(null, false);
        }

        $topic = $this->getTopic();

        $subject     = $this->subject ? $this->subject : $topic->subject;

        if ($type) {
            // Send the notification now
            return $this->sendNotificationNow($emailToList, $subject, $url, $once, $sentusers);
        }
        // Store the notification in queue
        $columns = ['subject', 'messageId', 'url', 'emailListJson', 'categoryName', 'once', 'sentusers'];

        $values = [$this->_db->quote($subject), $this->id, $this->_db->quote($url), $this->_db->quote(json_encode($emailToList)), $this->_db->quote($this->getCategory()->name), (int) $once, $this->_db->quote(json_encode($sentusers))];

        $query     = $this->_db->createQuery()
            ->insert($this->_db->quoteName('#__kunena_notifications_mailsqueue'))
            ->columns($this->_db->quoteName($columns))
            ->values(implode(',', $values));

        $this->_db->setQuery($query);

        try {
            $this->_db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return true;
    }

    /**
     * @param   int  $value  value
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function publish($value = KunenaForum::PUBLISHED)
    {
        if ($this->hold == $value) {
            return true;
        }

        $this->hold = (int) $value;

        return $this->save();
    }

    /**
     * Remove listed attachments from the message.
     *
     * @param   array  $ids  ids
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function removeAttachments(array $ids): void
    {
        $this->_attachments_del += $this->getAttachments($ids, 'none');
    }

    /**
     * Method to save the \Kunena\Forum\Libraries\Forum\Message\Message object to the database.
     *
     * @return bool
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function save(): bool
    {
        $user = KunenaUserHelper::getMyself();

        if ($user->userid == 0 && $this->userid) {
            $user = KunenaUserHelper::get($this->userid);
        }

        if ($user->userid == 0 && !$this->_config->pubWrite) {
            throw new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN'), 401);
        }

        $isNew = !$this->_exists;

        $topic    = $this->getTopic();
        $newTopic = !$topic->exists();

        if ($newTopic) {
            // Create topic, but do not cascade changes to category etc..
            try {
                $topic->save(false);
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }

            $this->_thread = $this->thread = $topic->id;
        }

        // Create message. If we created a new topic, remember to delete it too: also when the check refuses the message with an
        // exception (the same text again, the flood protection), else every refused double post left a topic without a post.
        try {
            // One new message of the poster at a time, else messages which are sent together all pass the checks. The one who posts, not
            // the user of the message: an anonymous message has none.
            $poster = (int) $user->userid ?: (string) KunenaUserHelper::getUserIp();
            $saved  = $isNew ? KunenaMessageLock::run($this->_db, (string) $poster, fn () => parent::save()) : parent::save();
        } catch (Exception $e) {
            if ($newTopic) {
                $topic->delete();
            }

            throw $e;
        }

        if (!$saved) {
            if ($newTopic) {
                $topic->delete();
            }

            return false;
        }

        if ($isNew) {
            $this->_hold = 1;
        }

        // Update attachments and message text
        $update = $this->updateAttachments();

        // Did we change anything?
        if ($update) {
            if ($isNew && trim($this->message) == '') {
                // Oops, no attachments remain and the message becomes empty.
                // Let's delete the new message and fail on save.
                $this->delete();

                // If we created a new topic, remember to delete it too.
                if ($newTopic) {
                    $topic->delete();
                }

                throw new Exception(Text::_('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE'));
            }

            $table = $this->getTable();
            $table->bind($this->getTableProperties());
            $table->exists(true);

            try {
                $table->store();
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }
        }

        // Cascade changes to other tables
        $this->update($newTopic);

        // The edit history: the version before an edit, when the setting keeps it.
        if (!$isNew && $this->_previousVersion !== null) {
            $previous               = $this->_previousVersion;
            $this->_previousVersion = null;

            if ((int) ($this->_config->editHistory ?? KunenaMessageHistory::MODERATORS) !== KunenaMessageHistory::OFF) {
                KunenaMessageHistory::record($this, $previous, KunenaUserHelper::get((int) $this->modified_by));
            }
        }

        // A message which its author made anonymous: his earlier edits in its history do not name him ("Edited by" him told who wrote
        // it, although the IP address and the e-mail were removed for that).
        if (!$isNew && $this->_anonymousAuthor && !(int) $this->userid) {
            KunenaMessageHistory::anonymize((int) $this->id, $this->_anonymousAuthor);
            $this->_anonymousAuthor = 0;
        }

        return true;
    }

    /**
     * The mentions of an approved message. A message which was published before (notified: an edit sent it back to review) had its
     * mentions mailed then: only the users which the edit added are told, from the version before the edit (none when the history
     * is off). Every mentioned user got the e-mail again at each approval.
     *
     * @param   bool  $publishedBefore  The message was notified before this approval (read before the approval marks it).
     *
     * @return  int  The number of e-mails which were sent.
     *
     * @since   Kunena 8.0
     */
    public function sendApprovalMentionNotifications(bool $publishedBefore): int
    {
        $old = '';

        if ($publishedBefore) {
            $versions = KunenaMessageHistory::getVersions((int) $this->id);
            $old      = $versions ? (string) end($versions)->message : (string) $this->message;
        }

        return $this->sendMentionNotifications($old);
    }

    /**
     * Send an e-mail to the users who are mentioned in the message: the ones who are not mentioned in the old text (an edit
     * does not send the e-mail again), are not the author, may read the message and want the e-mail.
     *
     * @param   string  $oldText  The text of the message before an edit (empty for a new message).
     * @param   bool    $isNew    Is it a new message: the users who get the notification of the message anyway do not get a second e-mail.
     * @param   string  $url      The address of the message in the e-mail (empty: its address on the site, with the router of the
     *                            application; the REST API gives the address on the site).
     *
     * @return  int  The number of e-mails which were sent.
     *
     * @since   Kunena 8.0
     */
    public function sendMentionNotifications(string $oldText = '', bool $isNew = true, string $url = ''): int
    {
        if ($this->hold != 0) {
            return 0;
        }

        // A mention inside a quote is the mention of the quoted post: each reply which quoted that post told the user again.
        $userids = array_diff(self::getMentionedUserIds(self::mentionText((string) $this->message)), self::getMentionedUserIds(self::mentionText($oldText)));
        $userids = \array_slice($userids, 0, 10);

        if (!$userids) {
            return 0;
        }

        // The author of an anonymous post is known in the request of the post (makeAnonymous()): the users who ignore him and he
        // himself are left out as for his other posts (the ignore list of nobody was read). The notifications do not name him.
        $author = $this->_anonymousAuthor ?: (int) $this->userid;

        // The users who get the e-mail of the new message (subscribers, moderators) do not need a second one.
        $skip = [(int) $this->userid => true, $author => true];

        foreach (KunenaUserIgnore::getIgnoredBy($author) as $ignoring) {
            $skip[(int) $ignoring] = true;
        }

        if ($isNew) {
            list($emailToList) = $this->gatherNotificationData();

            foreach ((array) $emailToList as $emailTo) {
                if (!empty($emailTo->id)) {
                    $skip[(int) $emailTo->id] = true;
                }
            }
        }

        // The users who are mentioned and may read the message.
        $recipients = [];

        foreach ($userids as $userid) {
            $recipient = KunenaUserHelper::get($userid);

            if (!isset($skip[$userid]) && $recipient->exists() && !$recipient->blocked && $this->isAuthorised('read', $recipient)) {
                $recipients[] = (int) $userid;
            }
        }

        // An inbox stores the notification for them, and tells which of them do not want the e-mail as well.
        $noMail = $recipients ? KunenaPrivate::getInstance()->notify($this, 'mention', $recipients) : [];

        if (empty($this->_config->mentionEmail) || !$this->_config->sendEmails || !Factory::getApplication()->getConfig()->get('mailonline')) {
            return 0;
        }

        $topic      = $this->getTopic();
        $authorName = $this->getAuthor()->getName($this->name, false);
        $url        = $url !== '' ? $url : KunenaRoute::siteHost() . $this->getPermaUrl(null, false);
        $url        = KunenaEmail::utm($url);
        $sender     = !empty($this->_config->emailSenderName) ? MailHelper::cleanAddress($this->_config->emailSenderName) : MailHelper::cleanAddress($this->_config->boardTitle);
        $sent       = 0;

        KunenaFactory::loadLanguage('com_kunena', 'site');

        foreach ($userids as $userid) {
            if (isset($skip[$userid]) || \in_array((int) $userid, $noMail, true)) {
                continue;
            }

            $recipient = KunenaUserHelper::get($userid);

            // A user who is blocked, has no valid address, may not read the message or has switched the e-mail off gets none.
            if (
                !$recipient->exists() || $recipient->blocked || !MailHelper::isEmailAddress((string) $recipient->email)
                || KunenaUserHelper::getJoomlaParam($userid, 'kunena_mention_email', 1) == 0
                || !$this->isAuthorised('read', $recipient)
            ) {
                continue;
            }

            // "Treat as System Email": only the users who receive the system e-mails of Joomla, as for the e-mails of the subscriptions.
            if (!empty($this->_config->useSystemEmails) && !Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $userid)->sendEmail) {
                continue;
            }

            // The e-mail is in the language of the user who gets it (as the e-mails of the subscriptions), not in that of the poster.
            $language        = Factory::getApplication()->getLanguage();
            $currentLanguage = $language->getTag();
            $mailLanguage    = (string) ($recipient->language ?? '');

            if ($mailLanguage !== '' && $mailLanguage !== $currentLanguage) {
                KunenaFactory::loadLanguageMail('com_kunena', 'site', $mailLanguage);
            }

            try {
                $subject = MailHelper::cleanSubject(Text::sprintf('COM_KUNENA_MENTION_EMAIL_SUBJECT', $authorName, $topic->subject));
                $body    = '<p>' . Text::sprintf('COM_KUNENA_MENTION_EMAIL_BODY', htmlspecialchars($authorName, ENT_QUOTES, 'UTF-8'), htmlspecialchars($topic->subject, ENT_QUOTES, 'UTF-8')) . '</p>'
                    . '<p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . Text::_('COM_KUNENA_MENTION_EMAIL_LINK') . '</a></p>';
                $text    = Text::sprintf('COM_KUNENA_MENTION_EMAIL_BODY', $authorName, $topic->subject) . "\n\n" . Text::_('COM_KUNENA_MENTION_EMAIL_LINK') . ":\n" . $url;

                $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                $mail->setSubject($subject);
                $mail->setSender([$this->_config->email, $sender]);

                if (KunenaMailTemplate::isUsed('com_kunena.mention')) {
                    // The mail template of Joomla (Users, Mail Templates).
                    $values = [
                        'sitename' => Factory::getApplication()->get('sitename'),
                        'author'   => $authorName,
                        'topic'    => $topic->subject,
                        'url'      => $url,
                    ];

                    if (KunenaMailTemplate::send('com_kunena.mention', (string) ($recipient->language ?? ''), $mail, $values, [], ['sitename', 'author', 'topic', 'url'], (string) $recipient->email)) {
                        $sent++;
                    }

                    continue;
                }

                KunenaEmail::setBody($mail, $body, $text);

                if (KunenaEmail::send($mail, [$recipient->email])) {
                    $sent++;
                }
            } catch (Exception) {
                // A mention e-mail which fails must not stop the post.
            } finally {
                if ($mailLanguage !== '' && $mailLanguage !== $currentLanguage) {
                    $language->load('com_kunena', KPATH_SITE, $currentLanguage, true, false);
                }
            }
        }

        return $sent;
    }

    /**
     * Send the notification mail
     *
     * @param   array    $emailToList  Contains a list of users to whom the notification will be sent
     * @param   string   $subject  The subject of the notification mail
     * @param   string   $url  The url of the message of the notification mail
     * @param   boolean  $once
     * @param   array    $sentusers
     * @param   callable|null  $onRecipientSent  Callback for each successfully sent recipient
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public function sendNotificationNow($emailToList, $subject, $url, $once, $sentusers, ?callable $onRecipientSent = null): bool
    {
        $mailnamesender = !empty($this->_config->emailSenderName) ? MailHelper::cleanAddress($this->_config->emailSenderName) : MailHelper::cleanAddress($this->_config->boardTitle);

        $app             = Factory::getApplication();
        $lang            = $app->getLanguage();
        $currentLanguage = $lang->getTag();

        KunenaFactory::loadLanguage('com_kunena', 'site');
        KunenaFactory::loadLanguage('com_kunena.libraries', 'admin');

        // Send one email per recipient, in their own language.
        $success = true;

        // The e-mail to the author of an approved message does not count for the rule of the visible address.
        $otherRecipients = \count(array_filter($emailToList, static fn ($emailTo) => empty($emailTo->approvedAuthor)));

        foreach ($emailToList as $recipientIndex => $emailTo) {
            if (!$emailTo->email || !MailHelper::isEmailAddress($emailTo->email)) {
                continue;
            }

            if (
                $this->_config->emailVisibleAddress == $emailTo->email &&
                !(
                    $otherRecipients == 1 &&
                    ($emailTo->moderator || $emailTo->subscription)
                )
            ) {
                continue;
            }

            // The queue is sent later than the message was posted: a message which was deleted or moved to a category which the
            // user may not read in the meantime is not for him any more (the e-mail gives its text). Nor for an account which was
            // deleted or blocked since (the privacy tools of Joomla block it and replace its address): the address of the queue is
            // the one he had, and he got the e-mail there. The lists of the queue leave out the blocked accounts the same way.
            if (
                !empty($emailTo->id)
                && (!KunenaUserHelper::get((int) $emailTo->id)->exists() || KunenaUserHelper::get((int) $emailTo->id)->blocked
                    || !$this->isAuthorised('read', KunenaUserHelper::get((int) $emailTo->id)))
            ) {
                if ($onRecipientSent !== null) {
                    $onRecipientSent($recipientIndex);
                }

                continue;
            }

            // Determine subscription type (1 = subscriber, 0 = moderator/admin).
            $subscriptionType = $emailTo->subscription ? 1 : 0;

            // Load the recipient's language if it differs from the current one.
            $recipientLanguage = null;

            if (!empty($emailTo->id)) {
                $kunenaUser = KunenaUserHelper::get((int) $emailTo->id);

                if (!empty($kunenaUser->language)) {
                    $recipientLanguage = $kunenaUser->language;
                }
            }

            $languageChanged = $recipientLanguage && $recipientLanguage !== $currentLanguage;

            KunenaFactory::loadLanguageMail(
                'com_kunena',
                'site',
                $recipientLanguage
            );

            KunenaFactory::loadLanguageMail(
                'com_kunena.libraries',
                'admin',
                $recipientLanguage
            );

            try {
                $mailSubject = MailHelper::cleanSubject($subject . " (" . $this->getCategory()->name . ")");

                $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                $mail->setSubject($mailSubject);
                $mail->setSender([$this->_config->email, $mailnamesender]);

                if (!$this->deliverNotification($mail, $subscriptionType, $mailSubject, $url, $once && empty($emailTo->categorySubscriber), (int) ($emailTo->id ?? 0), !empty($emailTo->follower), (string) $emailTo->email, (string) $recipientLanguage, !empty($emailTo->approvedAuthor))) {
                    $success = false;
                } elseif ($onRecipientSent !== null) {
                    $onRecipientSent($recipientIndex);
                }
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            } finally {
                // Restore original language regardless of success or failure: from the folders which the switch loaded (the files
                // of Kunena are not in the language folder of the site, so the load found nothing, the strings stayed in the
                // language of the last recipient, and a mention mail sent after them or the next page was in it), both files.
                if ($languageChanged) {
                    KunenaFactory::loadLanguageMail('com_kunena', 'site', $currentLanguage);
                    KunenaFactory::loadLanguageMail('com_kunena.libraries', 'admin', $currentLanguage);
                }
            }
        }

        // Update subscriptions.
        if ($success && $once && $sentusers) {
            $sentusers = implode(',', $sentusers);
            $query     = $this->_db->createQuery()
                ->update('#__kunena_user_topics')
                ->set('subscribed=2')
                ->where("topic_id={$this->thread}")
                ->where("user_id IN ({$sentusers})")
                ->where('subscribed=1');

            $this->_db->setQuery($query);

            try {
                $this->_db->execute();
            } catch (ExecutionFailureException $e) {
                throw new Exception($e->getMessage());
            }
        }

        return $success;
    }

    /**
     * @param   KunenaTopic  $topic  topic
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function setTopic(KunenaTopic $topic): void
    {
        $this->_topic = $topic;

        if ($topic->id) {
            $this->thread = $topic->id;
        }
    }

    /**
     * Throws an exception if user isn't authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     * @param   bool             $throw   trow
     *
     * @return  mixed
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
        if ($user === null) {
            $user = KunenaUserHelper::getMyself();
        }

        if (empty($this->_authcache[$user->userid][$action])) {
            // Unknown action - throw invalid argument exception.
            if (!isset(self::$actions[$action])) {
                throw new InvalidArgumentException(Text::sprintf('COM_KUNENA_LIB_AUTHORISE_INVALID_ACTION', $action), 500);
            }

            // Load category authorisation.
            if (!isset($this->_authtcache[$user->userid][$action])) {
                $this->_authtcache[$user->userid][$action] = $this->getTopic()->tryAuthorise('post.' . $action, $user, false);
            }

            $this->_authcache[$user->userid][$action] = $this->_authtcache[$user->userid][$action];

            if (empty($this->_authcache[$user->userid][$action])) {
                foreach (self::$actions[$action] as $function) {
                    if (!isset($this->_authfcache[$user->userid][$function])) {
                        $authFunction                                = 'authorise' . $function;
                        $this->_authfcache[$user->userid][$function] = $this->$authFunction($user);
                    }

                    $error = $this->_authfcache[$user->userid][$function];

                    if ($error) {
                        $this->_authcache[$user->userid][$action] = $error;
                        break;
                    }
                }
            }
        }

        $exception = $this->_authcache[$user->userid][$action];

        // Throw or return the exception.
        if ($throw && $exception) {
            throw $exception;
        }

        return $exception;
    }

    /**
     * @param   bool  $newTopic  new topic
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function update($newTopic = false): void
    {
        // If post was published and then moved, we need to update old topic
        if (!$this->_hold && $this->_thread && $this->_thread != $this->thread) {
            $topic = KunenaTopicHelper::get($this->_thread);

            try {
                $topic->update($this, -1);
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }
        }

        $postDelta = $this->delta();
        $topic     = $this->getTopic();

        // New topic
        if ($newTopic) {
            $topic->hold = 0;
        }

        // Update topic
        if (!$this->hold && $topic->hold && $topic->exists()) {
            // We published message -> publish and recount topic. The recount counts this message already (in the topic, the
            // category, the user topics and the users): adding the post delta again would count it twice.
            $topic->hold = 0;
            $topic->recount();
        } else {
            try {
                $topic->update($this, $postDelta);
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }

            // The first message of a public topic is approved after an edit: its title is the one of the topic now, it was not while
            // the message waited.
            if (
                $postDelta > 0 && !$newTopic && (int) $this->_hold === KunenaForum::UNAPPROVED && (int) $topic->first_post_id === (int) $this->id
                && (string) $this->subject !== '' && (string) $this->subject !== (string) $topic->subject
            ) {
                $topic->subject = $this->subject;
                $topic->save();
            }
        }

        // Activity integration (Smart Search indexes the message through the plugin "Kunena - Finder", on onKunenaAfterSave)
        $activity = KunenaFactory::getActivityIntegration();

        if ($postDelta < 0) {
            $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
            $dispatcher->dispatch('onDeleteKunenaPost', new KunenaDeleteEvent('onDeleteKunenaPost', ['context' => 'com_kunena.post', 'subject' => $this, 'ids' => [$this->id]]));
            $activity->onAfterDelete($this);
        } elseif ($postDelta > 0) {
            // For the author, who has read his own post: a moderator who approved or restored a post from a list (without opening the
            // topic) got the whole topic marked read, also the other replies which he never saw.
            if ((int) $this->userid > 0 && (int) $this->userid === (int) KunenaUserHelper::getMyself()->userid) {
                $topic->markRead();
            }

            // A message which comes back from the trash was posted already: the integrations gave its points, its entry of the
            // activity stream and its notifications then, and gave them again at every restore. They are told about a restore.
            if ((int) $this->_hold >= KunenaForum::DELETED) {
                $activity->onAfterUndelete($this);
            } elseif ($this->parent == 0) {
                $activity->onAfterPost($this);
            } else {
                $activity->onAfterReply($this);
            }
        }
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    protected function updateAttachments(): bool
    {
        // Save new attachments and update message text
        $message = $this->message;
        $app     = Factory::getApplication();

        // No more files in a message than the option attachmentLimit allows (the uploader stops there, a request did not): the files
        // which stay in the message count, the new ones which do not fit are left out.
        $limit = (int) $this->_config->attachmentLimit;

        if ($limit > 0) {
            $kept = $this->id ? array_diff_key($this->getAttachments(false, 'none'), $this->_attachments_del) : [];
            $room = max(0, $limit - \count($kept));

            foreach ($this->_attachments_add as $tmpid => $attachment) {
                if (isset($kept[$attachment->id])) {
                    continue;
                }

                if ($room > 0) {
                    $room--;
                } else {
                    unset($this->_attachments_add[$tmpid]);
                }
            }
        }

        // The length of the text was checked before this, and the tag of a saved file can be longer than the one it replaces: the
        // tags take no more than the bytes which are left, and a text of the maximum length (or a longer one of before there was a
        // maximum) does not grow. Thousands of tags of one file made it longer with every edit, up to megabytes.
        $bytesLeft = max(0, self::MAX_LENGTH - \strlen(trim((string) $message)));

        foreach ($this->_attachments_add as $tmpid => $attachment) {
            if ($attachment->exists() && $attachment->mesid) {
                try {
                    $attachment->save();
                } catch (Exception $e) {
                    $app->enqueueMessage($e->getMessage(), 'error');
                }
            }

            // An attachment which is new to this message needs the right to attach it in the category of the message: it
            // may have been uploaded in another category. The result of the check was thrown away before.
            if ($attachment->mesid != $this->id) {
                $denied = $this->getCategory()->tryAuthorise(
                    $attachment->IsImage() ? 'topic.post.attachment.createimage' : 'topic.post.attachment.createfile',
                    null,
                    false
                );

                if ($denied) {
                    $app->enqueueMessage($denied->getMessage(), 'error');

                    // Not attached: the attachment is left as it was.
                    continue;
                }
            }

            // The edit form sends the files which the message has already: they are counted in the topic already. They were
            // counted again on every edit.
            $new               = (int) $attachment->mesid !== (int) $this->id;
            $attachment->mesid = $this->id;
            $saved             = false;

            try {
                $saved = (bool) $attachment->save();
            } catch (Exception $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
            }

            // A file which was not saved is not in the message: it was counted in the topic, and its tag became an empty one (the
            // tags of the uploads which are left go below).
            if (!$saved) {
                continue;
            }

            // Update attachments count and fix attachment name inside message
            if ($new) {
                $this->getTopic()->attachments++;
            }
            // The tag is written by a callback: the name of the file is text, and as a replacement a $0 or \1 in it (the upload
            // without JavaScript keeps the name) was read as a part of the match.
            // Without the name when there is no room for it (the file is found by its number), and no tag when there is no room for
            // that either: the file is still in the message.
            $tags          = ["[attachment={$attachment->id}]{$attachment->filename}[/attachment]", "[attachment={$attachment->id}][/attachment]", ''];
            $this->message = preg_replace_callback(
                '/\[attachment\:' . (int) $tmpid . '\].*?\[\/attachment\]/u',
                static function (array $match) use ($tags, &$bytesLeft): string {
                    // The last tag of the list (none) when none of them has room.
                    $tag    = '';
                    $growth = -\strlen($match[0]);

                    foreach ($tags as $tag) {
                        $growth = \strlen($tag) - \strlen($match[0]);

                        if ($growth <= $bytesLeft) {
                            break;
                        }
                    }

                    $bytesLeft -= $growth;

                    return $tag;
                },
                $this->message
            );
        }

        // Delete removed attachments and update attachments count and message text
        foreach ($this->_attachments_del as $attachment) {
            if ($attachment->mesid && $attachment->mesid != $this->id) {
                // Attachment doesn't belong to this message => skip it.
                continue;
            }

            $exception = $attachment->tryAuthorise('delete', null, false);

            if ($exception) {
                throw new Exception($exception->getMessage());
            }

            // Only a file of this message is in the count of the topic: an upload which waited for its message (mesid 0) is not.
            $counted = (int) $attachment->mesid === (int) $this->id && $this->id;

            try {
                $attachment->delete();
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }

            if ($counted) {
                $this->getTopic()->attachments--;
            }

            $this->message = preg_replace('/\[attachment\=' . $attachment->id . '\].*?\[\/attachment\]/u', '', $this->message);
            // The name is text, not a pattern: a bracket in it (the upload without JavaScript keeps the name as it was) made the
            // expression invalid, and the whole text of the message was saved empty.
            $this->message = preg_replace('/\[attachment\]' . preg_quote((string) $attachment->filename, '/') . '\[\/attachment\]/u', '', $this->message);
        }

        // Remove missing temporary attachments from the message text
        $this->message = trim(preg_replace('/\[attachment\:\d+\].*?\[\/attachment\]/u', '', $this->message));

        // Return true if we changed the message contents
        return $this->message != $message;
    }

    /**
     * @param   int         $tmpid    tmpid
     * @param   string      $postvar  postvar
     * @param   int|null    $catid    catid
     *
     * @return  boolean
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function uploadAttachment(int $tmpid, string $postvar, $catid = null): bool
    {
        $attachment                     = new KunenaAttachment();
        $attachment->userid             = $this->userid;

        // A file which may not be uploaded (an extension which is not allowed, no upload for this user) is a message: the post is
        // kept. The exception went up to the task, which did not catch it, and the post was lost on an error page.
        try {
            $success = $attachment->upload($postvar, $catid);
        } catch (RuntimeException $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'warning');

            return false;
        }

        // A file which the upload refused (its type, its pixels, an image which could not be read or resized) is not added: the
        // message tried to save an attachment without a file, counted it in the topic and wrote an empty tag in the text.
        if (!$success) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED'), 'warning');

            return false;
        }

        $this->_attachments_add[$tmpid] = $attachment;

        return true;
    }

    /**
     * Ask the plugins of the kunena group whether this new post is spam (onKunenaCheckSpam), before it is saved.
     * A listener that fails is logged and never stops the post; the answers given before it are kept.
     *
     * @param   KunenaTopic     $topic       The topic, the new and unsaved topic for a new topic.
     * @param   KunenaCategory  $category    The category.
     * @param   KunenaUser      $user        The poster, a guest user object for a guest.
     * @param   bool            $isNewTopic  True for a new topic, false for a reply.
     * @param   string          $ip          The address of the visitor.
     *
     * @return  KunenaCheckSpamEvent  The event, with the verdict and the reason of the listeners.
     *
     * @since   Kunena 8.0
     */
    public function dispatchSpamCheck(KunenaTopic $topic, KunenaCategory $category, KunenaUser $user, bool $isNewTopic, string $ip): KunenaCheckSpamEvent
    {
        $event = new KunenaCheckSpamEvent(
            'onKunenaCheckSpam',
            ['message' => $this, 'topic' => $topic, 'category' => $category, 'user' => $user, 'isNewTopic' => $isNewTopic, 'ip' => $ip]
        );

        try {
            PluginHelper::importPlugin('kunena');

            Factory::getApplication()->getDispatcher()->dispatch('onKunenaCheckSpam', $event);
        } catch (Throwable $e) {
            Log::add($e->getMessage(), Log::WARNING, 'kunena');
        }

        return $event;
    }
}
