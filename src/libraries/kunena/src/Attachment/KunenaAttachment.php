<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Forum.Message.Attachment
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Attachment;

\defined('_JEXEC') or die();

use Exception;
use finfo;
use InvalidArgumentException;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Image\Image;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Event\KunenaAfterAttachmentUploadEvent;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Folder\KunenaFolder;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Forum\Libraries\KunenaPrivate\Message\KunenaPrivateMessageFinder;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tables\TableKunenaPrivateAttachmentMap;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * @property int    $id
 * @property int    $userid
 * @property int    $mesid
 * @property int    $protected
 * @property string $hash
 * @property int    $size
 * @property string $folder
 * @property string $filetype
 * @property string $filename
 * @property string $filename_real
 * @property string $caption
 * @property int    $inline
 * @property int    $status
 * @property string $typeAlias
 * @property int    $width         Image width (0 for non-images).
 * @property int    $height        Image height (0 for non-images).
 * @property string $setLayout
 * @since   Kunena 4.0
 */
class KunenaAttachment extends KunenaDatabaseObject
{
    // Higher protection level means that the KunenaAttachment is visible to fewer people.
    // Protection level can be checked as bitmask: PROTECTION_ACL + PROTECTION_FRIENDS.
    // To filter out KunenaAttachments when doing a database query, you can use:
    // Visible for author = value < PROTECTION_AUTHOR * 2
    // tryAuthorise() checks them all (PROTECTION_FRIENDS: the users whom the author follows, KunenaProfile::isFriend()).

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_NONE = 0;

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_PUBLIC = 1;

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_ACL = 2;

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_FRIENDS = 4;

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_MODERATORS = 8;

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_ADMINS = 16;

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_PRIVATE = 32;

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_AUTHOR = 64;

    /**
     * @since   Kunena 6.0
     */
    public const int PROTECTION_UNPUBLISHED = 128;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected static mixed $_directory = 'media/kunena/attachments';

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $actions = [
        'read'        => ['Read'],
        'createimage' => [],
        'createfile'  => [],
        'delete'      => ['Exists', 'Own'],
        'private'     => ['Private'],
    ];

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $id;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $disabled = false;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $width = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $height = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $folder = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public $userid;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $mesid = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $protected = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $hash = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $size = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $filetype = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $filename = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $filename_real = null;

    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $inline = null;

    /**
     * @var     integer
     * @since   Kunena 6.0
     */
    public mixed $status = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $typeAlias = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $caption = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $setLayout = 'default';

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $_table = 'KunenaAttachments';

    /**
     * The answers of the check of a private attachment, by user: a page asks it more than once for one file (may he delete it,
     * may he read it), the answer is the same for every action (but creating) and does not change while the page is made.
     *
     * @since   Kunena 8.0
     */
    protected array $_privateAuthorised = [];

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $path = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $shortname = null;

    /**
     * Destructor deletes the files from the filesystem if KunenaAttachment isn't stored in database.
     *
     * @since   Kunena 4.0
     */
    public function __destruct()
    {
        if (!$this->exists()) {
            $this->deleteFile();
        }
    }

    /**
     * Deletes the attachment, and its place in the private parts of the messages: the row of the map stayed (with the number of
     * the files of the private part), so a private part whose text was emptied later was not deleted, it still "had" its file.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function delete(): bool
    {
        $id = (int) $this->id;

        if (!parent::delete()) {
            return false;
        }

        if ($id > 0) {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select($db->quoteName('private_id'))
                ->from($db->quoteName('#__kunena_private_attachment_map'))
                ->where($db->quoteName('attachment_id') . ' = ' . $id);
            $privates = array_map(intval(...), (array) $db->setQuery($query)->loadColumn());

            if ($privates) {
                $db->setQuery(
                    $db->createQuery()
                        ->delete($db->quoteName('#__kunena_private_attachment_map'))
                        ->where($db->quoteName('attachment_id') . ' = ' . $id)
                )->execute();

                $count = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__kunena_private_attachment_map', 'm'))
                    ->where($db->quoteName('m.private_id') . ' = ' . $db->quoteName('#__kunena_private.id'));
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__kunena_private'))
                        ->set($db->quoteName('attachments') . ' = (' . $count . ')')
                        ->whereIn($db->quoteName('id'), $privates)
                )->execute();
            }
        }

        return true;
    }

    /**
     * Getter function.
     *
     * @param   string  $property  property
     *
     * @return  mixed
     *
     * @since   Kunena 4.0
     */
    public function __get(string $property)
    {
        if ($this->width == null) {
            $this->initialize();
        }

        switch ($property) {
            case 'width':
                return $this->width;
            case 'height':
                return $this->height;
            case 'filename':
                return $this->filename;
            case 'folder':
                return $this->folder;
            case 'userid':
                return $this->userid;
            case 'mesid':
                return $this->mesid;
            case 'protected':
                return $this->protected;
            case 'hash':
                return $this->hash;
            case 'size':
                return $this->size;
            case 'filetype':
                return $this->filetype;
            case 'filename_real':
                return $this->filename_real;
            case 'inline':
                return $this->inline;
            case 'status':
                return $this->status;
            case 'typeAlias':
                return $this->typeAlias;
            case 'caption':
                return $this->caption;
        }

        throw new InvalidArgumentException(\sprintf('Property "%s" is not defined', $property));
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @since   Kunena 4.0
     */
    protected function authoriseExists(KunenaUser $user)
    {
        // Checks if KunenaAttachment exists
        if (!$this->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 404);
        }

        return null;
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    protected function authoriseOwn(KunenaUser $user)
    {
        // The upload of a guest which waits for its message is his in the session which made it, as when it goes into his message: he could
        // not remove it from the form, and a file which he put into the text was listed under the post a second time.
        if ($this->isWaitingUploadOfGuest($user)) {
            return null;
        }

        // Checks if KunenaAttachment is users own or user is moderator in the category (or global)
        if (($this->userid != $user->userid && !$user->isModerator($this->getMessage()->getCategory())) || !$user->exists() || $user->isBanned()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 403);
        }

        return null;
    }

