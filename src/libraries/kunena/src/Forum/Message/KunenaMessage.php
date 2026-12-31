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

use Exception;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\Filesystem\File;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Forum\Libraries\Error\KunenaError;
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
use Kunena\Forum\Libraries\Forum\Topic\User\Read\KunenaTopicUserReadHelper;
use Kunena\Forum\Libraries\Html\KunenaGuestMedia;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaGuestName;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use StdClass;
use UnexpectedValueException;

/**
 * Class \Kunena\Forum\Libraries\Forum\Message\Message
 *
 * @property int     $parent
 * @property int     $thread
 * @property int     $catid
 * @property string  $name
 * @property int     $userid
 * @property string  $email
 * @property string  $subject
 * @property int     $time
 * @property string  $ip
 * @property int     $topic_emoticon
 * @property int     $locked
 * @property int     $hold
 * @property int     $ordering
 * @property int     $hits
 * @property int     $moved
 * @property int     $deleted_time
 * @property int     $modified_by
 * @property string  $modified_time
 * @property string  $modified_reason
 * @property string  $message
 * @since   Kunena 6.0
 */
class KunenaMessage extends KunenaDatabaseObject
{
    /**
     * The most bytes of the text of a message. In bytes, not in characters: the lists, the pages of a topic and the API load the
     * whole texts of many messages, and the memory of PHP is what they run out of.
     *
     * @since   Kunena 7.1.4
     */
    public const MAX_LENGTH = 65535;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static $actions = [
        'none'                   => [],
        'read'                   => ['Read'],
        'reply'                  => ['Read', 'NotHold', 'GuestWrite'],
        'edit'                   => ['Read', 'Own', 'EditTime'],
        'move'                   => ['Read'],
        'approve'                => ['Read'],
        'delete'                 => ['Read', 'Own', 'Delete'],
        'thankyou'               => ['Read', 'Thankyou'],
        'unthankyou'             => ['Read'],
        'undelete'               => ['Read'],
        'permdelete'             => ['Read', 'Permdelete'],
        'attachment.read'        => ['Read'],
        'attachment.createimage' => ['Read', 'AttachmentsImage'],
        'attachment.createfile'  => ['Read', 'AttachmentsFile'],
        'attachment.delete'      => [],
        'attachment.private'      => [],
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
    public $thankyou = [];

    public $replynum;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $typeAlias;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $parent;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $thread;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public $catid;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $name;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public $userid;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $email;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $subject;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $time;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $ip;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $topic_emoticon;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $locked;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public $hold;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $ordering;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $hits;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $moved;

    /**
     * @var     integer
     * @since   Kunena 7.0
     */
    public $deleted_time;

    /**
     * @var     integer
     * @since   Kunena 6.4
     */
    public $modified_by;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $modified_time;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $modified_reason;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $params;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $message;

    /**
     * @var     string
     * @since   Kunena 6.4
     */
    public $pm;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected $_table = 'KunenaMessages';

    /**
     * @var     DatabaseDriver|null
     * @since   Kunena 6.0
     */
    protected $_db = null;

    /**
     * @var     KunenaConfig|null
     * @since   Kunena 7.1
     */
    protected $_config = null;

    /**
     * @var     KunenaAttachment[]
     * @since   Kunena 6.0
     */
    protected $_attachments_add = [];

    /**
     * @var     KunenaAttachment[]
     * @since   Kunena 6.0
     */
    protected $_attachments_del = [];

    /**
     * @var     null
     * @since   Kunena 6.0
     */
    protected $_topic = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected $_hold = 1;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    protected $_thread = 0;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected $_authcache = [];

    /**
     * @var boolean
     * @since Kunena 5.2
     */
    protected $_approved = false;

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected $_authtcache = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected $_authfcache = [];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected $urlNotification;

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
        $this->_db = Factory::getContainer()->get('DatabaseDriver');
        $this->_config = KunenaFactory::getConfig();

        parent::__construct($properties);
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
     * Destruct
     *
     * @since   Kunena 6.0
     */
    public function __destruct()
    {
        unset($this->_db);
        unset($this->_topic);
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
     * @return \Kunena\Forum\Libraries\Forum\Topic\KunenaTopic|null
     *
     * @since   Kunena 6.0
     * @throws \Exception
     */
    public function getTopic(): ?KunenaTopic
    {
        if (!$this->_topic) {
            $this->_topic = KunenaTopicHelper::get($this->thread);
        }

        return $this->_topic;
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
     * @param   null|KunenaCategory  $category  Fake category if needed. Used for aliases.
     *
     * @return  Uri
     *
     * @throws  null
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUri($category = null)
    {
        return $this->getTopic()->getUri($category, $this);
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
        if (KunenaConfig::getInstance()->allowChangeSubject && (int) $message->userid > 0 && $topic->first_post_userid == $message->userid || KunenaUserHelper::getMyself()->isModerator()) {
            if (isset($fields['subject'])) {
                $topic->subject = $fields['subject'];
            }
        }

        if ($topic->hold) {
            // If topic was unapproved or deleted, use the same state for the new message
            $message->hold = $topic->hold;
        } else {
            // Otherwise message is either unapproved or published depending if the category is moderated or not
            $message->hold = $category->review ? (int) !$category->isAuthorised('moderate', $user) : 0;
        }

        // "Hide Replies For Guests": the quote gave a guest the text which the topic hides.
        $hidden = !KunenaUserHelper::getMyself()->exists() && KunenaConfig::getInstance()->teaser && $this->id != $topic->first_post_id;

        if ($fields['quote'] === true && !$hidden) {
            $userfromparent     = KunenaUserHelper::get($useridfromparent);
            $userfromparentname = $userfromparent->getName();

            if (empty($userfromparent->getName())) {
                $userfromparentname = 'anonymous';
            }

            // The text which the page hides from the one who replies: the tags in any case, a block in a block, [hide] for a guest.
            $text             = KunenaParser::removeBlocks((string) $this->message, KunenaUserHelper::getMyself()->exists() ? ['confidential', 'private'] : ['confidential', 'private', 'hide']);
            $text             = KunenaUserHelper::getMyself()->exists() ? $text : KunenaGuestMedia::remove($text);
            $message->message = "[quote=\"{$userfromparentname} post={$this->id} userid={$useridfromparent}\"]" . $text . "[/quote]";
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
        // No need to go further if mail settings are not configured        
        $joomlaConfig = Factory::getApplication()->getConfig();
        
        if (!$joomlaConfig->get('mailonline')) {
            return false;
        }
        
        if (!$this->_config->sendEmails) {
            return false;
        }
        
        $this->_approved = $approved;
        
        // Gather data to be able to the handle to send the notification
        list($emailToList, $once, $sentusers) = $this->gatherNotificationData();        
        
        if (!$url) {
            $url = KunenaRoute::siteHost() . $this->getPermaUrl();
        }
        
        $topic = $this->getTopic();
        
        $subject     = $this->subject ? $this->subject : $topic->subject;

        if ($type) {
            // Send the notification now
            return $this->sendNotificationNow($emailToList, $subject, $url, $once, $sentusers);
        } else {
            // Store the notification in queue
            $columns = array('subject', 'messageId', 'url', 'emailListJson', 'categoryName', 'once', 'sentusers');
            
            $values = array($this->_db->quote($subject), $this->id, $this->_db->quote($url), $this->_db->quote(json_encode($emailToList)), $this->_db->quote($this->getCategory()->name), (int) $once, $this->_db->quote(json_encode($sentusers)));
            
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
        }
        
        return true;
    }
    
    /**
     * May the user still get the e-mail about this message? He was on the list when the message was posted.
     *
     * @param   KunenaUser  $user       The user of the list
     * @param   bool        $moderates  He is on the list as a moderator or an administrator
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 7.1.3
     */
    protected function mayGetNotification(KunenaUser $user, bool $moderates): bool
    {
        // An account without a profile of the forum (who never opened it) does not "exist" for Kunena, but it has a name.
        $hasProfile = $user->exists();

        if ((!$hasProfile && (string) $user->username === '') || $user->blocked) {
            return false;
        }

        $hold = max((int) $this->hold, (int) $this->getTopic()->hold);

        // Without a profile nobody is a moderator for Kunena: a message which waits for approval is refused to him here.
        if (($hasProfile || !$hold) && KunenaAccess::getInstance()->hasAccessType((string) $this->getCategory()->accesstype)) {
            return $this->isAuthorised('read', $user);
        }

        // Nobody knows the rights of this category here (the integration of another component, which the console does not load): the
        // list, made when the message was posted, counts. Only a deleted message is not sent, and a message which waits for approval
        // goes to the moderators only.
        if ($hold > 1) {
            return false;
        }

        return !$hold || ($hasProfile ? $user->isModerator($this->getCategory()) : $moderates);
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
            return false;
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
                    
                    // FIXME: category subscription can override topic
                    $once = $this->_config->topicSubscriptions == 'first';
            }
        }
        
        // Get all subscribers, moderators and admins who should get the email.
        $emailToList = KunenaAccess::getInstance()->getSubscribers(
            $this->catid,
            $this->thread,
            $mailsubs,
            $mailmods,
            $mailadmins,
            KunenaUserHelper::getMyself()->userid
        );
        
        $sentusers = [];
        
        if ($emailToList) {
            // Make a list from all receivers; split the receivers into two distinct groups.            
            $receivers = [0 => [], 1 => []];
            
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
                        $receivers[$emailTo->subscription][] = $emailTo->email;
                        $sentusers[]                         = $emailTo->id;
                    }
            }
        }
        
        return array($emailToList, $once, $sentusers);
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

        foreach ($emailToList as $recipientIndex => $emailTo) {
            if (!$emailTo->email || !MailHelper::isEmailAddress($emailTo->email)) {
                continue;
            }
            
            if (
                $this->_config->emailVisibleAddress == $emailTo->email &&
                !(
                    \count($emailToList) == 1 &&
                    ($emailTo->moderator || $emailTo->subscription)
                    )
                ) {
                    continue;
                }

                // The queue is sent later than the message was posted: a message which was deleted or moved to a category which the
                // user may not read in the meantime is not for him any more (the e-mail gives its text). Nor for an account which was
                // deleted or blocked since: the lists of the queue leave out the blocked accounts the same way.
                if (!empty($emailTo->id) && !$this->mayGetNotification(KunenaUserHelper::get((int) $emailTo->id), !empty($emailTo->moderator) || !empty($emailTo->admin))) {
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
                
                $siteLanguageLoaded = KunenaFactory::loadLanguageMail(
                    'com_kunena',
                    'site',
                    $recipientLanguage
                    );
                
                $librariesLanguageLoaded = KunenaFactory::loadLanguageMail(
                    'com_kunena.libraries',
                    'admin',
                    $recipientLanguage
                    );    
     
                try {
                    $mailSubject = MailHelper::cleanSubject($subject . " (" . $this->getCategory()->name . ")");
                    
                    $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                    $mail->setSubject($mailSubject);
                    $mail->setSender([$this->_config->email, $mailnamesender]);

                    $this->attachEmailBody($mail, $subscriptionType, $mailSubject, $url, $once);

                    if (!KunenaEmail::send($mail, [$emailTo->email])) {
                        $success = false;
                    } elseif ($onRecipientSent !== null) {
                        $onRecipientSent($recipientIndex);
                    }
                } catch (Exception $e) {
                    throw new Exception($e->getMessage());
                } finally {
                    // Restore original language regardless of success or failure.
                    if ($languageChanged) {
                        $lang->load('com_kunena', JPATH_SITE, $currentLanguage, true);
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
     * Send email notifications from the message.
     *
     * @param   null|string  $url       url
     * @param   boolean      $approved  false
     *
     * @return  boolean|false
     *
     * @throws  null
     * @throws  Exception
     * @since   Kunena 6.0
     * 
     * @deprecated Kunena 7.1
     */
    public function sendNotification($url = null, $approved = false)
    {
        if (!$this->_config->sendEmails) {
            return false;
        }

        if ($this->hold > 1) {
            return false;
        } elseif ($this->hold == 1) {
            $mailsubs   = 0;
            $mailmods   = $this->_config->mailModerators >= 0;
            $mailadmins = $this->_config->mailAdministrators >= 0;
        } else {
            $mailsubs   = (bool) $this->_config->allowSubscriptions;
            $mailmods   = $this->_config->mailModerators >= 1;
            $mailadmins = $this->_config->mailAdministrators >= 1;
        }

        $this->_approved = $approved;

        $once = false;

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

                // FIXME: category subscription can override topic
                    $once = $this->_config->topicSubscriptions == 'first';
            }
        }

        if (!$url) {
            $url = KunenaRoute::siteHost() . $this->getPermaUrl();
        }

        // Get all subscribers, moderators and admins who should get the email.
        $emailToList = KunenaAccess::getInstance()->getSubscribers(
            $this->catid,
            $this->thread,
            $mailsubs,
            $mailmods,
            $mailadmins,
            KunenaUserHelper::getMyself()->userid
        );

        if ($emailToList) {
            if (!$this->_config->email) {
                KunenaError::warning(Text::_('COM_KUNENA_EMAIL_DISABLED'));
                
                return false;
            } elseif (!MailHelper::isEmailAddress($this->_config->email)) {
                KunenaError::warning(Text::_('COM_KUNENA_EMAIL_INVALID'));
                
                return false;
            }
            
            $topic = $this->getTopic();

            // Make a list from all receivers; split the receivers into two distinct groups.
            $sentusers = [];
            $receivers = [0 => [], 1 => []];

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
                    $receivers[$emailTo->subscription][] = $emailTo->email;
                    $sentusers[]                         = $emailTo->id;
                }
            }
            
            $mailnamesender = !empty($this->_config->emailSenderName) ? MailHelper::cleanAddress($this->_config->emailSenderName) : MailHelper::cleanAddress($this->_config->boardTitle);
            
            // Send one email per recipient, in their own language.
            foreach ($emailToList as $emailTo) {
                if (!$emailTo->email || !MailHelper::isEmailAddress($emailTo->email)) {
                    continue;
                }
                
                if (
                    $this->_config->emailVisibleAddress == $emailTo->email &&
                    !(
                        \count($emailToList) == 1 &&
                        ($emailTo->moderator || $emailTo->subscription)
                        )
                    ) {
                        continue;
                    }
                    
                    // Determine subscription type (1 = subscriber, 0 = moderator/admin).
                    $subscriptionType = $emailTo->subscription ? 1 : 0;  
                    
                    try {
                        $mailSubject = MailHelper::cleanSubject($topic->subject . " (" . $this->getCategory()->name . ")");
                        
                        $mail = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                        $mail->setSubject($mailSubject);
                        $mail->setSender([$this->_config->email, $mailnamesender]);
                        
                        $this->attachEmailBody($mail, $subscriptionType, $mailSubject, $url, $once);
                        KunenaEmail::send($mail, [$emailTo->email]);
                    } catch (Exception $e) {
                        throw new Exception($e->getMessage());
                    } 
            }

            // Update subscriptions.
            if ($once && $sentusers) {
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
                    KunenaError::displayDatabaseError($e);
                }
            }
        }

        return true;
    }

