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
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Event\KunenaCheckSpamEvent;
use Kunena\Forum\Libraries\Event\KunenaDeleteEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Category\User\KunenaCategoryUserHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\Message\MessageAttachmentsTrait;
use Kunena\Forum\Libraries\Forum\Message\Message\MessageAuthoriseTrait;
use Kunena\Forum\Libraries\Forum\Message\Message\MessageNotificationTrait;
use Kunena\Forum\Libraries\Forum\Message\Thankyou\KunenaMessageThankyouHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUser;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\Read\KunenaTopicUserReadHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\KunenaPrivate\KunenaPrivateMessage;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaGuestName;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserName;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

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
    use MessageAttachmentsTrait;
    use MessageAuthoriseTrait;
    use MessageNotificationTrait;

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
    public $id;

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
    protected $_topic;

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
     * @var     boolean  Not refused by the flood limit (skipFloodCheck()).
     * @since   Kunena 8.0
     */
    protected bool $_noFloodCheck = false;

    /**
     * @var     integer  The message which has this text already, when the check refused this one (duplicateOf()).
     * @since   Kunena 8.0
     */
    protected int $_duplicateOf = 0;

    /**
     * @var     boolean  Its author is not there when it is published (publishWithoutAuthor()).
     * @since   Kunena 8.0
     */
    protected bool $_authorAbsent = false;

    /**
     * The subject and the text before an edit (edit()), kept in the edit history when the edit is saved; null when there is none.
     *
     * @since  Kunena 8.0
     */
    protected ?array $_previousVersion = null;

    /**
     * The author of a message which was made anonymous (makeAnonymous()), whose name the edit history loses when it is saved.
     *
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
     * @since   Kunena 6.0
     */
    public function __destruct()
    {
        unset($this->_db, $this->_topic);
    }

    /**
     * The message is not refused by the flood limit: a message which the forum writes for a user (the report of a post), not one
     * which he writes. The report which came a few seconds after a post of the reporter was refused.
     *
     * @since   Kunena 8.0
     */
    public function skipFloodCheck(): void
    {
        $this->_noFloodCheck = true;
    }

    /**
     * The message is published without its author (a scheduled reply): he has not seen the topic, which stays unread for him when there
     * are other new replies.
     *
     * @since   Kunena 8.0
     */
    public function publishWithoutAuthor(): void
    {
        $this->_authorAbsent = true;
    }

    /**
     * The topic waits for approval with its first message, and this is a later message of it: the approval (or the restore) of this one
     * alone published the topic, with a title which nobody approved and without its first message.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function waitsForFirstMessage(): bool
    {
        $topic = $this->getTopic();

        return (int) $topic->hold === KunenaForum::UNAPPROVED && (int) $topic->first_post_id !== (int) $this->id
            && (int) $topic->first_post_time <= (int) $this->time;
    }

    /**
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

            // The post of a guest keeps its name when somebody (often he himself) registers it later: a moderator who approved, edited, deleted
            // or restored the post made him "Anonymous" for good. Not the post of a member which is made anonymous now.
            $kept = $this->_exists && isset($this->_row['name'], $this->_row['userid']) && !(int) $this->_row['userid'] && $this->name === $this->_row['name'];

            if (empty($this->name) || ($nicktaken && !$kept)) {
                $this->name = Text::_('COM_KUNENA_USERNAME_ANONYMOUS');
            }
        } else {
            // The name as it is, not escaped for HTML: it is text of the database, escaped where it is shown. It was stored escaped
            // ("Tom &amp; Jerry"), and shown escaped again where the stored name is used (the post of a deleted user, the API, a feed).
            // A user who is deleted has no name any more: the one of the message stays (a moderator who approved, deleted or restored the
            // post took it away for good).
            $this->name = $author->getName((string) $this->name, false);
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

        // Do not allow no posting date or dates from the future. The clock itself: Joomla keeps the time of its first question for the whole process,
        // and on the command line the tasks before it (the e-mails) took minutes. A scheduled reply went above the replies of those minutes.
        $now = time();

        if (!$this->time || $this->time > $now) {
            $this->time = $now;
        }

        // Do not allow identical posting times inside topic (simplifies logic)
        $topic = $this->getTopic();

        // A scheduled reply exists already: two of them which one run of the task publishes had the same time, and were in the order in which they
        // were written, not the planned one.
        if ((!$this->exists() || $this->_authorAbsent) && $topic->exists() && $this->time <= $topic->last_post_time) {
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

        if (!$this->_noFloodCheck && $this->_config->floodProtection && !$this->getCategory()->isAuthorised('moderate') && !$this->exists() && ($floodUser || (string) $this->ip !== '')) {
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
            // Ignore identical messages (posted within 5 minutes), not one which was deleted since: a user who deletes his reply in the wrong topic could
            // not post it in the right one.
            $duplicatetimewindow = Factory::getDate()->toUnix() - 5 * 60;
            $query               = $this->_db->createQuery();
            $query->select('m.id')
                ->from($this->_db->quoteName('#__kunena_messages', 'm'))
                ->innerJoin($this->_db->quoteName('#__kunena_messages_text', 't') . ' ON m.id = t.mesid')
                ->where($this->_db->quoteName('m.userid') . ' = ' . $this->_db->quote($this->userid))
                ->andWhere($this->_db->quoteName('m.ip') . ' = ' . $this->_db->quote($this->ip))
                // The same bytes: for the collation of the column all the emoji are the same letter, and "schon" is "schön". A second post which
                // was only another emoji was refused.
                ->andWhere('CAST(' . $this->_db->quoteName('t.message') . ' AS BINARY) = CAST(' . $this->_db->quote($this->message) . ' AS BINARY)')
                ->andWhere($this->_db->quoteName('m.hold') . ' < ' . KunenaForum::DELETED)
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
                $this->_duplicateOf = (int) $id;

                throw new Exception(Text::_('COM_KUNENA_POST_DUPLICATE_IGNORED'), 409);
            }
        }

        return true;
    }

    /**
     * The message for which this new one was refused, as it has the same text (0: it was not refused for that).
     *
     * @since   Kunena 8.0
     */
    public function duplicateOf(): int
    {
        return $this->_duplicateOf;
    }

    /**
     * Refuses a text which is longer than a message may be. A message which was longer before there was a maximum can still be
     * saved, when its text does not grow: a moderator approves it or moves it to the trash, and its author makes it shorter.
     *
     * @param   string  $text   The text of the message (BBCode).
     * @param   int     $saved  The number of bytes of the text which the message has already (0: a new message).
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

        // In the trash first, as publish() does: a post which another request deleted meanwhile (a double click on a list of posts) was taken off
        // the topic again, which then had no post left for its count, and was deleted with the posts nobody had chosen.
        $before  = KunenaMessageLock::takeHold($this->_db, '#__kunena_messages', (int) $this->id, (int) $this->_hold, KunenaForum::DELETED);
        $deleted = false;

        try {
            $deleted = parent::delete();
        } finally {
            // Not deleted: the message is as it was.
            if (!$deleted) {
                KunenaMessageLock::takeHold($this->_db, '#__kunena_messages', (int) $this->id, KunenaForum::DELETED, $before);
            }
        }

        if (!$deleted) {
            return false;
        }

        $this->_hold = $before;
        $this->hold  = 1;

        // All the files of the message, whatever the user who deletes may see (the purge task runs as a guest). The attachment removes
        // its own file from its own folder when its row is deleted: the path made here (the folder of the user) missed the files of
        // other folders, and File::delete() threw on a missing file after the message row was gone.
        $attachments = $this->getAttachments(false, 'none');

        foreach ($attachments as $attachment) {
            try {
                $attachment->delete();
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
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
        try {
            $this->update();
        } finally {
            // Also when the topic could not be updated: the message is gone, and its text and its private text stayed for good.
            foreach ($queries as $query) {
                $this->_db->setQuery($query);

                try {
                    $this->_db->execute();
                } catch (ExecutionFailureException $e) {
                    KunenaError::displayDatabaseError($e);
                }
            }
        }

        KunenaMessageThankyouHelper::recount();

        return true;
    }

    /**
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
        return match ($field) {
            'id'      => \intval($this->id),
            'subject' => KunenaParser::parseText($this->subject),
            'message' => $html ? KunenaParser::parseBBCode($this->message, $this, 0, $context) : KunenaParser::stripBBCode($this->message, 0, $html),
            default   => '',
        };
    }

    /**
     * Whether an earlier version of the message had this subject. Without an edit history nobody knows: yes.
     *
     * @param   string  $subject  The subject.
     *
     * @since   Kunena 8.0
     */
    private function hadSubject(string $subject): bool
    {
        if ((int) ($this->_config->editHistory ?? KunenaMessageHistory::MODERATORS) === KunenaMessageHistory::OFF) {
            return true;
        }

        return \in_array($subject, array_map(static fn (object $version): string => (string) $version->subject, KunenaMessageHistory::getVersions((int) $this->id)), true);
    }

    /**
     * @param   array  $fields  fields
     * @param   mixed  $user    user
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
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getAuthor(): KunenaUser
    {
        return KunenaUserHelper::getAuthor($this->userid, $this->name);
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getCategory(): KunenaCategory
    {
        return KunenaCategoryHelper::get($this->catid);
    }

    /**
     * Returns \Kunena\Forum\Libraries\Forum\Message\Message object.
     *
     * @param   int   $identifier  The message to load - Can be only an integer.
     * @param   bool  $reload      reload
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getInstance($identifier = null, $reload = false): self
    {
        return KunenaMessageHelper::get($identifier, $reload);
    }

    /**
     * @since   Kunena 6.0
     */
    public function getModifiedTime(): KunenaDate
    {
        return new KunenaDate($this->modified_time);
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getModifier(): KunenaUser
    {
        return KunenaUserHelper::get($this->modified_by);
    }

    /**
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getParent(): self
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
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getPermaUrl($category = null, $xhtml = true): string
    {
        $uri = $this->getPermaUri($category);

        return KunenaRoute::_($uri, $xhtml);
    }

    /**
     * The address of the message, with the host, for an e-mail which is made outside of a request of its readers: by the scheduler in the
     * page of any visitor, in the backend or on the command line.
     *
     * A category of one language opens only in that language. The link had the language of the page which sent the e-mail, or none,
     * and led the subscribers of a French category to an error page.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function getMailUrl(): string
    {
        $language = $this->getLanguageQuery();

        if (!Factory::getApplication()->isClient('site')) {
            return Uri::root() . $this->getPermaUri()->toString() . $language;
        }

        return KunenaRoute::siteHost() . ($language === '' ? $this->getPermaUrl(null, false) : Uri::root(true) . '/' . $this->getPermaUri()->toString() . $language);
    }

    /**
     * The language for the address of a message in a category of one language, on a multilingual site.
     *
     * @return  string  Like "&lang=fr". Empty: the message opens in every language.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function getLanguageQuery(): string
    {
        $language = (string) $this->getCategory()->language;

        if (\in_array($language, ['', KunenaMultilanguage::ALL], true) || !Multilanguage::isEnabled()) {
            return '';
        }

        // The short code ("fr"): the language filter knows the languages of an address by it.
        $sef = (string) (LanguageHelper::getLanguages('lang_code')[$language]->sef ?? '');

        return $sef !== '' ? '&lang=' . rawurlencode($sef) : '';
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
    }

    /**
     * @since   Kunena 6.0
     */
    public function getTime(): KunenaDate
    {
        return new KunenaDate($this->time);
    }

    /**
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
            // Special case to ignore authorisation. ('none' asks for no right: the posts of the trash and of a user were not found.)
            if ($action !== 'read' && $action !== 'none') {
                return false;
            }
        }

        return !$this->tryAuthorise($action, $user, false);
    }

    /**
     * @param   mixed  $user  user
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

        if ($this->id == $read->message_id || $this->time <= $read->time) {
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

        // The name too: check() gives the post the name "Anonymous". It did that for the exact name of an account only: a long name (cut
        // to 35 characters), one with two spaces, or the name of before in an older post stayed, and told who wrote it.
        if ($this->userid) {
            $this->name = '';
        }

        // Remove userid, email and ip address
        $this->userid = 0;
        $this->ip     = '';
        // An empty text: the save leaves out null, so the address of the author stayed with the anonymous post.
        $this->email  = '';
    }

    /**
     * @param   array       $fields      fields
     * @param   int         $useridfromparent
     * @param   null|array  $safefields  safefields
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function newReply($fields = [], $useridfromparent = 0, $safefields = null): array
    {
        $user     = KunenaUserHelper::get();
        $topic    = $this->getTopic();
        $category = $this->getCategory();

        $message = new self();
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
            // An empty line below the quote takes the reply (as Multi-quote has it): the cursor could not leave the quote on a phone.
            $message->message = KunenaMessageQuotes::block(
                (int) $this->id,
                (int) $useridfromparent,
                // The author of the message, as Multi-quote names him: the name of the user (userid) was empty for the message of
                // a visitor, and the quote was "anonymous wrote:". As text, not HTML.
                $this->getAuthor()->getName('', false),
                (string) $this->message,
                !KunenaUserHelper::getMyself()->exists(),
            ) . "\n\n";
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

        $value = (int) $value;

        if (!$this->_exists) {
            $this->hold = $value;

            return $this->save();
        }

        // Another moderator has deleted the post, or its topic, since it was loaded (a ban with "delete the posts" loads all of them first):
        // the category was counted down twice, and the post of a deleted topic did not come back with the topic.
        if ($value === KunenaForum::DELETED && (int) $this->_hold < KunenaForum::DELETED) {
            $query = $this->_db->createQuery()
                ->select($this->_db->quoteName('hold'))
                ->from($this->_db->quoteName('#__kunena_messages'))
                ->where($this->_db->quoteName('id') . ' = ' . (int) $this->id);
            $now   = (int) $this->_db->setQuery($query)->loadResult();

            if ($now >= KunenaForum::DELETED) {
                $this->hold  = $now;
                $this->_hold = $now;

                return true;
            }
        }

        $before      = KunenaMessageLock::takeHold($this->_db, '#__kunena_messages', (int) $this->id, (int) $this->_hold, $value);
        $approved    = (int) $this->_hold === KunenaForum::UNAPPROVED && $value === KunenaForum::PUBLISHED;
        $this->_hold = $before;
        $this->hold  = $value;

        if ($before === $value) {
            // Another request did it, and tells the subscribers.
            if ($approved) {
                $this->notified = 1;
            }

            return true;
        }

        $saved = false;

        try {
            return $saved = $this->save();
        } finally {
            // Not saved: the message is as it was.
            if (!$saved) {
                KunenaMessageLock::takeHold($this->_db, '#__kunena_messages', (int) $this->id, $value, $before);
            }
        }
    }

    /**
     * Method to save the \Kunena\Forum\Libraries\Forum\Message\Message object to the database.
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

        $this->checkRemovedAttachments();

        $isNew = !$this->_exists;

        $topic    = $this->getTopic();
        $newTopic = !$topic->exists();

        if ($newTopic) {
            // Create topic, but do not cascade changes to category etc..
            try {
                $topic->save(false);
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }

            $this->_thread = $topic->id;
            $this->thread  = $topic->id;
        } elseif ($isNew) {
            // A moderator deleted the topic or merged it into another one while the reply was sent (its uploads, the spam check): the reply was
            // stored where nobody sees it, counted in the category, and its author read that it was posted.
            $query = $this->_db->createQuery()
                ->select($this->_db->quoteName(['hold', 'moved_id']))
                ->from($this->_db->quoteName('#__kunena_topics'))
                ->where($this->_db->quoteName('id') . ' = ' . (int) $topic->id);
            $now   = $this->_db->setQuery($query)->loadObject();

            if (!$now || (int) $now->moved_id !== (int) $topic->moved_id || ((int) $now->hold >= KunenaForum::DELETED && (int) $topic->hold < KunenaForum::DELETED)) {
                throw new Exception(Text::_('COM_KUNENA_LIB_TOPIC_NOT_EXISTS'));
            }
        }

        // Create message. If we created a new topic, remember to delete it too: also when the check refuses the message with an
        // exception (the same text again, the flood protection), else every refused double post left a topic without a post.
        try {
            // One new message of the poster at a time, else messages which are sent together all pass the checks. The one who posts, not
            // the user of the message: an anonymous message has none.
            $poster = (int) $user->userid ?: KunenaUserHelper::getUserIp();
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
            if ($isNew && trim($this->message) === '') {
                // Oops, no attachments remain and the message becomes empty.
                // Let's delete the new message and fail on save.
                $this->delete();

                // If we created a new topic, remember to delete it too.
                if ($newTopic) {
                    $topic->delete();
                }

                throw new Exception(Text::_('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_NO_MESSAGE'));
            }

            // The text only: the other columns are saved.
            $table = $this->getTable();
            $table->bind(['id' => $this->id, 'message' => $this->message]);
            $table->exists(true);

            try {
                $table->store();
                $this->rememberRow();
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), previous: $e);
            }
        }

        // Cascade changes to other tables
        $this->update($newTopic);

        // The saved state is the one a next save compares with: a message of the trash whose file was removed after that (the clean-up
        // of a user does both) was taken off the counts of its author, its topic and its category once more for each file.
        $this->_hold   = $this->hold;
        $this->_thread = $this->thread;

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
            // Nor do the entries of before in the log: his post, his earlier edits, and the edits and thanks of others which name him.
            KunenaLog::anonymize((int) $this->id, $this->_anonymousAuthor);

            // Nor do the lists of his topics (started, posted in) and his number of posts: the topic counts nobody again for a post without
            // a user.
            KunenaTopicUserHelper::recount((int) $this->thread);
            KunenaUserHelper::recount([$this->_anonymousAuthor]);

            // Nor does a warning which he got for it: it stays, without the link to the post.
            $this->_db->setQuery(
                'UPDATE ' . $this->_db->quoteName('#__kunena_warnings') . ' SET message_id = 0 WHERE message_id = ' . (int) $this->id
                . ' AND user_id = ' . (int) $this->_anonymousAuthor,
            )->execute();

            // Nor do the notices of it in the inbox of others ("... wrote in the topic", with his name, avatar and id). The thanks of others keep
            // their sender. Without the plugin of the inbox there is no table.
            try {
                // "..., whom you follow, started the topic": told who it was without a name, to a member who follows one user.
                $this->_db->setQuery(
                    'DELETE FROM ' . $this->_db->quoteName('#__kunena_inbox') . ' WHERE message_id = ' . (int) $this->id
                    . ' AND sender_id = ' . (int) $this->_anonymousAuthor . ' AND type = ' . $this->_db->quote('follow'),
                )->execute();
                $this->_db->setQuery(
                    'UPDATE ' . $this->_db->quoteName('#__kunena_inbox') . ' SET sender_id = 0 WHERE message_id = ' . (int) $this->id
                    . ' AND sender_id = ' . (int) $this->_anonymousAuthor . ' AND type <> ' . $this->_db->quote('message'),
                )->execute();
            } catch (RuntimeException) {
                // No inbox. (A table which is not there fails when the query is prepared, not when it is executed: the save ended there.)
            }

            $this->_anonymousAuthor = 0;
        }

        return true;
    }

    /**
     * @param   KunenaTopic  $topic  topic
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
        $user ??= KunenaUserHelper::getMyself();

        // A user without an id (null) is a guest in the caches.
        $userid = $user->userid ?? 0;

        if (empty($this->_authcache[$userid][$action])) {
            // Unknown action - throw invalid argument exception.
            if (!isset(self::$actions[$action])) {
                throw new InvalidArgumentException(Text::sprintf('COM_KUNENA_LIB_AUTHORISE_INVALID_ACTION', $action), 500);
            }

            // Load category authorisation.
            if (!isset($this->_authtcache[$userid][$action])) {
                $this->_authtcache[$userid][$action] = $this->getTopic()->tryAuthorise('post.' . $action, $user, false);
            }

            $this->_authcache[$userid][$action] = $this->_authtcache[$userid][$action];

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
     * @param   bool  $newTopic  new topic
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
                throw new Exception($e->getMessage(), previous: $e);
            }
        }

        $postDelta    = $this->delta();
        $topic        = $this->getTopic();
        $lastPostTime = (int) $topic->last_post_time;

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
                throw new Exception($e->getMessage(), previous: $e);
            }

            // The first message of a public topic is approved after an edit: its title is the one of the topic now, it was not while
            // the message waited. Not when the topic has a title of its own, which a moderator gave it: a typo corrected in the text brought the old one back
            // (a new title of the author does count).
            if (
                $postDelta > 0 && !$newTopic && (int) $this->_hold === KunenaForum::UNAPPROVED && (int) $topic->first_post_id === (int) $this->id
                && (string) $this->subject !== '' && (string) $this->subject !== (string) $topic->subject
                && ($this->hadSubject((string) $topic->subject) || !$this->hadSubject((string) $this->subject))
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
            if (!$this->_authorAbsent && (int) $this->userid > 0 && (int) $this->userid === (int) KunenaUserHelper::getMyself()->userid) {
                $topic->markRead();
            } elseif (!$newTopic && (int) $this->userid > 0 && (int) $this->time > $lastPostTime) {
                // Somebody else approved it: its author who had read the posts before it does not get his own post as a new one.
                $query = $this->_db->createQuery()
                    ->update($this->_db->quoteName('#__kunena_user_read'))
                    ->set($this->_db->quoteName('time') . ' = ' . (int) $this->time)
                    ->set($this->_db->quoteName('message_id') . ' = ' . (int) $this->id)
                    ->where($this->_db->quoteName('user_id') . ' = ' . (int) $this->userid)
                    ->where($this->_db->quoteName('topic_id') . ' = ' . (int) $topic->id)
                    ->where($this->_db->quoteName('time') . ' >= ' . $lastPostTime)
                    ->where($this->_db->quoteName('time') . ' < ' . (int) $this->time);
                $this->_db->setQuery($query)->execute();
            }

            // A message which comes back from the trash was posted already: the integrations gave its points, its entry of the
            // activity stream and its notifications then, and gave them again at every restore. They are told about a restore. So does a
            // post which waited for approval again (an edit in a category with review, the limit of the reports): "notified" is set when
            // a post was published once.
            if ((int) $this->_hold >= KunenaForum::DELETED || !empty($this->notified)) {
                $activity->onAfterUndelete($this);
            } elseif ($this->parent == 0) {
                $activity->onAfterPost($this);
            } else {
                $activity->onAfterReply($this);
            }
        }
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
     * @param   string          $private     The text of the private part of the post, which is saved apart from the message.
     *
     * @return  KunenaCheckSpamEvent  The event, with the verdict and the reason of the listeners.
     *
     * @since   Kunena 8.0
     */
    public function dispatchSpamCheck(KunenaTopic $topic, KunenaCategory $category, KunenaUser $user, bool $isNewTopic, string $ip, string $private = ''): KunenaCheckSpamEvent
    {
        $event = new KunenaCheckSpamEvent(
            'onKunenaCheckSpam',
            ['message' => $this, 'topic' => $topic, 'category' => $category, 'user' => $user, 'isNewTopic' => $isNewTopic, 'ip' => $ip, 'private' => $private],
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