    /**
     * Is this a file which the guest uploaded in this session, and which waits for its message.
     *
     * @param   KunenaUser  $user  The user.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function isWaitingUploadOfGuest(KunenaUser $user): bool
    {
        return !$user->exists() && $this->id && !$this->userid && !$this->mesid && \in_array((int) $this->id, KunenaPendingAttachment::guestUploads(), true);
    }

    /**
     * Check is an KunenaAttachment is private
     *
     * @param   KunenaUser  $user    user
     * @param   string      $action  action
     *
     * @return  KunenaExceptionAuthorise|null|bool
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    protected function authorisePrivate(KunenaUser $user, $action = '')
    {
        if (!$user->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 401);
        }

        if ($action == 'create') {
            return false;
        }

        $key = (int) $user->userid;

        if (!\array_key_exists($key, $this->_privateAuthorised)) {
            $this->_privateAuthorised[$key] = $this->loadPrivateAuthorisation($user);
        }

        return $this->_privateAuthorised[$key];
    }

    /**
     * May the user read the private attachment: a user of its private message, or a moderator of a message of it.
     *
     * @param   KunenaUser  $user  The user.
     *
     * @return  KunenaExceptionAuthorise|null  Null when the user may.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function loadPrivateAuthorisation(KunenaUser $user): ?KunenaExceptionAuthorise
    {
        // The private message of the attachment (an attachment belongs to one private message).
        $db  = Factory::getContainer()->get(DatabaseInterface::class);
        $map = new TableKunenaPrivateAttachmentMap($db);

        $map->load(['attachment_id' => $this->id]);
        $finder  = new KunenaPrivateMessageFinder();
        $private = $finder->where('id', '=', $map->private_id)->firstOrNew();

        if (!$private->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 403);
        }

        if (\in_array($user->userid, $private->users()->getMapped())) {
            // Yes, I have access..
            return null;
        }

        $messages = KunenaMessageHelper::getMessages($private->posts()->getMapped());

        foreach ($messages as $message) {
            if ($user->isModerator($message->getCategory())) {
                // Yes, I have access..
                return null;
            }
        }

        return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 403);
    }

    /**
     * @param   KunenaUser  $user  user
     *
     * @return  KunenaExceptionAuthorise|null
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    protected function authoriseRead(KunenaUser $user)
    {
        // Checks if KunenaAttachment exists
        if (!$this->exists()) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 404);
        }

        if (!$user->exists()) {
            $config = KunenaConfig::getInstance();

            if ($this->isImage() && !$config->showImgForGuest) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEIMG'), 401);
            }

            if (!$this->isImage() && !$config->showFileForGuest) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEFILE'), 401);
            }

            // The files of a reply in a category which hides the replies from the guests (they log in to read them): the text of the
            // reply was hidden, its files were shown under it and given.
            if ($this->mesid) {
                $message = $this->getMessage();

                if ($message->exists() && (int) $message->id !== (int) $message->getTopic()->first_post_id && $message->getCategory()->hidesRepliesForGuests()) {
                    return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), 401);
                }
            }
        }

        // A file without protection ("Protect Attachments" off, the default) is for who may read its message, and a file which
        // waits for its message for its uploader: the right of the file did not look at the message, so the address of the file
        // (view=attachment&id=N, the ids follow each other) gave the files of the hidden categories, of the unapproved and the
        // deleted messages, and the uploads of the others.
        if (!$this->protected) {
            if ($this->mesid) {
                $exception = $this->getMessage()->tryAuthorise('attachment.read', $user, false);

                if ($exception) {
                    return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), $user->userid ? 403 : 401, $exception);
                }
            } elseif ($user->exists() ? (int) $user->userid !== (int) $this->userid : !\in_array((int) $this->id, KunenaPendingAttachment::guestUploads(), true)) {
                return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), $user->userid ? 403 : 401);
            }
        }

        if ($this->mesid && $this->isInHiddenPart($user)) {
            return new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), $user->userid ? 403 : 401);
        }

        return null;
    }

    /**
     * The file for the list of the posting form (upload.main.js).
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function getFormFile(): stdClass
    {
        $object            = new stdClass();
        $object->id        = $this->id;
        $object->size      = round($this->size / '1024', 0);
        // The name of the upload: a protected, private or anonymous file has a random name on the disk, and the author could not tell which of
        // his files a button removes.
        $object->name      = $this->getFilename(false);
        $object->protected = $this->protected;
        // No folder: it is the folder of the user who uploaded the file, and the author of an anonymous message is not named.
        $object->caption   = $this->caption;
        $object->type      = $this->filetype;
        // Not escaped: the address goes into JSON (the script sets it as the src of the preview, &amp; was a wrong query).
        $object->path      = $this->getUrl(false, true, false);
        $object->image     = $this->isImage();
        $object->inline    = $this->isInline();

        return $object;
    }

    /**
     * Is the file only in a part of its message which the user may not see: [hide] for a guest, [confidential] and [private] for who is
     * not the author or a moderator. The page hides it there, its address gave it to every reader of the message.
     *
     * @param   KunenaUser  $user  The user.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    protected function isInHiddenPart(KunenaUser $user): bool
    {
        $message = $this->getMessage();
        $text    = (string) $message->message;

        if (stripos($text, '[attachment=' . (int) $this->id . ']') === false) {
            return false;
        }

        $tags = $user->exists() ? [] : ['hide'];

        // [private] as [confidential]: the page shows that part to nobody, and its file was given to every reader of the message.
        if (!$user->exists() || ((int) $message->userid !== (int) $user->userid && !$user->isModerator($message->getCategory()))) {
            $tags[] = 'confidential';
            $tags[] = 'private';
        }

        return $tags && !\in_array((int) $this->id, KunenaMessage::getAttachmentIdsInText(KunenaParser::removeBlocks($text, $tags)), true);
    }

    /**
     * Is the file on the disk also the one of another attachment (the old upgrades gave one file to all rows with its name)?
     *
     * @param   string  $folder    The folder of the file.
     * @param   string  $filename  The name of the file.
     * @param   int     $id        The attachment itself.
     *
     * @since   Kunena 8.0
     */
    public static function isFileShared(string $folder, string $filename, int $id): bool
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName(['folder', 'filename']))
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('filename') . ' = ' . $db->quote($filename))
            ->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
            ->where($db->quoteName('id') . ' <> ' . $id);
        $path = JPATH_ROOT . "/$folder/$filename";

        // The database finds names equal which differ in capitals or accents: those are other files, but where the disk finds them equal too.
        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $other = JPATH_ROOT . "/$row->folder/$row->filename";

            if ($other === $path || (is_file($path) && realpath($other) === realpath($path))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @internal
     *
     * @since   Kunena 4.0
     */
    protected function deleteFile(): void
    {
        if (empty($this->folder)) {
            return;
        }

        if (self::$_directory != substr($this->folder, 0, \strlen(self::$_directory))) {
            return;
        }

        // It stays for the other attachment: the live post of that one lost its file.
        try {
            if (self::isFileShared((string) $this->folder, (string) $this->filename, (int) $this->id)) {
                return;
            }
        } catch (Throwable $e) {
            // Nobody knows whether a live post has the same file: it stays (the tool for files without a row finds it).
            Log::add($e->getMessage(), Log::WARNING, 'kunena');

            return;
        }

        foreach (['', 'raw/', 'thumb/'] as $folder) {
            $filename = JPATH_ROOT . "/{$this->folder}/{$folder}{$this->filename}";

            if (!is_file($filename)) {
                continue;
            }

            // The files go in the destructor, at the end of the request: an error there ends PHP, and the files of all the other
            // attachments of the deleted posts stayed on the server, without a row which names them.
            try {
                File::delete($filename);
            } catch (Exception $e) {
                Log::add($e->getMessage(), Log::WARNING, 'kunena');
            }
        }
    }

    /**
     * Get author of the KunenaAttachment.
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getAuthor(): KunenaUser
    {
        return KunenaUserHelper::get($this->userid);
    }

    /**
     * Get extension of file for output.
     *
     * @param   bool  $escape  escape
     *
     * @since   Kunena 4.0
     */
    public function getExtension($escape = true): string
    {
        $filename  = $this->shownName();
        $extension = pathinfo($filename, PATHINFO_EXTENSION);

        return $escape ? htmlspecialchars($extension, ENT_COMPAT, 'UTF-8') : $extension;
    }

    /**
     * Get filename for output.
     *
     * @param   bool  $escape  escape
     *
     * @since   Kunena 4.0
     */
    public function getFilename($escape = true): string
    {
        $filename = $this->shownName();

        return $escape ? htmlspecialchars($filename, ENT_COMPAT, 'UTF-8') : $filename;
    }

    /**
     * The name of the file for the users: the name of the upload for a protected file, and for a file with a random name on the
     * disk (the file of an anonymous message, see save()). The forum showed that random name without protection (the default):
     * 32 hexadecimal characters, and the download had no extension.
     *
     * @since   Kunena 8.0
     */
    protected function shownName(): string
    {
        if ($this->protected || ($this->filename_real && preg_match('/^[0-9a-f]{32}$/', (string) $this->filename))) {
            return (string) $this->filename_real;
        }

        return (string) $this->filename;
    }

    /**
     * @since   Kunena 4.0
     * @throws Exception
     */
    public function getImageLink(): ?string
    {
        return $this->isImage()
            ? (string) KunenaLayout::factory('Attachment/Item')->set('attachment', $this)->setLayout('image') : null;
    }

    /**
     * @param   mixed  $identifier  identifier
     * @param   bool   $reload      reload
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public static function getInstance($identifier = null, $reload = false): self
    {
        return KunenaAttachmentHelper::get($identifier, $reload);
    }

    /**
     * Get KunenaAttachment layout.
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getLayout(): KunenaLayout
    {
        return KunenaLayout::factory('Attachment/Item')->set('attachment', $this);
    }

    /**
     * Get message to which KunenaAttachment has been attached into.
     *
     * NOTE: Returns message object even if there isn't one. Please call $message->exists() to check if it exists.
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getMessage(): KunenaMessage
    {
        return KunenaMessageHelper::get($this->mesid);
    }

    /**
     * Get path for the file.
     *
     * @param   bool  $thumb  thumb
     *
     * @return  string|false  Path to the file or false if file doesn't exist.
     *
     * @since   Kunena 4.0
     */
    public function getPath($thumb = false)
    {
        if ($thumb) {
            $path = JPATH_ROOT . "/{$this->folder}/thumb/{$this->filename}";
            $path = is_file($path) ? $path : false;
        } else {
            $path = JPATH_ROOT . "/{$this->folder}/{$this->filename}";
            $path = is_file($path) ? $path : false;
        }

        return $path;
    }

    /**
     * This function shortens long filenames for display purposes.
     *
     * The first 8 characters of the filename, followed by three dots and the last 5 character of the filename.
     *
     * @param   int     $front   front
     * @param   int     $back    back
     * @param   string  $filler  filler
     * @param   bool    $escape  escape
     *
     * @return  string
     *
     * @since   Kunena 4.0
     */
    public function getShortName($front = 10, $back = 8, $filler = '...', $escape = true)
    {
        $this->shortname ??= KunenaAttachmentHelper::shortenFileName($this->getFilename(false), (int) $front, (int) $back, $filler);

        return $escape ? htmlspecialchars($this->shortname, ENT_COMPAT, 'UTF-8') : $this->shortname;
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
            'id'            => $this->id,
            'mesid'         => $this->mesid,
            'userid'        => $this->userid,
            'protected'     => $this->protected,
            'hash'          => $this->hash,
            'size'          => $this->size,
            'folder'        => $this->folder,
            'filetype'      => $this->filetype,
            'filename'      => $this->filename,
            'filename_real' => $this->filename_real,
            // 191 characters in the database (a longer caption was an error of the upload).
            'caption' => mb_substr((string) $this->caption, 0, 191),
            'inline'  => $this->inline,
            'status'  => $this->status,
        ];

        return $properties;
    }

    /**
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getTextLink(): string
    {
        return (string) KunenaLayout::factory('Attachment/Item')->set('attachment', $this)->setLayout('textlink');
    }

    /**
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getThumbnailLink(): string
    {
        return (string) KunenaLayout::factory('Attachment/Item')->set('attachment', $this)->setLayout('thumbnail');
    }

    /**
     * Get URL pointing to the KunenaAttachment.
     *
     * @param   bool  $thumb   thumb
     * @param   bool  $inline  inline
     * @param   bool  $escape  escape
     *
     * @throws  Exception
     * @since   Kunena 4.0
     */
    public function getUrl($thumb = false, $inline = true, $escape = true): string
    {
        $protect = (bool) KunenaConfig::getInstance()->attachmentProtection;

        // Use direct URLs to the KunenaAttachments if protection is turned off and file wasn't protected (a private file always
        // goes through the forum, which checks who may read it; the file of an anonymous message too: its folder names the user). A
        // file stored while the protection was on (protected 1, a random name without an extension) also after the switch: its
        // direct address skipped the rights of its message.
        if (!$protect && (int) $this->protected === self::PROTECTION_NONE && !$this->isOfAnonymousMessage()) {
            $file      = $this->folder . '/' . $this->filename;
            $fileThumb = $this->folder . '/thumb/' . $this->filename;

            if (!is_file(JPATH_ROOT . '/' . $fileThumb)) {
                $fileThumb = $file;
            }

            $url = ($thumb ? $fileThumb : $file);

            if (!Factory::getApplication()->isClient('administrator')) {
                $url = Uri::base() . $url;
            }

            return $escape ? htmlspecialchars($url, ENT_COMPAT, 'UTF-8') : $url;
        }

        // Route KunenaAttachment through Kunena.
        $thumb    = $thumb ? '&thumb=1' : '';
        $download = $inline ? '' : '&download=1';

        $url = KunenaRoute::_("index.php?option=com_kunena&view=attachment&id={$this->id}{$thumb}{$download}&format=raw", $escape);

        if (Factory::getContainer()->get(SiteApplication::class)->get('sef_suffix')) {
            $url = preg_replace('/\.html/', '', $url);
        }

        return $url;
    }

    /**
     * @internal
     *
     * @since   Kunena 4.0
     */
    protected function initialize(): void
    {
        $path = $this->getPath();

        if ($path && $this->isImage()) {
            $imageProperties = Image::getImageFileProperties($path);
            $this->width     = $imageProperties->width;
            $this->height    = $imageProperties->height;
        } else {
            $this->width = $this->height = 0;
        }
    }

    /**
     * Check if KunenaAttachment is audio.
     *
     * @return  boolean  True if KunenaAttachment is image.
     *
     * @since  Kunena 5.1
     */
    public function isAudio(): bool
    {
        return stripos((string) $this->filetype, 'audio/') !== false;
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
    public function isAuthorised($action = 'read', ?KunenaUser $user = null)
    {
        return !$this->tryAuthorise($action, $user, false);
    }

    /**
     * Check if KunenaAttachment is image.
     *
     * @return  boolean  True if KunenaAttachment is image.
     *
     * @since   Kunena 4.0
     */
    public function isImage(): bool
    {
        return stripos((string) $this->filetype, 'image/') !== false;
    }

    /**
     * Check if KunenaAttachment is inline.
     *
     * @return  boolean  True if KunenaAttachment is inline.
     *
     * @since  Kunena 5.1.9
     */
    public function isInline(): bool
    {
        if ($this->inline) {
            return true;
        }

        return false;
    }

    /**
     * Is the file in the text of its message? "Insert" of the editor marks it (inline) at once: with the edit cancelled, or the tag taken out
     * again, it is not, and belongs in the list of the files.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function isInText(): bool
    {
        // A private file can be in the text of the private part, which is not the one of the message.
        if (!$this->inline || $this->protected >= 32) {
            return (bool) $this->inline;
        }

        $text = (string) $this->getMessage()->message;

        if (\in_array((int) $this->id, KunenaMessage::getAttachmentIdsInText($text), true)) {
            return true;
        }

        // The old ways: a tag with only the name, and the address of the file. Not the name anywhere in the text: with a second file of the
        // same name (image.png of the clipboard), or a sentence which names the file, it was shown nowhere.
        $names = array_map(static fn ($name): string => preg_quote((string) $name, '~'), array_filter([$this->filename_real, $this->filename]));

        return ($names && preg_match('~\[attachment\]\s*(?:' . implode('|', $names) . ')\s*\[/attachment\]~i', $text))
            || ($this->folder && $this->filename && str_contains($text, $this->folder . '/' . $this->filename));
    }

    /**
     * Say if the attachment belong to the user
     *
     * @return boolean
     * @since   Kunena 6.3
     */
    public function isMyOwnPrivateAttachment()
    {
        if ($this->protected == 32) {
            $me       = KunenaUserHelper::getMyself();

            if ($this->userid == $me->userid) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if KunenaAttachment is a PDF.
     *
     * @return  boolean  True if KunenaAttachment is pdf.
     *
     * @since  Kunena 5.1
     */
    public function isPdf(): bool
    {
        return stripos((string) $this->filetype, 'application/pdf') !== false;
    }

    /**
     * Check if KunenaAttachment is audio.
     *
     * @return  boolean  True if KunenaAttachment is image.
     *
     * @since  Kunena 5.1
     */
    public function isVideo(): bool
    {
        return stripos((string) $this->filetype, 'video/') !== false;
    }

    /**
     * Remove the BBCode [attachment=attachmentID][/attachment] from text message
     *
     * @param   string|null  $editor_text  editor text
     *
     * @since   Kunena 6.0
     */
    public function removeBBCodeInMessage(?string $editor_text = null): string
    {
        if (!$this->inline) {
            return false;
        }

        if (empty($editor_text)) {
            return false;
        }

        $find    = ['/\[attachment=' . $this->id . '\](.*?)\[\/attachment\]/su'];
        $replace = '';

        return preg_replace($find, $replace, $editor_text);
    }

    /**
     * Is the attachment a file of an anonymous message: the message has no user, the file keeps the user who uploaded it. Its
     * folder (media/kunena/attachments/<user>) and the name of the upload would tell who wrote the message.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function isOfAnonymousMessage(): bool
    {
        if (!(int) $this->userid || !(int) $this->mesid) {
            return false;
        }

        $message = $this->getMessage();

        return $message->exists() && !(int) $message->userid;
    }

    /**
     * Save the attachment. The file of a private attachment gets a name which nobody can guess: without the protection of the
     * attachments the site serves their folder, and the name of the upload gave the private file to anybody who tried it. The
     * file of an anonymous message too: the name of the upload in the folder of a user told who wrote the message.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function save()
    {
        $old    = null;
        $folder = JPATH_ROOT . '/' . $this->folder;

        if ((((int) $this->protected & self::PROTECTION_PRIVATE) || $this->isOfAnonymousMessage()) && $this->filename && !preg_match('/^[0-9a-f]{32}$/', (string) $this->filename) && is_file($folder . '/' . $this->filename)) {
            $new = KunenaAttachmentHelper::getAvailableFilename((string) $this->folder, '', '', true);

            // A copy when it is the file of another attachment too.
            $move = self::isFileShared((string) $this->folder, (string) $this->filename, (int) $this->id)
                ? static function (string $from, string $to): bool {
                    try {
                        return File::copy($from, $to);
                    } catch (Exception $e) {
                        Log::add($e->getMessage(), Log::WARNING, 'kunena');

                        return false;
                    }
                }
            : rename(...);

            if ($move($folder . '/' . $this->filename, $folder . '/' . $new)) {
                // The raw copy of an old version too: a private file could still be read at its old address there.
                foreach (['thumb', 'raw'] as $copy) {
                    if (is_file("$folder/$copy/$this->filename")) {
                        $move("$folder/$copy/$this->filename", "$folder/$copy/$new");
                    }
                }

                $old = (string) $this->filename;

                if (!$this->filename_real) {
                    $this->filename_real = $old;
                }

                $this->filename = $new;
            }
        }

        $error = null;

        try {
            $saved = parent::save();
        } catch (Exception $e) {
            $saved = false;
            $error = $e;
        }

        // The file keeps the name of the row when the row was not saved.
        if (!$saved && $old !== null) {
            rename($folder . '/' . $this->filename, $folder . '/' . $old);

            foreach (['thumb', 'raw'] as $copy) {
                if (is_file("$folder/$copy/$this->filename")) {
                    rename("$folder/$copy/$this->filename", "$folder/$copy/$old");
                }
            }

            $this->filename = $old;
        }

        if ($error instanceof Exception) {
            throw $error;
        }

        return $saved;
    }

    /**
     * Set KunenaAttachment file.
     *
     * Copies the KunenaAttachment into proper location and makes sure that all the unset fields get properly assigned.
     *
     * @param   string          $source     Absolute path to the upcoming KunenaAttachment.
     * @param   string|null     $basename   Filename without extension.
     * @param   string|null     $extension  File extension.
     * @param   bool            $unlink     Whether to delete the original file or not.
     * @param   bool            $overwrite  If not allowed, throw exception if the file exists.
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public function saveFile(string $source, $basename = null, $extension = null, $unlink = false, $overwrite = false): bool
    {
        if (!is_file($source)) {
            throw new InvalidArgumentException(self::class . '::' . __METHOD__ . '(): KunenaAttachment file not found.');
        }

        // Hash, size and MIME are set during saving, so let's deal with all other variables.
        // The id of the user (a KunenaUser is no text: the folder below would fail on it).
        $this->userid    = \is_null($this->userid) ? (int) KunenaUserHelper::getMyself()->userid : (int) $this->userid;
        $this->folder    ??= "media/kunena/attachments/{$this->userid}";
        $this->protected = KunenaConfig::getInstance()->attachmentProtection ? 1 : 0;
        $this->status    ??= 0;

        if (!$this->filename_real) {
            $this->filename_real = $this->filename;
        }

        // The column of the real name has 190 characters: a longer name keeps its start and its extension.
        if (mb_strlen((string) $this->filename_real) > 190) {
            $realExtension       = pathinfo((string) $this->filename_real, PATHINFO_EXTENSION);
            $realExtension       = mb_strlen($realExtension) < 20 ? '.' . $realExtension : '';
            $this->filename_real = mb_substr((string) $this->filename_real, 0, 190 - mb_strlen($realExtension)) . $realExtension;
        }

        if (!$this->filename || $this->filename == $this->filename_real) {
            // "0" is a name (0.jpg).
            if ((string) $basename === '' || !$extension) {
                throw new InvalidArgumentException(self::class . '::' . __METHOD__ . '(): Parameters $basename or $extension not provided.');
            }

            // Find available filename.
            $this->filename = KunenaAttachmentHelper::getAvailableFilename(
                $this->folder,
                $basename,
                $extension,
                $this->protected
            );
        }

        // Create target directory if it does not exist.
        if (!KunenaFolder::create(JPATH_ROOT . "/{$this->folder}")) {
            throw new RuntimeException(Text::_('Failed to create KunenaAttachment directory.'));
        }

        $destination = JPATH_ROOT . "/{$this->folder}/{$this->filename}";

        // Move the file into the final location (if not already in there).
        if ($source != $destination) {
            // Create target directory if it does not exist.
            if (!$overwrite && is_file($destination)) {
                // The file is the one of another attachment (two uploads of the same name at once): this attachment, which is not
                // saved, forgets the name, else its destructor deleted that file.
                $this->filename = null;

                throw new RuntimeException(Text::sprintf('Attachment %s already exists.', $this->filename_real));
            }

            if ($unlink) {
                @chmod($source, 0644);
            }

            $success = File::copy($source, $destination);

            // Create index.hml into the user folder
            $content = '<!DOCTYPE html><title></title>';
            File::write(JPATH_ROOT . "/media/kunena/attachments/{$this->userid}/index.html", $content);

            if (!$success) {
                throw new RuntimeException(Text::sprintf('COM_KUNENA_UPLOAD_ERROR_NOT_MOVED', $destination));
            }

            KunenaPath::setPermissions($destination);

            if ($unlink) {
                unlink($source);
            }
        }

        return $this->save();
    }

    /**
     * Tell the plugins of the kunena group that this attachment was uploaded and saved (onKunenaAfterAttachmentUpload).
     *
     * Nothing is read back, and an exception or error of a listener is logged, never thrown: a listener cannot fail the upload.
     *
     * @since   Kunena 8.0
     */
    public function dispatchAfterUpload(): void
    {
        if (!$this->exists() || !$this->id) {
            return;
        }

        try {
            PluginHelper::importPlugin('kunena');

            $event = new KunenaAfterAttachmentUploadEvent('onKunenaAfterAttachmentUpload', ['subject' => $this]);
            Factory::getApplication()->getDispatcher()->dispatch('onKunenaAfterAttachmentUpload', $event);
        } catch (Throwable $e) {
            Log::add($e->getMessage(), Log::WARNING, 'kunena');
        }
    }

    /**
     * Set inline to the KunenaAttachment object
     *
     * @param   int  $inline  inline
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function setInline(int $inline): bool
    {
        $this->inline = $inline;

        return $this->save();
    }

    /**
     * Throws an exception if user isn't authorised to do the action.
     *
     * @param   string           $action  action
     * @param   KunenaUser|null  $user    user
     * @param   bool             $throw   throw
     *
     * @return  mixed|void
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

        // Unknown action - throw invalid argument exception.
        if (!isset(self::$actions[$action])) {
            throw new InvalidArgumentException(Text::sprintf('COM_KUNENA_LIB_AUTHORISE_INVALID_ACTION', $action), 500);
        }

        // Start by checking if KunenaAttachment is protected.
        $exception = !$this->protected
        ? null : new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), $user->userid ? 403 : 401);

        // A public file and a file of the access of the message: who may read the message may read the file.
        // The levels are bits: "&", not "&&" (with "&&" every protected file, also a private one, was given to every reader of
        // the message).
        if ($exception instanceof KunenaExceptionAuthorise && $this->mesid && ((int) $this->protected & (self::PROTECTION_PUBLIC | self::PROTECTION_ACL))) {
            // Load message authorisation.
            $exception = $this->getMessage()->tryAuthorise('attachment.' . $action, $user, false);
        }

        // A file for the friends of its author: the users whom the author follows (or the friends of the profile integration,
        // KunenaProfile::isFriend()), who may read its message.
        if ($exception && ((int) $this->protected & self::PROTECTION_FRIENDS) && $user->exists() && $this->userid) {
            $friend = KunenaFactory::getProfile()->isFriend((int) $this->userid, (int) $user->userid);

            if ($friend && (!$this->mesid || $this->getMessage()->isAuthorised('read', $user))) {
                $exception = null;
            }
        }

        // A file for the moderators or the administrators: the moderators (or administrators) of the category of its message, the
        // global ones for a file without a message.
        if ($exception && ((int) $this->protected & (self::PROTECTION_MODERATORS | self::PROTECTION_ADMINS))) {
            $category = $this->mesid ? $this->getMessage()->getCategory() : null;
            $allowed  = ((int) $this->protected & self::PROTECTION_MODERATORS) ? $user->isModerator($category) : $user->isAdmin($category);

            if ($user->exists() && $allowed) {
                $exception = null;
            }
        }

        // Check if KunenaAttachment is private.
        if ($exception && ((int) $this->protected & self::PROTECTION_PRIVATE)) {
            $exception = $this->authorisePrivate($user, $action);

            // A user of the private part who may read its message (as a file for the friends): the recipient got the file of a reply
            // which waited for approval, was deleted, or was moved into a category which he may not read.
            if (!$exception && $this->mesid && !$this->getMessage()->isAuthorised('read', $user)) {
                $exception = new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), $user->userid ? 403 : 401);
            }
        }

        // Check author access: the user who uploaded a protected file may always read it.
        if ($exception && $this->protected) {
            // With "Protect Attachments" a guest could not remove his waiting upload from the form nor see it in the preview.
            $exception = ($user->exists() && $user->userid == $this->userid) || $this->isWaitingUploadOfGuest($user)
            ? null : new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), $user->userid ? 403 : 401);
        }

        if ($exception) {
            // Hide original exception behind no access.
            $exception = new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), $user->userid ? 403 : 401, $exception);
        } else {
            // Check authorisation action.
            foreach (self::$actions[$action] as $function) {
                $authFunction = 'authorise' . $function;

                try {
                    $exception = $this->{$authFunction}($user);

                    if ($exception) {
                        break;
                    }
                } catch (Exception $e) {
                    // A failing check must not grant access.
                    $exception = new KunenaExceptionAuthorise(Text::_('COM_KUNENA_ATTACHMENT_NO_ACCESS'), $user->userid ? 403 : 401, $e);

                    break;
                }
            }
        }

        // Throw or return the exception.
        if ($throw && $exception) {
            throw $exception;
        }

        return $exception;
    }

    /**
     * @param   string    $key    key
     * @param   int|null  $catid  catid
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public function upload(string $key = 'kattachment', ?int $catid = null): bool
    {
        $config    = KunenaFactory::getConfig();
        $input     = Factory::getApplication()->getInput();
        $fileInput = $input->files->get($key, null, 'raw');

        // No upload is allowed to this user here (a guest with the defaults): the list of the extensions is false, which the upload
        // did not take (a TypeError, the post was lost on an error page).
        $extensions = KunenaAttachmentHelper::getExtensions($catid, $this->userid);

        if ($extensions === false) {
            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED'), 403);
        }

        $upload = KunenaUpload::getInstance($extensions);

        // The folder of the files of the user: named by the id of the user, a number.
        $userFolder     = 'media/kunena/attachments/' . (int) $this->userid;
        $uploadBasePath = JPATH_ROOT . '/' . $userFolder . '/';

        // Two uploads of the user at the same time may both find no folder: the second mkdir() fails, the first made it.
        if (!is_dir($uploadBasePath) && !@mkdir($uploadBasePath) && !is_dir($uploadBasePath)) {
            throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED'), 500);
        }

        $upload->splitFilename($fileInput['name']);

        // What the user has called the file: this is shown, and never a path of the server.
        $clientName = KunenaAttachmentHelper::getClientFilename($fileInput['name']);
        $protected  = (bool) $config->attachmentProtection;

        $fileInput['name'] = preg_replace('/[[:space:]]/', '', $fileInput['name']);

        $fileNameWithoutExt = File::stripExt($fileInput['name']);
        $fileNameWithoutExt = strtolower($fileNameWithoutExt);

        $fileExt = File::getExt($fileInput['name']);
        $fileExt = strtolower($fileExt);

        // Only the last dot starts the extension, as in the upload of the editor (getAvailableFilename()): a name as x.php.txt was
        // stored as it is, and some web servers run such a file as a script.
        $fileNameWithoutExt = str_replace('.', '_', $fileNameWithoutExt);

        // A name which an address can have, as in the upload of the editor (File::makeSafe()): "#" and "%" stayed in it, and the
        // direct link of the file asked for another file ("photo#1.jpg" is "photo") or got an error 400 ("100%.jpg").
        $fileNameWithoutExt = File::makeSafe($fileNameWithoutExt) ?: 'file_' . bin2hex(random_bytes(4));
        // As long as in the upload of the editor: a longer name does not fit in the table (190), and the post ended in an error.
        $fileNameWithoutExt = substr($fileNameWithoutExt, 0, 100);
        $fileNameWithExt    = $fileNameWithoutExt . '.' . $fileExt;

        if ($protected) {
            // The file is served by Kunena after the permissions were checked, so nobody may be able to guess its address:
            // the name on the disk is random, as it is for the files of the ajax upload.
            $fileNameWithoutExt = KunenaAttachmentHelper::getAvailableFilename($userFolder, $fileNameWithoutExt, $fileExt, true);
            $fileNameWithExt    = $fileNameWithoutExt . '.' . $fileExt;
        } elseif (file_exists($uploadBasePath . $fileNameWithExt)) {
            // The name which is stored (lowercase, the dots of the name changed): the name of the request was checked, so a file of
            // the same stored name was overwritten (on a file system which tells the case apart, Photo.JPG overwrote photo.jpg).
            $base = $fileNameWithoutExt;

            for ($i = 2; file_exists($uploadBasePath . $base . "-$i." . $fileExt); $i++) {
            }

            $fileNameWithoutExt = $base . "-$i";
            $fileNameWithExt    = $fileNameWithoutExt . '.' . $fileExt;
        }

        $fileInput['name'] = $fileNameWithExt;

        $file = $upload->upload($fileInput, $uploadBasePath . $fileNameWithoutExt);

        if ($file->success) {
            if (\extension_loaded('fileinfo')) {
                $finfo = new finfo(FILEINFO_MIME);

                $type = $finfo->file($uploadBasePath . $fileNameWithExt);
            } else {
                throw new RuntimeException("Fileinfo extension not loaded.");
            }

            // A file which is refused below is taken away again. It stayed in the folder of the user: no attachment named it,
            // and with the protection of the attachments off the web server gave it to anybody who had its address.
            $stored = $uploadBasePath . $fileNameWithExt;

            // The options "Check MIME Types" and "Legal MIME Types", as in the upload of the editor: an image whose real type is
            // not in the list is refused (nothing read the two options).
            if (KunenaUpload::mimeRefused($fileNameWithExt, (string) $type, (bool) $config->checkMimeTypes, (string) $config->imageMimeTypes, (string) $config->imageTypes)) {
                @unlink($stored);

                return false;
            }

            if (stripos($type, 'image/') !== false) {
                try {
                    $imageInfo = KunenaImage::getImageFileProperties($stored);
                } catch (Exception) {
                    // $imageInfo is not set: go on and the next lines would read a property of nothing.
                    @unlink($stored);

                    return false;
                }

                // A picture whose pixels do not fit in the memory of PHP is no attachment (decoded, it ended the request).
                if (!KunenaImage::canDecode((int) $imageInfo->width, (int) $imageInfo->height, (string) $stored)) {
                    @unlink($stored);

                    return false;
                }

                // A limit of 0 is no limit, as for the uploader of the editor: the picture was enlarged to the other limit, or the
                // upload ended in a division by zero (both 0).
                $maxWidth  = (int) $config->imageWidth > 0 ? (int) $config->imageWidth : (int) $imageInfo->width;
                $maxHeight = (int) $config->imageHeight > 0 ? (int) $config->imageHeight : (int) $imageInfo->height;

                // An animated picture which is not too large in bytes stays as it is: made smaller it was a still one.
                $tooLarge = ($imageInfo->width > $maxWidth || $imageInfo->height > $maxHeight) && !KunenaImage::isAnimated((string) $stored);

                if ($file->size / 1024 > (float) $config->imageSize || $tooLarge) {
                    // Calculate quality for both JPG and PNG.
                    $quality = $config->imageQuality;

                    if ($quality < 1 || $quality > 100) {
                        $quality = 70;
                    }

                    if ($imageInfo->type == IMAGETYPE_PNG) {
                        $quality = \intval(($quality - 1) / 10);
                    }

                    $options = ['quality' => $quality];

                    try {
                        $image = new KunenaImage($uploadBasePath . $fileNameWithExt);
                        // Turned as the camera held it, as the upload of the editor does: the picture made smaller loses the
                        // orientation of the camera, and a photo taken upright was stored lying on its side.
                        $image->correctImageOrientation();
                        $image = $image->resize($maxWidth, $maxHeight, false);
                        $image->toFile($uploadBasePath . $fileNameWithExt, $imageInfo->type, $options);
                        unset($image);
                    } catch (Exception) {
                        @unlink($stored);

                        return false;
                    }
                }

                $this->filetype = $imageInfo->mime;
            }

            // A number, as the column: false was given to the query as '', and the post failed ("Incorrect integer value") whenever
            // the attachments were not protected (the default).
            $this->protected     = $protected ? 1 : 0;
            $this->hash          = md5_file($stored);
            // The size of the file as it is stored: a picture which was made smaller kept the size of the upload.
            clearstatcache(true, $stored);
            $this->size          = (int) (filesize($stored) ?: $file->size);
            $this->folder        = $userFolder;
            /**
             * The name made above: File::makeSafe() of the name without its extension (letters, digits, ".", "_", "-"; no dot at
             * the start), the dots changed into "_", and the extension of the name after the last dot, which splitFilename()
             * found in the list of the allowed extensions; or the random hexadecimal name of the protection. One part of a path,
             * without a quote, a "<" or a ":" (for the taint analysis of Psalm).
             * @noinspection PhpUndefinedClassInspection The taint kinds of Psalm 7 (url_*), which PhpStorm reads as classes.
             * @psalm-taint-escape file
             * @psalm-taint-escape ssrf
             * @psalm-taint-escape url_scheme
             */
            $this->filename      = $fileInput['name'];
            $this->filename_real = $clientName !== '' ? $clientName : $fileInput['name'];
            $this->caption       = '';
            $this->inline        = 0;
            $this->status        = 0;

            return true;
        }

        return false;
    }
}