    /**
     *  Get permament topic URL without domain.
     *
     * If you want to add domain (for email etc), you can prepend the output with this:
     * Uri::getInstance()->toString(array('scheme', 'host', 'port'))
     *
     * @param   null|KunenaCategory  $category  Fake category if needed. Used for aliases.
     * @param   bool                 $xhtml     xhtml
     *
     * @return  string
     *
     * @throws  null
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getPermaUrl($category = null, $xhtml = true): string
    {
        $uri = $this->getPermaUri($category);

        return KunenaRoute::_($uri, $xhtml);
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
     * @param   int  $value  value
     *
     * @return  boolean
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena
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
     * Method to save the \Kunena\Forum\Libraries\Forum\Message\Message object to the database.
     *
     * @return bool
     *
     * @throws \Exception
     * @since   Kunena 6.0
     */
    public function save(): bool
    {
        $user = KunenaUserHelper::getMyself();

        if ($user->userid == 0 && $this->userid) {
            $user = KunenaUserHelper::get($this->userid);
        }

        if ($user->userid == 0 && !$this->_config->pubWrite) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN'), 401);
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

        // Create message
        try {
            // One new message of the poster at a time, else messages which are sent together all pass the checks. The one who posts, not the
            // user of the message: an anonymous message has none.
            $saved = $isNew ? KunenaMessageLock::run(
                $this->_db,
                (string) ((int) $user->userid ?: KunenaUserHelper::getUserIp()),
                fn () => parent::save(),
                Text::sprintf('COM_KUNENA_LIB_MESSAGE_ERROR_FLOOD', max(KunenaMessageLock::WAIT, (int) $this->_config->floodProtection))
            ) : parent::save();
        } catch (Exception $e) {
            // Do not delete a topic whose message was already stored (e.g. an after-save error).
            if ($newTopic && !$this->exists()) {
                $topic->delete();
            }

            throw $e;
        }

        if (!$saved) {
            // If we created a new topic, remember to delete it too.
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

        return true;
    }

    /**
     * @return  boolean
     *
     * @throws  null
     * @since   Kunena 6.0
     */
    protected function updateAttachments(): bool
    {
        // Save new attachments and update message text
        $message = $this->message;
        $app     = Factory::getApplication();

        foreach ($this->_attachments_add as $tmpid => $attachment) {
            if ($attachment->exists() && $attachment->mesid) {
                try {
                    $attachment->save();
                } catch (Exception $e) {
                    $app->enqueueMessage($e->getMessage(), 'error');
                }
            }

            // An attachment which is new to this message needs the right to attach a file (or an image) in the category.
            // The result of the check was thrown away before, so everybody could attach everything.
            $newToMessage = $attachment->mesid != $this->id;

            if ($newToMessage) {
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

            $attachment->mesid = $this->id;

            try {
                $attachment->save();
            } catch (Exception $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
            }

            // Update attachments count and fix attachment name inside message
            $this->getTopic()->attachments++;
            $this->message = preg_replace('/\[attachment\:' . $tmpid . '\].*?\[\/attachment\]/u', "[attachment={$attachment->id}]{$attachment->filename}[/attachment]", $this->message);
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

            try {
                $attachment->delete();
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }

            $this->getTopic()->attachments--;

            $this->message = preg_replace('/\[attachment\=' . $attachment->id . '\].*?\[\/attachment\]/u', '', $this->message);
            $this->message = preg_replace('/\[attachment\]' . $attachment->filename . '\[\/attachment\]/u', '', $this->message);
        }

        // Remove missing temporary attachments from the message text
        $this->message = trim(preg_replace('/\[attachment\:\d+\].*?\[\/attachment\]/u', '', $this->message));

        // Return true if we changed the message contents
        return $this->message != $message;
    }

    /**
     * Method to delete the \Kunena\Forum\Libraries\Forum\Message\Message object from the database.
     *
     * @return  boolean  True on success
     *
     * @throws  null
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

        $attachments = $this->getAttachments();

        foreach ($attachments as $attachment) {
            $file = JPATH_SITE . '/media/kunena/attachments/' . $attachment->userid . '/' . $attachment->filename;
            File::delete($file);

            try {
                $attachment->delete();
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }
        }

        // Delete thank yous
        $queries[] = "DELETE FROM #__kunena_thankyou WHERE postid={$this->_db->quote($this->id)}";
        KunenaMessageThankyouHelper::forgetRewards('id', [$this->id]);

        // Delete message
        $queries[] = "DELETE FROM #__kunena_messages_text WHERE mesid={$this->_db->quote($this->id)}";

        // Cascade changes into other tables
        $this->update();

        foreach ($queries as $query) {
            $this->_db->setQuery($query);
            $this->_db->execute();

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
     * @param   bool|array  $ids     ids
     * @param   string      $action  action
     *
     * @return  KunenaAttachment[]
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena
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
        }  else {
            try {
                $topic->update($this, $postDelta);
            } catch (Exception $e) {
                throw new Exception($e->getMessage());
            }
        }
        

        // Activity integration
        // FIXME : load the plugin finder produce a fatal error
        // Joomla\CMS\Plugin\PluginHelper::importPlugin('finder');
        $activity = KunenaFactory::getActivityIntegration();

        if ($postDelta < 0) {
            $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
            $dispatcher->dispatch('onDeleteKunenaPost', new KunenaDeleteEvent('onDeleteKunenaPost', [
                'context' => 'com_kunena.message',
                'subject' => $this,
                'pks'     => [$this->id],
            ]));
            $activity->onAfterDelete($this);
        } elseif ($postDelta > 0) {
            $topic->markRead();

            if ($this->parent == 0) {
                $activity->onAfterPost($this);
            } else {
                $activity->onAfterReply($this);
            }
        }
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
     * @param   mixed  $user  user
     *
     * @return  \Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getUserTopic($user = null)
    {
        return $this->getTopic()->getUserTopic($user);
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
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getTime(): KunenaDate
    {
        return new KunenaDate($this->time);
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
     * @return  KunenaDate
     *
     * @since   Kunena 6.0
     */
    public function getModifiedTime(): KunenaDate
    {
        return new KunenaDate($this->modified_time);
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
     * @param   array  $fields  fields
     * @param   mixed  $user    user
     *
     * @return  void
     *
     * @throws  null
     * @since   Kunena 6.0
     */
    public function edit($fields = [], $user = null): void
    {
        $user = KunenaUserHelper::get($user);

        $this->bind($fields, ['name', 'email', 'subject', 'message', 'modified_reason'], true);

        // Update rest of the information
        $category            = $this->getCategory();
        $this->hold          = $category->review && !$category->isAuthorised('moderate', $user) ? 1 : $this->hold;
        $this->modified_by   = $user->userid;
        $this->modified_time = Factory::getDate()->toUnix();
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

        // The name too (check() gives the post the anonymous name): it was only replaced when it was exactly the name of an account, not
        // when it was cut, had a character which is escaped, or was a former name.
        if ($this->userid) {
            $this->name = '';
        }

        // Remove userid, email and ip address
        $this->userid = 0;
        $this->ip     = '';
        $this->email  = null;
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
        $success                        = $attachment->upload($postvar, $catid);
        $this->_attachments_add[$tmpid] = $attachment;

        return $success;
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
     * @throws  null
     * @since   Kunena 4.0
     */
    public function addAttachments(array $ids): void
    {
        $me = KunenaUserHelper::getMyself();

        // Every guest has the user id 0, so the uploads of a guest are known by the session.
        $guestUploads = $me->exists() ? [] : (array) Factory::getApplication()->getUserState('com_kunena.guest_uploads', []);

        // 'none' skips the authorisation of the attachments, so the ids from the request are checked here: an attachment
        // may be added when it already belongs to this message, or when it is the user's own (or the user is a moderator).
        // Without this, the pending upload of somebody else could be taken over by guessing its id.
        foreach ($this->getAttachments($ids, 'none') as $id => $attachment) {
            $ofThisMessage = $this->id && $attachment->mesid == $this->id;
            $mayAdd        = $me->exists()
                ? $attachment->userid == $me->userid || $me->isModerator($this->getCategory())
                : !$attachment->mesid && \in_array((int) $attachment->id, $guestUploads, true);

            if ($ofThisMessage || $mayAdd) {
                $this->_attachments_add[$id] = $attachment;
            }
        }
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

        $attachs           = new StdClass();
        $attachs->inline   = 0;
        $attachs->image    = 0;
        $attachs->file     = 0;
        $attachs->totalNonProtected    = 0;
        $attachs->readable = 0;
        $attachs->totalProtected = 0;
        $attachs->totalPrivate = 0;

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
     * Is this the login name or the name of an account of the site (a guest must not sign with it)?
     *
     * @param   string  $name  The name, cleaned.
     *
     * @return  boolean
     *
     * @since   Kunena 7.1
     */
    protected function isAccountName(string $name): bool
    {
        if (UserHelper::getUserId($name)) {
            return true;
        }

        // The database compares without regard to case and accents; the name is what the forum prints for a member.
        $query = $this->_db->getQuery(true)
            ->select($this->_db->quoteName('id'))
            ->from($this->_db->quoteName('#__users'))
            ->where($this->_db->quoteName('name') . ' = :name OR ' . $this->_db->quoteName('username') . ' = :username')
            ->bind(':name', $name)
            ->bind(':username', $name);
        $this->_db->setQuery($query, 0, 1);

        return (bool) $this->_db->loadResult();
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
     * @since   Kunena 7.1.4
     */
    public static function checkLength(string $text, int $saved = 0): void
    {
        $length = \strlen(trim($text));

        if ($length > max(self::MAX_LENGTH, $saved)) {
            throw new UnexpectedValueException(Text::sprintf('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_TOO_LONG', $length, self::MAX_LENGTH), 400);
        }
    }

    /**
     * @return  boolean
     *
     * @throws  Exception
     * @throws  null
     * @since   Kunena 6.0
     */
    public function check(): bool
    {
        $author = KunenaUserHelper::get($this->userid);

        // Check username
        if (!$this->userid) {
            // Unregistered or anonymous users: Do not allow the login name or the name of an account (as it is shown), whatever the
            // case, the spacing or the invisible characters are. The anonymous name is used instead.
            $this->name = KunenaGuestName::resolve(
                (string) $this->name,
                fn (string $name): bool => $this->isAccountName($name),
                Text::_('COM_KUNENA_USERNAME_ANONYMOUS')
            );
        } else {
            $this->name = $author->getName();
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

        // When the message is set to be deleted, set the deleted time to the deleted time
        if ($this->hold === 2) {
            $this->deleted_time = Factory::getDate()->toUnix();
        } else {
            $this->deleted_time = 0;
        }

        // Flood protection

        if ($this->_config->floodProtection && !$this->getCategory()->isAuthorised('moderate') && !$this->exists()) {
            $query = $this->_db->createQuery();
            $query->select('MAX(time)')
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($this->_db->quoteName('ip') . ' = ' . $this->_db->quote($this->ip));
            $this->_db->setQuery($query);

            try {
                $lastPostTime = $this->_db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            if ($lastPostTime + $this->_config->floodProtection > Factory::getDate()->toUnix()) {
                throw new Exception(Text::sprintf('COM_KUNENA_LIB_MESSAGE_ERROR_FLOOD', (int) $this->_config->floodProtection));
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
            $this->_db->setQuery($query);

            try {
                $id = $this->_db->loadResult();
            } catch (ExecutionFailureException $e) {
                KunenaError::displayDatabaseError($e);

                return false;
            }

            if ($id) {
                throw new Exception(Text::_('COM_KUNENA_POST_DUPLICATE_IGNORED'));
            }
        }

        return true;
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
     * @param   Mail    $mail          mail
     * @param   int     $subscription  subscription
     * @param   string  $subject       subject
     * @param   string  $url           url
     * @param   bool    $once          once
     *
     * @return  void
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function attachEmailBody(Mail $mail, int $subscription, string $subject, string $url, bool $once): void
    {
        $layout = KunenaLayout::factory('Email/Subscription')->debug(false)
            ->set('mail', $mail)
            ->set('message', $this)
            ->set('messageUrl', $url)
            ->set('once', $once);

        $msg = '';

        try {
            $msg = trim($layout->render($subscription ? 'default' : 'moderator'));
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }

        $mail->setBody($msg);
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

        // Check that topic owned by the user or user is a moderator
        // TODO: check #__kunena_user_topics
        if ($this->userid != $user->userid && !$user->isModerator($this->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_EDIT_NOT_ALLOWED'), 403);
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
    protected function authoriseThankyou(KunenaUser $user)
    {
        // Check that message is not your own
        if (!$this->_config->showThankYou) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_DISABLED'), 403);
        }

        if (!$user->userid) {
            // TODO: better error message
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_DISABLED'), 401);
        }

        if (!$this->userid || $this->userid == $user->userid) {
            // TODO: better error message
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_THANKYOU_DISABLED'), 403);
        }

        return;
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
            // Check whether edit is in time
            $modtime = $this->modified_time ? $this->modified_time : $this->time;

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

        if ($user->isModerator($this->getTopic()->getCategory()) && !$this->_config->moderatorPermDelete || !$user->isModerator($this->getTopic()->getCategory())) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_POST_ERROR_DELETE_REPLY_AFTER'), 403);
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
     * Get the table relevant properties. Override for your specific Object
     * 
     * @return array    Assocative array with the propertie values of table
     * 
     * @since   Kunena 6.4
     */
    protected function getTableProperties(): array
    {
        $properties = [
            'id'              => $this->id,
            'parent'          => $this->parent,
            'thread'          => $this->thread,
            'catid'           => $this->catid,
            'name'            => $this->name,
            'userid'          => $this->userid,
            'email'           => $this->email,
            'subject'         => $this->subject,
            'time'            => $this->time,
            'ip'              => $this->ip,
            'topic_emoticon'  => $this->topic_emoticon,
            'locked'          => $this->locked,
            'hold'            => $this->hold,
            'ordering'        => $this->ordering,
            'hits'            => $this->hits,
            'moved'           => $this->moved,
            'deleted_time'    => $this->deleted_time,
            'modified_by'     => $this->modified_by,
            'modified_time'   => $this->modified_time,
            'modified_reason' => $this->modified_reason,
            'message'         => $this->message
        ];

        return $properties;
    }
}
