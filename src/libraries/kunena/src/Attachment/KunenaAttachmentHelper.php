<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Attachment
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Attachment;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Filesystem\File;
use Joomla\String\StringHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use RuntimeException;

/**
 * Kunena Attachment Helper Class
 *
 * @since   Kunena 6.0
 */
abstract class KunenaAttachmentHelper
{
    /**
     * @var     KunenaAttachment[]
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * @since   Kunena 6.0
     */
    protected static array $_messages = [];

    /**
     * @var     array  Ids of the messages whose attachments were loaded by loadByMessage(), also those without attachments.
     * @since   Kunena 8.0
     */
    protected static array $_messagesLoaded = [];

    /**
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function cleanup(): bool
    {
        // Find up to 50 orphan attachments and delete them
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('a.*')
            ->from($db->quoteName('#__kunena_attachments', 'a'))
            ->leftJoin($db->quoteName('#__kunena_messages', 'm') . ' ON a.mesid = m.id')
            ->where($db->quoteName('m.id') . ' IS NULL')
            // A file of a message which is still being written has no message yet (mesid 0): it is not an orphan, the task
            // "clean.pendingattachments" removes the uploads which were never posted.
            ->where($db->quoteName('a.mesid') . ' > 0');
        $query->setLimit(50);
        $db->setQuery($query);

        try {
            $results = (array) $db->loadAssocList('id');
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        if (empty($results)) {
            return true;
        }

        foreach ($results as $result) {
            $instance = KunenaAttachment::getInstance($result['id']);
            $instance->exists(false);
            unset($instance);
        }

        $ids = implode(',', array_keys($results));
        unset($results);
        $query = $db->createQuery();
        $query->delete($db->quoteName('#__kunena_attachments'));
        $query->where($db->quoteName('id') . ' IN (' . $ids . ')');
        $db->setQuery($query);

        try {
            $db->execute();
        } catch (ExecutionFailureException $e) {
            KunenaError::displayDatabaseError($e);

            return false;
        }

        return true;
    }

    /**
     * Returns Attachment object.
     *
     * @param   KunenaAttachment|int|null  $identifier  The attachment to load - Can be only an integer.
     * @param   bool                       $reload      reloaded
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function get($identifier = null, $reload = false): KunenaAttachment
    {
        if ($identifier instanceof KunenaAttachment) {
            return $identifier;
        }

        $id = (int) $identifier;

        if ($id < 1) {
            return new KunenaAttachment();
        }

        if (empty(self::$_instances[$id])) {
            $instance = new KunenaAttachment();

            // Only load messages which haven't been preloaded before (including missing ones).
            $instance->load(!\array_key_exists($id, self::$_instances) ? $id : null);
            $instance->id          = $id;
            self::$_instances[$id] = $instance;
        } elseif ($reload) {
            self::$_instances[$id]->load();
        }

        return self::$_instances[$id];
    }

    /**
     * The name of an uploaded file as it may be shown and stored as the "real" name: only the name of the file, never
     * the folders which the browser (or an attacker) has put in front of it, and without control characters.
     *
     * @param   mixed    $name       The name from the upload.
     * @param   integer  $maxLength  The most characters (the column of the real name has 190).
     *
     * @return  string  Empty when there is no usable name.
     *
     * @since   Kunena 8.0
     */
    public static function getClientFilename($name, int $maxLength = 190): string
    {
        $name = \is_string($name) ? $name : '';

        // No control characters, and never a folder: only the last part of the path the browser has sent.
        $name = preg_replace('/[\x00-\x1f\x7f]+/', '', $name) ?? '';
        $name = trim(basename(str_replace('\\', '/', $name)));

        if ($name === '.' || $name === '..') {
            return '';
        }

        // A longer name keeps its extension: a file which was downloaded without it did not open.
        if (mb_strlen($name, 'UTF-8') > $maxLength) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $extension = $extension !== '' && mb_strlen($extension, 'UTF-8') < 20 ? '.' . $extension : '';
            $name      = mb_substr($name, 0, $maxLength - mb_strlen($extension, 'UTF-8'), 'UTF-8') . $extension;
        }

