<?php

/**
 * Kunena Component
 *
 * @package        Kunena.Framework
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Factory;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\ApiApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaActivity;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\Integration\KunenaProfile;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\Session\KunenaSession;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use KunenaAdminTemplate;
use RuntimeException;

/**
 * Class KunenaFactory
 *
 * @since   Kunena 6.0
 */
abstract class KunenaFactory
{
    /**
     * @var     void
     * @since   Kunena 6.0
     */
    public static mixed $session = null;

    /**
     * Get Kunena activity integration object
     *
     * Returns the global {@link Activity} object, only creating it if it doesn't already exist.
     *
     * @return  KunenaActivity
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getActivityIntegration(): KunenaActivity
    {
        return KunenaActivity::getInstance();
    }

    /**
     * Get a Kunena template object
     *
     * Returns the global {@link KunenaTemplate} object, only creating it if it doesn't already exist.
     *
     * @return  KunenaAdminTemplate
     *
     * @since   Kunena 6.0
     */
    public static function getAdminTemplate()
    {
        require_once KPATH_ADMIN . '/tmpl/template.php';

        return new KunenaAdminTemplate();
    }

    /**
     * Get the Joomla Factory application instance
     *
     * In CLI context, returns the application for the given client name (e.g. 'site', 'administrator', or any valid custom client),
     * falling back to 'site' if not specified.
     * In non-CLI contexts, returns the current application instance.
     *
     * @param   string  $client  The fallback Application Instance to return when run from 'cli' (Console)
     *
     * @return  SiteApplication|AdministratorApplication|ApiApplication  The API application too: the REST API of Kunena (8.0).
     *
     * @throws  RuntimeException
     * @since   Kunena 6.4.3
     */
    public static function getApplication(string $client = ''): SiteApplication|AdministratorApplication|ApiApplication
    {
        if (Factory::getApplication()->isClient('cli')) {
            if (empty($client)) {
                $client = 'site';
            }

            switch ($client) {
                case 'administrator':
                    $applicationClass = AdministratorApplication::class;
                    break;

                case 'site':
                    $applicationClass = SiteApplication::class;
                    break;

                default:
                    $applicationClass = '\\Joomla\\CMS\\Application\\' . ucfirst($client) . 'Application';

                    if (!class_exists($applicationClass)) {
                        throw new RuntimeException('Joomla Application class not found: ' . $applicationClass);
                    }
                    break;
            }

            $app = Factory::getContainer()->get($applicationClass);
        } else {
            $app = Factory::getApplication();
        }

        return $app;
    }

