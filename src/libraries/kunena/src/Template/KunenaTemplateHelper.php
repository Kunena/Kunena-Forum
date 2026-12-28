<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Template
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Template;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\Folder;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use stdClass;

/**
 * Kunena Template Helper Class
 *
 * @since  Kunena 2.0
 */
abstract class KunenaTemplateHelper
{
    /**
     * @var     array
     * @since   Kunena 6.0
     */
    protected static mixed $_instances = [];

    /**
     * May the user install and remove templates? A template is code (PHP files), like an extension: the user needs the right
     * of Joomla to install extensions, not only the right to manage the forum.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function canInstall(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        return $user && $user->authorise('core.manage', 'com_installer');
    }

    /**
     * May the user change the files of a template (its SCSS and CSS) or put back its settings? Who may install templates, and the
     * administrators of Kunena: the right to manage the forum is given to people who run it.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function canChangeFiles(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        return self::canInstall() || ($user && $user->authorise('core.admin', 'com_kunena'));
    }

    /**
     * isDefault
     *
     * @param   string  $template  template
     *
     * @return  integer
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public static function isDefault(string $template): int
    {
        $config         = KunenaFactory::getConfig();
        $defaultemplate = (string) $config->template;

        // Whatever the case: on Windows and macOS "Agora" is the folder of the template agora (the uninstall of "Agora" deleted the
        // template in use).
        return strtolower($defaultemplate) === strtolower($template) ? 1 : 0;
    }

    /**
     * parseKunenaInstallFile
     *
     * @param   string  $path  path
     *
     * @return  boolean|stdClass
     *
     * @since   Kunena 6.0
     */
    public static function parseKunenaInstallFile(string $path)
    {
        // The path of a template of the folder of the templates: the callers check the name (isSafeTemplateName(), the list of
        // the folders) (psalm.xml, TaintedSSRF and TaintedFile).
        $xml = simplexml_load_string((string) file_get_contents($path));

        if (!$xml || $xml->getName() != 'kinstall') {
            return false;
        }

        $data               = new stdClass();
        $data->name         = (string) $xml->name;

        if ($xml->targetversion->attributes() !== null) {
            $data->targetversion = (string) $xml->targetversion->attributes()->version;
        }

        $data->type         = (string) $xml->attributes()->type;
        $data->creationdate = (string) $xml->creationDate;
        $data->author       = (string) $xml->author;
        $data->copyright    = (string) $xml->copyright;
        $data->authorEmail  = (string) $xml->authorEmail;
        $data->authorUrl    = (string) $xml->authorUrl;
        $data->version      = (string) $xml->version;
        $data->description  = (string) $xml->description;
        $data->thumbnail    = (string) $xml->thumbnail;
        $data->kversion     = (string) $xml->attributes()->version;

        if ($data->version == '@kunenaversion@') {
            $data->version = KunenaForum::version();
        }

        if ($data->creationdate == '@kunenaversiondate@') {
            $data->creationdate = KunenaForum::versionDate();
        }

        if (!$data->version) {
            $data->version = Text::_('Unknown');
        }

        if (!$data->creationdate) {
            $data->creationdate = Text::_('Unknown');
        }

        if (!$data->author) {
            $data->author = Text::_('Unknown');
        }

        return $data;
    }

    /**
     * @param   string  $templateDir      template dir
     * @param   string  $templateBaseDir  template basedir
     *
     * @return  boolean|stdClass
     *
     * @since   Kunena 6.0
     */
    public static function parseXmlFile(string $templateDir, $templateBaseDir = null)
    {
        // Check if the xml file exists
        if (!$templateBaseDir) {
            $templateBaseDir = KPATH_SITE . '/template';
        }

        if (!is_file($templateBaseDir . '/' . $templateDir . '/config/template.xml')) {
            return false;
        }

        $data = self::parseKunenaInstallFile($templateBaseDir . '/' . $templateDir . '/config/template.xml');

        if (!$data || $data->type != 'kunena-template') {
            return false;
        }

        $data->sourcedir = basename($templateDir);
        $data->directory = basename($templateDir);

        return $data;
    }

    /**
     * parseXmlFiles
     *
     * @param   string|null  $templateBaseDir  template
     *
     * @return  array
     *
     * @since   Kunena 6.0
     */
    public static function parseXmlFiles($templateBaseDir = null): array
    {
        // Read the template folder to find templates
        if (!$templateBaseDir) {
            $templateBaseDir = KPATH_SITE . '/template';
        }

        $data = self::parseXmlFile('', $templateBaseDir);

        if ($data) {
            // Guess template folder.
            $data->directory = preg_replace('/[^a-z0-9_]/', '', preg_replace('/\s+/', '_', strtolower($data->name)));

            if (!$data->directory) {
                return [];
            }

            // Template found from the root (folder cannot contain more than one template)
            return ['' => $data];
        }

        $templateDirs = Folder::folders($templateBaseDir);
        $rows         = [];

        // Check that the directory contains an xml file
        foreach ($templateDirs as $templateDir) {
            $data = self::parseXmlFile($templateDir, $templateBaseDir);

            if ($data) {
                $rows[$templateDir] = $data;
            }
        }

        ksort($rows);

        return $rows;
    }

    /**
     * Check with the field targetversion in xml file of template zip if it's compatible with kunena
     *
     * @param   string $targetversion The versions of Kunena compatible with the template
     *
     * @return boolean
     * @since Kunena 5.2
     */
    public static function templateIsKunenaCompatible($targetversion = null): bool
    {
        if ($targetversion === null) {
            return false;
        }

        // Validate that the template version is allowed
        if (preg_match('/^' . $targetversion . '/', KunenaForum::version())) {
            return true;
        }

        return false;
    }
}