        return $name;
    }

    /**
     * Find filename which isn't already taken in the filesystem.
     *
     * @param   string     $folder     Relative path from JPATH_ROOT.
     * @param   string     $basename   Filename without extension.
     * @param   string     $extension  File extension.
     * @param   bool|null  $protected  True to randomize the filename. If not given, uses Kunena configuration setting.
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public static function getAvailableFilename(string $folder, string $basename, string $extension, $protected = null): string
    {
        $protected ??= (bool) KunenaConfig::getInstance()->attachmentProtection;

        if ($protected) {
            // Ignore proposed filename and return totally random and unique name without file extension.
            do {
                $name = bin2hex(random_bytes(16));
            } while (file_exists(JPATH_ROOT . "/$folder/$name"));

            return $name;
        }

        // Let's find out if we need to rename the filename.
        $basename  = preg_replace('/[[:space:]]/', '', File::makeSafe($basename));
        $extension = trim($extension, '.');

        // Only the last dot starts the extension: a name as x.php.txt is run as a script by some web servers.
        $basename = str_replace('.', '_', $basename);

        // A name of more than 255 characters (with the date and the extension) can not be written.
        $basename = StringHelper::substr($basename, 0, 100);

        if (empty($basename)) {
            $basename = 'file_' . bin2hex(random_bytes(4));
        }

        $newName = "{$basename}.{$extension}";
        $date    = date('Y-m-d');

        // Rename file if there is already one with the same name
        if (file_exists(JPATH_ROOT . "/{$folder}/{$newName}")) {
            $newName = "{$basename}_{$date}.{$extension}";

            for ($i = 2; file_exists(JPATH_ROOT . "/{$folder}/{$newName}"); $i++) {
                $newName = "{$basename}_{$date}-{$i}.{$extension}";
            }
        }

        return $newName;
    }

    /**
     * @param   bool|array|int  $ids        ids
     * @param   string          $authorise  authorise
     *
     * @return  KunenaAttachment[]
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getById($ids = false, $authorise = 'read'): array
    {
        if ($ids === false) {
            return self::$_instances;
        }

        if (\is_array($ids)) {
            $ids = array_unique($ids);
        } else {
            $ids = [$ids];
        }

        if (empty($ids)) {
            return [];
        }

        self::loadById($ids);

        $list = [];

        foreach ($ids as $id) {
            if (!empty(self::$_instances [$id]) && self::$_instances [$id]->isAuthorised($authorise)) {
                $list [$id] = self::$_instances [$id];
            }
        }

        return $list;
    }

    /**
     * @param   bool|array|int  $ids        ids
     * @param   string          $authorise  authorise
     *
     * @return  KunenaAttachment[]
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getByMessage($ids = false, $authorise = 'read'): array
    {
        if ($ids === false) {
            return self::$_instances;
        }

        if (\is_array($ids)) {
            $ids2 = [];

            foreach ($ids as $id) {
                if ($id instanceof KunenaMessage) {
                    $id = $id->id;
                }

                $ids2[(int) $id] = (int) $id;
            }

            $ids = $ids2;
        } else {
            $ids = [$ids];
        }

        if (empty($ids)) {
            return [];
        }

        self::loadByMessage($ids);

        $list = [];

        foreach ($ids as $id) {
            if (!empty(self::$_messages [$id])) {
                foreach (self::$_messages [$id] as $instance) {
                    if ($instance->isAuthorised($authorise)) {
                        $list [$instance->id] = $instance;
                    }
                }
            }
        }

        return $list;
    }

    /**
     * @param   mixed  $user    user
     * @param   array  $params  params
     *
     * @return  KunenaAttachment[]
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getByUserid($user, array $params): array
    {
        if (empty($params['orderby'])) {
            $params['orderby'] = 'desc';
        }

        if (empty($params['limit'])) {
            $params['limit'] = '';
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();

        if ($params['mesid'] == '0') {
            $query->where($db->quoteName('mesid') . '=' . $db->quote('0'));
        }

        if ($params['file'] == '1' && $params['image'] != '1') {
            $query->where($db->quoteName('filetype') . '=' . $db->quote(''));
        } elseif ($params['image'] == '1' && $params['file'] != '1') {
            $query->where($db->quoteName('filetype') . '!=' . $db->quote(''));
        }

        if ($params['orderby'] == 'desc') {
            $orderby = ' DESC';
        } else {
            $orderby = ' ASC';
        }

        $query->select('*')
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('userid') . ' = ' . $db->quote($user->userid))
            ->order($db->escape('id' . $orderby));
        $query->setLimit($params['limit']);
        $db->setQuery($query);

        $results = [];

        try {
            $results = $db->loadObjectList('id');
        } catch (RuntimeException $e) {
            KunenaError::displayDatabaseError($e);
        }

        $list = [];

        if (!empty($results)) {
            foreach ($results as $result) {
                if (!isset(self::$_instances[$result->id])) {
                    $instance                               = self::get($result->id);
                    self::$_instances[$result->id]          = $instance;
                }

                $list[] = self::$_instances[$result->id];
            }
        }

        unset($results);

        return $list;
    }

    /**
     * The types of files for the form of a new topic, whose category can still be chosen: those of its category, else of the first category
     * in which the user may start a topic and upload. The upload itself asks the right in the chosen category.
     *
     * @param   mixed  $category  The category of the form.
     * @param   mixed  $user      The user, null for the current one.
     *
     * @return  array|boolean  False when he may upload nowhere.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function getExtensionsForNewTopic($category, $user = null)
    {
        $types = self::getExtensions($category, $user);
        $user  = KunenaUserHelper::get($user);

        // Only the rights of moderators and administrators differ by category.
        if ($types !== false || !$user->exists()) {
            return $types;
        }

        foreach (KunenaCategoryHelper::getCategories(false, false, 'none') as $other) {
            if ($user->isModerator($other) && $other->isAuthorised('topic.create', $user) && ($types = self::getExtensions($other, $user)) !== false) {
                return $types;
            }
        }

        return false;
    }

    /**
     * @param   mixed  $category  category
     * @param   mixed  $user      user
     *
     * @return  array|boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getExtensions($category, $user = null)
    {
        $imageTypes = self::getImageExtensions($category, $user);
        $fileTypes  = self::getFileExtensions($category, $user);

        if ($imageTypes === false && $fileTypes === false) {
            return false;
        }

        // False when the user may upload only one of the two: as an array it is an empty type, a stray comma in the list of the form.
        return array_merge($imageTypes ?: [], $fileTypes ?: []);
    }

    /**
     * @param   mixed  $category  category
     * @param   mixed  $user      user
     *
     * @return  array|boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getFileExtensions($category = null, $user = null)
    {
        $category = KunenaCategoryHelper::get($category);
        $user     = KunenaUserHelper::get($user);
        $config   = KunenaFactory::getConfig();
        $types    = array_values(array_filter(array_map(trim(...), explode(',', $config->fileTypes)), strlen(...)));

        // Check if attachments are allowed at all
        if (!$config->fileUpload) {
            return false;
        }

        if ($config->fileUpload == 'everybody') {
            return $types;
        }

        // From here on only the registered users
        if (!$user->exists()) {
            return false;
        }

        if ($config->fileUpload == 'registered') {
            return $types;
        }

        // From here on only the moderators
        if (!$user->isModerator($category)) {
            return false;
        }

        if ($config->fileUpload == 'moderator') {
            return $types;
        }

        // From here on only the administrators
        if (!$user->isAdmin($category)) {
            return false;
        }

        if ($config->fileUpload == 'admin') {
            return $types;
        }

        return false;
    }

    /**
     * @param   mixed  $category  category
     * @param   mixed  $user      user
     *
     * @return  array|boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getImageExtensions($category = null, $user = null)
    {
        if ($category !== null) {
            $category = KunenaCategoryHelper::get($category);
        }

        $user   = KunenaUserHelper::get($user);
        $config = KunenaFactory::getConfig();
        $types  = array_values(array_filter(array_map(trim(...), explode(',', $config->imageTypes)), strlen(...)));

        // Check if attachments are allowed at all
        if (!$config->imageUpload) {
            return false;
        }

        if ($config->imageUpload == 'everybody') {
            return $types;
        }

        // From here on only the registered users
        if (!$user->exists()) {
            return false;
        }

        if ($config->imageUpload == 'registered') {
            return $types;
        }

        // From here on only the moderators
        if (!$user->isModerator($category)) {
            return false;
        }

        if ($config->imageUpload == 'moderator') {
            return $types;
        }

        // From here on only the administrators
        if (!$user->isAdmin($category)) {
            return false;
        }

        if ($config->imageUpload == 'admin') {
            return $types;
        }

        return false;
    }

    /**
     * Get the number of the attachments in the message
     *
     * @param   bool|string  $ids  ids
     *
     * @return  KunenaAttachment[]
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getNumberAttachments($ids = false): array
    {
        $ids = [$ids];

        self::loadByMessage($ids);

        $list = [];

        foreach ($ids as $id) {
            if (!empty(self::$_messages [$id])) {
                $list = self::$_messages [$id];
            }
        }

        return $list;
    }

    /**
     * Load the total count of attachments
     *
     * @return bool|null
     *
     * @throws Exception
     * @since   Kunena 5.1
     */
    public static function getTotalAttachments(): ?int
    {
        $attachments = null;

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query
            ->select('COUNT(*)')
            ->from($db->quoteName('#__kunena_attachments'));
        $db->setQuery($query);

        try {
            $attachments = $db->loadResult();
        } catch (RuntimeException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $attachments !== null ? (int) $attachments : null;
    }

    /**
     * Give the files of the private attachments which still have the name of their upload a name which nobody can guess (the save
     * of the attachment renames the file): without the protection of the attachments the site serves their folder. The files of
     * the anonymous messages too: the name of the upload in the folder of a user told who wrote the message.
     *
     * @return  integer  The number of the renamed files.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function hidePrivateFiles(): int
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__kunena_attachments', 'a'))
            ->leftJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('a.mesid'))
            ->where('((' . $db->quoteName('a.protected') . ' & ' . KunenaAttachment::PROTECTION_PRIVATE . ') > 0 OR ('
                . $db->quoteName('a.userid') . ' > 0 AND ' . $db->quoteName('m.userid') . ' = 0))')
            ->where('NOT ' . $db->quoteName('a.filename') . ' REGEXP ' . $db->quote('^[0-9a-f]{32}$'));
        $db->setQuery($query);

        $renamed = 0;

        foreach (self::getById(array_map(intval(...), (array) $db->loadColumn()), 'none') as $attachment) {
            $before = (string) $attachment->filename;

            // A row which cannot be saved (its message is gone) keeps its file: it does not stop the upgrade for the others.
            try {
                if ($attachment->save() && $attachment->filename !== $before) {
                    $renamed++;
                }
            } catch (Exception) {
                continue;
            }
        }

        return $renamed;
    }

    /**
     * Check if mime type is image.
     *
     * @param   string  $mime  mime
     *
     * @return  boolean  True if mime is image.
     *
     * @since   Kunena 4.0
     */
    public function isImageMime(string $mime): bool
    {
        return stripos($mime, 'image/') !== false;
    }

    /**
     * @param   array  $ids  ids
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected static function loadById(array $ids): void
    {
        foreach ($ids as $i => $id) {
            if (!\is_scalar($id) || isset(self::$_instances [$id])) {
                unset($ids[$i]);
            }
        }

        if (empty($ids)) {
            return;
        }

        // The ids come from a request or from a list of messages: only whole numbers go into the query.
        $idlist = implode(',', array_unique(array_map(intval(...), array_filter($ids, is_scalar(...)))));

        if ($idlist === '') {
            return;
        }

        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('id') . ' IN (' . $idlist . ')');
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadObjectList('id');
        } catch (RuntimeException $e) {
            KunenaError::displayDatabaseError($e);
        }

        self::getFromRows($results);

        foreach ($ids as $id) {
            if (!isset($results[$id])) {
                self::$_instances[$id] = null;
            }
        }

        unset($results);
    }

    /**
     * The attachments of rows which were already read from the database (a finder selects them): the rows become the
     * attachments, get() would read each of them again with a query of its own. An attachment which is already loaded is kept.
     *
     * @param   array  $rows  The rows of #__kunena_attachments (objects or arrays), by id or not.
     *
     * @return  KunenaAttachment[]  The attachments, by id, in the order of the rows.
     *
     * @since   Kunena 8.0
     */
    public static function getFromRows(array $rows): array
    {
        $list = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $id  = (int) ($row['id'] ?? 0);

            if ($id < 1) {
                continue;
            }

            if (empty(self::$_instances[$id])) {
                $instance = new KunenaAttachment($row);
                $instance->exists(true);

                self::$_instances[$id] = $instance;
            }

            // In the list of its message also when it was loaded before (by its id, or as a new upload which has its message now):
            // the list of the message had only the files loaded here first.
            $instance                                     = self::$_instances[$id];
            self::$_messages[(int) $instance->mesid][$id] = $instance;

            $list[$id] = $instance;
        }

        return $list;
    }

    /**
     * @param   array  $ids  ids
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected static function loadByMessage(array $ids): void
    {
        foreach ($ids as $i => $id) {
            $id = \intval($id);

            // A message without attachments has an empty list: remember that it was loaded, or its query runs again and again. Only
            // a message whose files were all read is skipped: one file of it loaded by its id made the list of the message that file
            // alone (an edit counted one file against the limit of the attachments, a delete left the others).
            if (isset(self::$_messagesLoaded[$id])) {
                unset($ids[$i]);
            }

            if (!$id) {
                unset($ids[$i]);
            }
        }

        if (empty($ids)) {
            return;
        }

        // The ids come from a request or from a list of messages: only whole numbers go into the query.
        $idlist = implode(',', array_unique(array_map(intval(...), array_filter($ids, is_scalar(...)))));

        if ($idlist === '') {
            return;
        }

        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('mesid') . ' IN (' . $idlist . ')');
        $db->setQuery($query);

        $results = [];

        try {
            $results = (array) $db->loadObjectList('id');
        } catch (RuntimeException $e) {
            KunenaError::displayDatabaseError($e);
        }

        // The list of each message is made again from its rows, in their order (a file of it loaded before by its id is in them).
        foreach ($ids as $mesid) {
            self::$_messagesLoaded[$mesid] = true;
            self::$_messages [$mesid]      = [];
        }

        // The rows have every column of the attachments: they become the attachments (get() would read each one again).
        self::getFromRows($results);

        unset($results);
    }

    /**
     * This function shortens long file names for display purposes.
     * The first 8 characters of the filename, followed by three dots
     * and the last 5 character of the filename.
     *
     * @param   string  $filename  Filename to be shortened.
     * @param   int     $front     front
     * @param   int     $back      back
     * @param   string  $filler    filler
     *
     * @return  string
     *
     * @since   Kunena 6.0
     */
    public static function shortenFilename(string $filename, $front = 10, $back = 8, $filler = '...')
    {
        $len = mb_strlen($filename);

        if ($len > ($front + \strlen($filler) + $back)) {
            // In characters, as the length: a cut in bytes fell inside a character of a name which is not in ASCII (invalid UTF-8,
            // which the escaping of the page made an empty name).
            $output = mb_substr($filename, 0, $front) . $filler . mb_substr($filename, $len - $back, $back);
        } else {
            $output = $filename;
        }

        return $output;
    }

    /**
     * Sort the attachments of a message, the array keys (attachment ids) are kept.
     *
     * @param   KunenaAttachment[]  $attachments  The attachments.
     * @param   string              $by           Order by id (order of uploading), date (last change of the file), name, size or type.
     * @param   string              $direction    asc or desc.
     *
     * @return  KunenaAttachment[]
     *
     * @since   Kunena 8.0
     */
    public static function sort(array $attachments, string $by = 'id', string $direction = 'asc'): array
    {
        if (\count($attachments) < 2) {
            return $attachments;
        }

        $dates = [];

        if ($by === 'date') {
            foreach ($attachments as $id => $attachment) {
                $path        = $attachment->getPath();
                $dates[$id]  = $path ? (int) filemtime($path) : 0;
            }
        }

        uasort(
            $attachments,
            static function ($a, $b) use ($by, $dates): int {
                switch ($by) {
                    case 'date':
                        $result = ($dates[$a->id] ?? 0) <=> ($dates[$b->id] ?? 0);
                        break;
                    case 'name':
                        $result = strnatcasecmp($a->getFilename(false), $b->getFilename(false));
                        break;
                    case 'size':
                        $result = (int) $a->size <=> (int) $b->size;
                        break;
                    case 'type':
                        // Group by file type (image/png, application/pdf, ...) and sort by name inside a type.
                        $result = strcasecmp((string) $a->filetype, (string) $b->filetype)
                            ?: strnatcasecmp($a->getFilename(false), $b->getFilename(false));
                        break;
                    default:
                        $result = 0;
                }

                // The id keeps equal attachments in the order they were uploaded.
                return $result ?: ((int) $a->id <=> (int) $b->id);
            }
        );

        return strtolower($direction) === 'desc' ? array_reverse($attachments, true) : $attachments;
    }

    /**
     * Delete a file, for the tools of the backend. The file of a message goes through the message, as in the other removals: it is counted off
     * its topic (the paperclip of the lists stayed), and its tag leaves the text (it showed the bare name of the file).
     *
     * @param   KunenaAttachment  $attachment  The file.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function deleteWithTag(KunenaAttachment $attachment): bool
    {
        if (!$attachment->exists()) {
            return false;
        }

        $message = $attachment->getMessage();

        // An upload of no message: only the file goes.
        if (!$message->exists()) {
            return $attachment->delete();
        }

        $before = $message->message;

        try {
            $message->removeAttachments([(int) $attachment->id]);
            $text = $attachment->removeBBCodeInMessage($message->message);

            if (!empty($text) && $attachment->inline) {
                $message->message = $text;
            }

            return $message->save();
        } catch (Exception $e) {
            // A message which has nothing but the file cannot be saved without it: the file goes, the message stays as it is.
            $message->message = $before;

            return $attachment->exists() ? $attachment->delete() : throw $e;
        }
    }

    /**
     * Deletes attachments with their files at once. The files go with their object, else at the end of the request: a request which is
     * cut off left the files of the removed rows on the server, without a row which names them.
     *
     * @param   int[]  $ids  The ids of the attachments.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public static function deleteNow(array $ids): void
    {
        foreach (self::getById($ids, 'none') as $attachment) {
            $attachment->delete();
        }

        // The last references to them.
        unset($attachment);
        self::$_instances      = array_diff_key(self::$_instances, array_flip($ids));
        self::$_messages       = [];
        self::$_messagesLoaded = [];
    }
}
