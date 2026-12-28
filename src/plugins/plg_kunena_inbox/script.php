<?php

/**
 * Kunena Package
 *
 * @package        Kunena.Package
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

\defined('_JEXEC') or die();

use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\Filesystem\Folder;

/**
 * The installer script of the inbox.
 *
 * @since Kunena 8.0
 */
class plgKunenaInboxInstallerScript extends InstallerScript // phpcs:ignore PSR1.Classes.ClassDeclaration.MissingNamespace, Squiz.Classes.ValidClassName.NotPascalCase
{
    /**
     * The extension name. This should be set in the installer script.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $extension = 'plg_kunena_inbox';

    /**
     * The files of the private messages go with their tables (sql/uninstall.mysql.utf8.sql): nothing on the site knew them any more, and they stayed on the
     * server.
     *
     * @param   InstallerAdapter  $parent  The class calling this method
     *
     * @return  boolean  True, also when a file stays: the plugin is removed.
     *
     * @since   Kunena 8.0
     */
    public function uninstall($parent): bool
    {
        $folder = JPATH_ROOT . '/media/kunena/inbox';

        try {
            if (is_dir($folder)) {
                Folder::delete($folder);
            }
        } catch (Throwable) {
            // A file which the server does not let go is no reason to keep the plugin.
        }

        return true;
    }
}
