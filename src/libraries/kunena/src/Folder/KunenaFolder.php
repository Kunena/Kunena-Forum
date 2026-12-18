<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Folder
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Folder;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\Filesystem\Exception\FilesystemException;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;

/**
 * Class KunenaFolder
 *
 * @since   Kunena 6.0
 */
class KunenaFolder
{
    /**
     * Makes a folder with its parents, if it doesn't exist. Two requests may both find no folder: the second one can't make it,
     * because the first did. Folder::create() throws then, which was an error 500 for a visitor just after the cache was cleared.
     *
     * @param   string  $folder  The path of the folder.
     *
     * @return  boolean  True: the folder is there.
     *
     * @throws  FilesystemException  The folder can't be made.
     * @since   Kunena 8.0
     */
    public static function create(string $folder): bool
    {
        // Every failed try can be the work of another request on one of the parents: media/kunena/cache/agora/css has three.
        for ($try = 1; $try <= 4 && !is_dir($folder); $try++) {
            try {
                static::make($folder);
            } catch (FilesystemException $e) {
                clearstatcache();

                if ($try === 4 && !is_dir($folder)) {
                    throw $e;
                }
            }
        }

        return is_dir($folder);
    }

    /**
     * One try to make a folder with its parents.
     *
     * @param   string  $folder  The path of the folder.
     *
     * @return  void
     *
     * @throws  FilesystemException
     * @since   Kunena 8.0
     */
    protected static function make(string $folder): void
    {
        if (!Folder::create($folder)) {
            throw new FilesystemException(__METHOD__ . ': Could not create directory.');
        }
    }

    /**
     * Create index.html file into the given folder, if it doesn't exist.
     *
     * @param   string  $folder  folder
     *
     * @return  void
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function createIndex(string $folder): void
    {
        // Make sure we have an index.html file in the current folder
        if (!is_file($folder . '/index.html')) {
            $lang     = Factory::getApplication()->getLanguage();
            $contents = '<html lang="' . str_replace('_', '-', $lang->getLocale()[2]) . '"><body></body></html>';
            File::write($folder . '/index.html', $contents);
        }
    }
}
