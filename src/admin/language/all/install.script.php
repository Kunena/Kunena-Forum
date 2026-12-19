<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Installer
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Adapter\FileAdapter;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Table\Extension;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Kunena\Forum\Libraries\Forum\KunenaForum;

/**
 * Class pkg_kunena_languagesInstallerScript
 *
 * @since   Kunena 6.0
 */
class pkg_kunena_languagesInstallerScript
{
    /**
     * @param   FileAdapter  $parent  parent
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function uninstall($parent)
    {
        // Remove the files of all languages of the package: also those of a language which Joomla no longer has.
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('element'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('file'))
            ->where($db->quoteName('element') . ' LIKE ' . $db->quote('com\_kunena\_%'));

        foreach ($db->setQuery($query)->loadColumn() as $element) {
            $tag = substr($element, \strlen('com_kunena_'));
            $this->uninstallLanguage($tag, $tag);
        }
    }

    /**
     * @param   string                                    $type    type
     * @param   FileAdapter  $parent  parent
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function preflight($type, $parent)
    {
        if (!\in_array($type, ['install', 'update'])) {
            return true;
        }

        $app = Factory::getApplication();

        // Do not install if Kunena doesn't exist.
        if (!class_exists('Kunena\Forum\Libraries\Forum\KunenaForum') || !KunenaForum::isCompatible('8.0')) {
            $app->enqueueMessage(\sprintf('Kunena %s has not been installed, aborting!', '8.0'), 'notice');

            return false;
        }

        /*
        if (KunenaForum::isDev())
        {
            $app->enqueueMessage(sprintf('You have installed Kunena from GitHub, aborting!'), 'notice');

            return false;
        }*/

        // Get list of languages to be installed.
        $source    = $parent->getParent()->getPath('source') . '/language';
        $languages = LanguageHelper::getKnownLanguages();

        $files = $parent->manifest->files;

        foreach ($languages as $language) {
            $name   = "com_kunena_{$language['tag']}";
            $search = Folder::files($source, $name);

            if (empty($search)) {
                continue;
            }

            // Generate <file type="file" client="site" id="fi-FI">com_kunena_fi-FI_v2.0.0-BETA2-DEV2.zip</file>
            $file = $files->addChild('file', array_pop($search));
            $file->addAttribute('type', 'file');
            $file->addAttribute('client', 'site');
            $file->addAttribute('id', $name);
            echo \sprintf('Installing language %s - %s ...', $language['tag'], $language['name']) . '<br />';
        }

        if (empty($files)) {
            $app->enqueueMessage('Your site is English only. There\'s no need to install Kunena language pack.', 'notice');

            return false;
        }

        // Remove old K1.7 style language pack.
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $table = new Extension($db);
        $id    = $table->find(['type' => 'file', 'element' => "kunena_language_pack"]);

        if ($id) {
            $installer = new Installer();
            $installer->setDatabase($db);
            $installer->uninstall('file', $id);
        }

        return true;
    }

    /**
     * Method to run after an install/update/uninstall method
     *
     * @param   string                                    $type    type
     * @param   FileAdapter  $parent  parent
     *
     * @return  void
     *
     * @since   Kunena 6.2
     */
    public function postflight($type, $parent)
    {
        // The editor (CKEditor 5) has its own translations in media/kunena/core/js/ckeditor5: nothing to copy (Kunena 8.0).
    }

    /**
     * @param   string  $tag   The tag of the language, like en-GB.
     * @param   string  $name  The name of the language.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public function uninstallLanguage($tag, $name)
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $table = new Extension($db);
        $id    = $table->find(['type' => 'file', 'element' => "com_kunena_{$tag}"]);

        if (!$id) {
            return;
        }

        // Without the database the installer throws an exception, which Joomla ignores in an uninstall: every file stayed.
        $installer = new Installer();
        $installer->setDatabase($db);
        $installer->uninstall('file', $id);
    }
}
