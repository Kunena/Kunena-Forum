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
use Joomla\Filesystem\File;
use Joomla\Database\Exception\ExecutionFailureException;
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
     * Format a filename for a Content-Disposition header.
     *
     * @param   string  $filename  The original filename.
     *
     * @return  string  Filename parameters with an ASCII fallback.
     *
     * @since   Kunena 7.1
     */
    public static function getContentDispositionFilename(string $filename): string
    {
        $filename = str_replace(['/', '\\'], '_', $filename);
        $filename = preg_replace('/[\x00-\x1f\x7f]/', '', $filename);
        $filename = $filename !== '' ? $filename : 'attachment';
        $fallback = preg_replace('/[^\x20-\x7e]|["%]/', '_', $filename);
        $params   = 'filename="' . $fallback . '"';

        if (preg_match('//u', $filename)) {
            $params .= "; filename*=UTF-8''" . rawurlencode($filename);
        }

        return $params;
    }

    /**
     * @var     KunenaAttachment[]
     * @since   Kunena 6.0
     */
    protected static $_instances = [];

    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static $_messages = [];

    /**
     * @param   bool|array|int  $ids        ids
     * @param   string          $authorise  authorise
     *
     * @return  KunenaAttachment[]
     *
     * @throws  Exception
     * @throws  null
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
     * @param   array  $ids  ids
     *
     * @return  void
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
        $idlist = implode(',', array_unique(array_map('intval', array_filter($ids, 'is_scalar'))));

        if ($idlist === '') {
            return;
        }

        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('id') . ' IN (' . $idlist . ')');
        $db->setQuery($query);

        try {
            $results = (array) $db->loadObjectList('id');
        } catch (RuntimeException $e) {
            KunenaError::displayDatabaseError($e);
        }

        foreach ($ids as $id) {
            if (isset($results[$id])) {
                $instance                               = self::get($id);
                self::$_instances[$id]                  = $instance;
                self::$_messages[$instance->mesid][$id] = $instance;
            } else {
                self::$_instances[$id] = null;
            }
        }

        unset($results);
    }

    /**
     * Returns Attachment object.
     *
     * @param   int   $identifier  The attachment to load - Can be only an integer.
     * @param   bool  $reload      reloaded
     *
     * @return  KunenaAttachment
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
     * @param   array  $ids  ids
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected static function loadByMessage(array $ids): void
    {
        foreach ($ids as $i => $id) {
            $id = \intval($id);

            if (!empty(self::$_messages[$id])) {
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
        $idlist = implode(',', array_unique(array_map('intval', array_filter($ids, 'is_scalar'))));

        if ($idlist === '') {
            return;
        }

        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->createQuery();
        $query->select('*')
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('mesid') . ' IN (' . $idlist . ')');
        $db->setQuery($query);

        try {
            $results = (array) $db->loadObjectList('id');
        } catch (RuntimeException $e) {
            KunenaError::displayDatabaseError($e);
        }

        foreach ($ids as $mesid) {
            if (!isset(self::$_messages [$mesid])) {
                self::$_messages [$mesid] = [];
            }
        }

        if (!empty($results)) {
            foreach ($results as $id => $instance) {
                $instance                                = self::get($id);
                self::$_instances [$id]                  = $instance;
                self::$_messages [$instance->mesid][$id] = $instance;
            }
        }

        unset($results);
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
     * The name of an uploaded file as it may be shown and stored as the "real" name: only the name of the file, never
     * the folders which the browser (or an attacker) has put in front of it, and without control characters.
     *
     * @param   mixed    $name       The name from the upload.
     * @param   integer  $maxLength  The most characters.
     *
     * @return  string  Empty when there is no usable name.
     *
     * @since   Kunena 7.1
     */
    public static function getClientFilename($name, int $maxLength = 255): string
    {
        $name = \is_string($name) ? $name : '';

        // No control characters, and never a folder: only the last part of the path the browser has sent.
        $name = preg_replace('/[\x00-\x1f\x7f]+/', '', $name) ?? '';
        $name = trim(basename(str_replace('\\', '/', $name)));

        if ($name === '.' || $name === '..') {
            return '';
        }

        return mb_substr($name, 0, $maxLength, 'UTF-8');
    }

    /**
     * Find filename which isn't already taken in the filesystem.
     *
     * @param   string  $folder     Relative path from JPATH_ROOT.
     * @param   string  $basename   Filename without extension.
     * @param   string  $extension  File extension.
     * @param   null    $protected  True to randomize the filename. If not given, uses Kunena configuration setting.
     *
     * @return  string
     *
     * @throws Exception
     * @since   Kunena 4.0
     */
    public static function getAvailableFilename(string $folder, string $basename, string $extension, $protected = null): string
    {
        if (\is_null($protected)) {
            $protected = (bool) KunenaConfig::getInstance()->attachmentProtection;
        }

        if ($protected) {
            // Ignore proposed filename and return totally random and unique name without file extension.
            do {
                $name = bin2hex(random_bytes(16));
            } while (file_exists(JPATH_ROOT . "/$folder/$name"));

            return $name;
        }

        // Lets find out if we need to rename the filename.
        $basename  = preg_replace('/[[:space:]]/', '', File::makeSafe($basename));
        $extension = trim($extension, '.');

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
     * @param   mixed  $category  category
     * @param   null   $user      user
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

        return (array) array_merge((array) $imageTypes, (array) $fileTypes);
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
        $types  = explode(',', $config->imageTypes);

        foreach ($types as &$type) {
            $type = trim($type);

            if (empty($type)) {
                unset($type);
            }
        }

        // Check if attachments are allowed at all
        if (!$config->imageUpload) {
            return false;
        }

        if ($config->imageUpload == 'everybody') {
            return $types;
        }

        // For now on we only allow registered users
        if (!$user->exists()) {
            return false;
        }

        if ($config->imageUpload == 'registered') {
            return $types;
        }

        // For now on we only allow moderators
        if (!$user->isModerator($category)) {
            return false;
        }

        if ($config->imageUpload == 'moderator') {
            return $types;
        }

        // For now on we only allow administrators
        if (!$user->isAdmin($category)) {
            return false;
        }

        if ($config->imageUpload == 'admin') {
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
    public static function getFileExtensions($category = null, $user = null)
    {
        $category = KunenaCategoryHelper::get($category);
        $user     = KunenaUserHelper::get($user);
        $config   = KunenaFactory::getConfig();
        $types    = explode(',', $config->fileTypes);

        foreach ($types as &$type) {
            $type = trim($type);

            if (empty($type)) {
                unset($type);
            }
        }

        // Check if attachments are allowed at all
        if (!$config->fileUpload) {
            return false;
        }

        if ($config->fileUpload == 'everybody') {
            return $types;
        }

        // For now on we only allow registered users
        if (!$user->exists()) {
            return false;
        }

        if ($config->fileUpload == 'registered') {
            return $types;
        }

        // For now on we only allow moderators
        if (!$user->isModerator($category)) {
            return false;
        }

        if ($config->fileUpload == 'moderator') {
            return $types;
        }

        // For now on we only allow administrators
        if (!$user->isAdmin($category)) {
            return false;
        }

        if ($config->fileUpload == 'admin') {
            return $types;
        }

        return false;
    }

    /**
     * The number of files of a user which wait for a message, without the old ones which the clean-up may remove (a forum on which the
     * task does not run would stop the uploads of the user for ever).
     *
     * @param   integer  $userid  The user, 0 for the guests.
     * @param   integer  $limit   No more than this number is counted.
     *
     * @return  integer
     *
     * @since   Kunena 7.1
     */
    public static function countPending(int $userid, int $limit): int
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery()
            ->select($db->quoteName(['folder', 'filename']))
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('userid') . ' = ' . $userid)
            ->where($db->quoteName('mesid') . ' = 0')
            ->order($db->quoteName('id') . ' DESC')
            ->setLimit($limit);
        $count = 0;

        foreach ((array) $db->setQuery($query)->loadObjectList() as $file) {
            $path = JPATH_ROOT . "/{$file->folder}/{$file->filename}";

            if (!KunenaPendingAttachment::mayRemove(is_file($path) ? (int) filemtime($path) : null, time())) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return bool
     *
     * @since   Kunena 6.0
     * @throws \Exception
     */
    public static function cleanup(): bool
    {
        // Find up to 50 orphan attachments and delete them
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('a.*')
            ->from($db->quoteName('#__kunena_attachments', 'a'))
            ->leftJoin($db->quoteName('#__kunena_messages', 'm') . ' ON a.mesid = m.id')
            ->where($db->quoteName('m.id') . ' IS NULL');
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
        $query->where($db->quoteName('id') . 'IN (' . $ids . ')');            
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
            $output = substr($filename, 0, $front) . $filler . substr($filename, $len - $back, $back);
        } else {
            $output = $filename;
        }

        return $output;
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
        } else {
            
        } 

        if ($params['orderby'] == 'desc') {
            $orderby = ' DESC';
        } else {
            $orderby = ' ASC';
        }
        
        $query->select('*')
            ->from($db->quoteName('#__kunena_attachments'))
            ->where($db->quoteName('userid') . ' = ' . $db->quote($user->userid))            
            ->order($db->quoteName('id') . $orderby);
        $query->setLimit($params['limit']);
        $db->setQuery($query);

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
     * Load the total count of attachments
     *
     * @return bool|null
     *
     * @throws \Exception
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

        return $attachments;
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
     * Give the files of the anonymous messages which still have the name of their upload a name which nobody can guess (the save
     * of the attachment renames the file): the name of the upload in the folder of a user told who wrote the message.
     *
     * @return  integer  The number of the renamed files.
     *
     * @throws  Exception
     * @since   Kunena 7.1.4
     */
    public static function hideAnonymousFiles(): int
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__kunena_attachments', 'a'))
            ->innerJoin($db->quoteName('#__kunena_messages', 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('a.mesid'))
            ->where($db->quoteName('a.userid') . ' > 0')
            ->where($db->quoteName('m.userid') . ' = 0')
            ->where('NOT ' . $db->quoteName('a.filename') . ' REGEXP ' . $db->quote('^[0-9a-f]{32}$'));
        $db->setQuery($query);

        $renamed = 0;

        foreach (self::getById(array_map('intval', (array) $db->loadColumn()), 'none') as $attachment) {
            $before = (string) $attachment->filename;

            // A row which cannot be saved (its file is gone) does not stop the upgrade for the others.
            try {
                if ($attachment->save() && $attachment->filename !== $before) {
                    $renamed++;
                }
            } catch (Exception $e) {
                continue;
            }
        }

        return $renamed;
    }
}