    /**
     * Get Kunena avatar integration object
     *
     * Returns the global {@link KunenaAvatar} object, only creating it if it doesn't
     * already exist.
     *
     * @return  KunenaAvatar
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getAvatarIntegration(): KunenaAvatar
    {
        return KunenaAvatar::getInstance();
    }

    /**
     * Get a Kunena configuration object
     *
     * Returns the global {@link KunenaConfig} object, only creating it if it doesn't already exist.
     *
     * @return  KunenaConfig
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getConfig(): KunenaConfig
    {
        return KunenaConfig::getInstance();
    }

    /**
     * Get Kunena private message system integration object
     *
     * Returns the global {@link KunenaPrivate} object, only creating it if it doesn't already exist.
     *
     * @return   KunenaPrivate
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getPrivateMessaging(): KunenaPrivate
    {
        return KunenaPrivate::getInstance();
    }

    /**
     * Get Kunena profile integration object
     *
     * Returns the global {@link KunenaProfile} object, only creating it if it doesn't already exist.
     *
     * @return  KunenaProfile
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getProfile(): KunenaProfile
    {
        return KunenaProfile::getInstance();
    }

    /**
     * Get Kunena session object
     *
     * Returns the global {@link Session} object, only creating it if it doesn't already exist.
     *
     * @param   array|bool  $update  An array containing session options
     *
     * @return KunenaSession|null
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    public static function getSession($update = false): ?KunenaSession
    {
        if (!\is_object(self::$session)) {
            self::$session = KunenaSession::getInstance($update);
        }

        return self::$session;
    }

    /**
     * Get a Kunena template object
     *
     * Returns the global {@link Template} object, only creating it if it doesn't already exist.
     *
     * @param   string  $name  name
     *
     * @return  KunenaTemplate
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getTemplate($name = null): KunenaTemplate
    {
        return KunenaTemplate::getInstance($name);
    }

    /**
     * Get Kunena user object
     *
     * Returns the global {@link KunenaUser} object, only creating it if it doesn't
     * already exist.
     *
     * @param   mixed   $id      The user to load - Can be an integer or string - If string, it is converted to Id
     *                         automatically.
     * @param   bool  $reload  reload
     *
     * @return  KunenaUser
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function getUser($id = null, $reload = false): KunenaUser
    {
        return KunenaUserHelper::get($id, $reload);
    }

    /**
     * Load Kunena language file
     *
     * Helper function for external modules and plugins to load the main Kunena language file(s)
     *
     * @param   string  $file    file
     * @param   string  $client  client
     *
     * @return  mixed
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public static function loadLanguage($file = 'com_kunena', $client = 'site'): bool
    {
        static $loaded = [];
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        if ($client == 'site') {
            $lookup1 = JPATH_SITE;
            $lookup2 = KPATH_SITE;
        } else {
            $client  = 'admin';
            $lookup1 = JPATH_ADMINISTRATOR;
            $lookup2 = JPATH_ADMINISTRATOR . '/components/com_kunena';
        }

        // A file is loaded once in a request. The key of the check and the one of the result were not the same ("site/com_kunena"
        // and "com_kunena"), so every call parsed the file again.
        $key = "{$client}/{$file}";

        if (empty($loaded[$key])) {
            $lang = Factory::getApplication()->getLanguage();

            $english = false;

            if (KunenaConfig::getInstance()->fallbackEnglish) {
                $lang->load($file, $lookup2, 'en-GB', true, false);
                $english = true;
            }

            // The file of the component first, then the one of the language folder of Joomla (a language pack) over it: a key
            // which the pack does not have keeps the text of the component. The component was only read when the folder of
            // Joomla had no file, so a pack of an older Kunena (Kunena 7.1 installs English there too) showed the keys of every
            // text which is new, like COM_KUNENA_TOPIC_NEW_REPLIES. The pack is read again: Joomla read it before the component.
            $own    = $lang->load($file, $lookup2, null, $english, true);
            $global = $lang->load($file, $lookup1, null, true, true);

            $loaded[$key] = $own || $global;
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return $loaded[$key];
    }

    /**
     * Load Kunena language file for notification
     *
     * Helper function for external modules and plugins to load the main Kunena language file(s)
     *
     * @param   string  $file    file
     * @param   string  $client  client
     * @param   string  $langToLoad  lang to load
     *
     * @return  mixed
     *
     * @throws  Exception
     * @since   Kunena 7.1
     */
    public static function loadLanguageMail($file = 'com_kunena', $client = 'site', $langToLoad = 'en-GB'): bool
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        $folders = $client == 'site' ? [KPATH_SITE, JPATH_SITE] : [JPATH_ADMINISTRATOR . '/components/com_kunena', JPATH_ADMINISTRATOR];

        $lang = Factory::getApplication()->getLanguage();

        // The folder of the component has only English on an installed site: a language pack is in the folder of Joomla, which was not
        // read. The mails had the texts of whoever posted, or of the receiver before. English first, for a text which is not translated.
        foreach (array_unique(['en-GB', $langToLoad]) as $tag) {
            foreach ($folders as $folder) {
                $lang->load($file, $folder, $tag, true, false);
            }
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        return true;
    }

    /**
     * @param   object  $lang      language
     * @param   string  $filename  filename
     *
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    protected static function parseLanguage(object $lang, string $filename): bool
    {
        if (!is_file($filename)) {
            return false;
        }

        $contents = file_get_contents($filename);
        $contents = str_replace('_QQ_', '"\""', $contents);
        $strings  = @parse_ini_string($contents);

        if (!\is_array($strings)) {
            $strings = [];
        }

        $lang->_strings = array_merge($lang->_strings, $strings);

        return !empty($strings);
    }

    /**
     * @param   boolean  $session  null
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    public static function setSession(bool $session): void
    {
        self::$session = $session;
    }
}
