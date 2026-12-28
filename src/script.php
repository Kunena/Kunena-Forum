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

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Kunena\Forum\Libraries\Install\KunenaModelInstall;
use Kunena\Forum\Libraries\Menu\KunenaMenuFix;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

return new class () implements ServiceProviderInterface {
    /**
     * Registers the installer script of the package in the container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   Kunena 7.0.0
     */
    public function register(Container $container)
    {
        $container->set(
            InstallerScriptInterface::class,
            new class (
                $container->get(AdministratorApplication::class),
                $container->get(DatabaseInterface::class)
            ) implements InstallerScriptInterface {
                private AdministratorApplication $app;
                private DatabaseInterface $db;

                /**
                 * Minimum Joomla! version required to install the extension
                 *
                 * @var    string
                 * @since  6.0.0
                 */
                protected $minimumJoomla = '6.2.2';

                /**
                 * List of supported versions. Newest version first!
                 *
                 * @var array
                 * @since Kunena 2.0
                 */
                protected $versions = [
                    'PHP' => [
                        '8.6' => '8.6.0',
                        '8.5' => '8.5.0',
                        '8.4' => '8.4.1',
                        '0'   => '8.5.0', // Preferred version
                    ],
                    'MySQL' => [
                        '26.10' => '26.10.0',
                        '26.7'  => '26.7.0',
                        '9.7'   => '9.7.0',
                        '9.6'   => '9.6.0',
                        '9.5'   => '9.5.0',
                        '9.4'   => '9.4.0',
                        '9.3'   => '9.3.0',
                        '9.2'   => '9.2.0',
                        '9.1'   => '9.1.0',
                        '9.0'   => '9.0.0',
                        '8.4'   => '8.4.2',
                        '8.3'   => '8.3.0',
                        '8.2'   => '8.2.0',
                        '8.1'   => '8.1.0',
                        '8.0'   => '8.0.16',
                        '0'     => '9.6.0', // Preferred version
                    ],
                    'mariaDB' => [
                        '13.1'  => '13.1.2',
                        '13.0'  => '13.0.2',
                        '12.3'  => '12.3.2',
                        '12.2'  => '12.2.2',
                        '12.1'  => '12.1.2',
                        '12.0'  => '12.0.2',
                        '11.8'  => '11.8.2',
                        '11.7'  => '11.7.2',
                        '11.6'  => '11.6.2',
                        '11.5'  => '11.5.2',
                        '11.4'  => '11.4.2',
                        '11.3'  => '11.3',
                        '11.2'  => '11.2',
                        '11.1'  => '11.1',
                        '11.0'  => '11.0',
                        '10.11' => '10.11',
                        '10.10' => '10.10',
                        '10.9'  => '10.9',
                        '10.8'  => '10.8',
                        '10.7'  => '10.7',
                        '10.6'  => '10.6',
                        '0'     => '12.2.3', // Preferred version
                    ],
                    'Joomla!' => [
                        '6.3' => '6.3.0-alpha2',
                        // Joomla 6.2.1 or later only: Kunena uses the svg-sanitize 1.1.1 of Joomla for the SVG avatars, and the
                        // earlier releases (6.0, 6.1, 6.2.0) ship an older one.
                        '6.2' => '6.2.2',
                        '0'   => '6.2.2',  // Preferred version
                    ],
                ];

                /**
                 * List of required PHP extensions.
                 *
                 * @var array
                 * @since Kunena 2.0
                 */
                protected $extensions = ['dom', 'gd', 'json', 'pcre', 'SimpleXML', 'fileinfo', 'mbstring'];

                /**
                 * The folders of the component, the library and the media.
                 *
                 * @var string[]
                 * @since Kunena 8.0
                 */
                protected array $folders = [
                    JPATH_SITE . '/components/com_kunena',
                    JPATH_ADMINISTRATOR . '/components/com_kunena',
                    JPATH_LIBRARIES . '/kunena',
                    JPATH_SITE . '/media/kunena',
                ];

                /**
                 * The plugins which came with Kunena up to 7.1 and are add-ons now, with the component which each of them connects to. The
                 * one for UddeIM is no add-on (it is no longer developed), but a site can have it from an earlier Kunena.
                 *
                 * @var string[]
                 * @since Kunena 8.0
                 */
                protected array $addons = [
                    'community'   => 'com_community',
                    'comprofiler' => 'com_comprofiler',
                    'easyblog'    => 'com_easyblog',
                    'easysocial'  => 'com_easysocial',
                    'uddeim'      => 'com_uddeim',
                ];

                /**
                 * Version of the currently installed Kunena component
                 *
                 * @var string
                 * @since Kunena 7.0.0
                 */
                protected string $installedVersion;

                /**
                 * @param   AdministratorApplication  $app  The application.
                 * @param   DatabaseInterface         $db   The database.
                 *
                 * @since   Kunena 7.0.0
                 */
                public function __construct(AdministratorApplication $app, DatabaseInterface $db)
                {
                    $this->app              = $app;
                    $this->db               = $db;
                    $this->installedVersion = $this->getInstalledVersion();
                }

                /**
                 * @param   InstallerAdapter  $parent  The adapter calling this method.
                 *
                 * @return  boolean  True on success.
                 *
                 * @since   Kunena 7.0.0
                 */
                public function install(InstallerAdapter $parent): bool
                {
                    return true;
                }

                /**
                 * @param   InstallerAdapter  $parent  The adapter calling this method.
                 *
                 * @return  boolean  True on success.
                 *
                 * @since   Kunena 7.0.0
                 */
                public function update(InstallerAdapter $parent): bool
                {
                    return true;
                }

                /**
                 * @param   InstallerAdapter  $parent  The adapter calling this method.
                 *
                 * @return  boolean  True on success.
                 *
                 * @since   Kunena 7.0.0
                 */
                public function uninstall(InstallerAdapter $parent): bool
                {
                    return true;
                }

                /**
                 * @param   string            $type    The type of change (install, update, discover_install or uninstall).
                 * @param   InstallerAdapter  $parent  The adapter calling this method.
                 *
                 * @return  boolean  False when the requirements are not met.
                 *
                 * @since   Kunena 7.0.0
                 */
                public function preflight(string $type, InstallerAdapter $parent): bool
                {
                    if (!$this->checkLinkedFolders($type, $this->packageFolders($parent->manifest))) {
                        return false;
                    }

                    if ($type === 'uninstall') {
                        $items = KunenaMenuFix::getAll();

                        foreach ($items as $item) {
                            KunenaMenuFix::delete($item->id);
                        }

                        $installer = new KunenaModelInstall();
                        $installer->deleteMenu();

                        return true;
                    }

                    $manifest = $parent->manifest;

                    // Prevent installation if requirements are not met.
                    if (!$this->checkRequirements($manifest->version)) {
                        return false;
                    }

                    // The custom styles of the templates of Kunena are kept during the upgrade, in the folder for temporary files of
                    // the Joomla configuration: the folder tmp of the site is not there on a site which keeps its temporary files
                    // elsewhere, and the failed copy stopped every update of Kunena.
                    foreach (['aurelia', 'agora'] as $template) {
                        $custom = JPATH_SITE . "/components/com_kunena/template/{$template}/assets/scss/custom.scss";

                        if (file_exists($custom)) {
                            File::copy($custom, $this->temporaryFolder() . "/custom-{$template}.scss");
                        }
                    }

                    $this->deleteRemovedFolder($this->installedVersion);

                    return true;
                }

                /**
                 * @param   string            $type    The type of change (install, update, discover_install or uninstall).
                 * @param   InstallerAdapter  $parent  The adapter calling this method.
                 *
                 * @return  boolean  True on success.
                 *
                 * @since   Kunena 7.0.0
                 */
                public function postflight(string $type, InstallerAdapter $parent): bool
                {

                    if ($type === 'uninstall') {
                        // Joomla leaves the folder of the plugins of the group: it goes unless a plugin of somebody else is in it.
                        $folder = JPATH_PLUGINS . '/kunena';

                        if (is_dir($folder) && !array_diff(scandir($folder) ?: ['?'], ['.', '..', 'index.html'])) {
                            Folder::delete($folder);
                        }

                        return true;
                    }

                    if (\function_exists('apcu_clear_cache')) {
                        apcu_clear_cache();
                    }

                    $db = $this->db;

                    $table = $db->getPrefix() . 'kunena_version';

                    $db->setQuery("SHOW TABLES LIKE {$db->quote($table)}");
                    $upgrade = 0;

                    if ($db->loadResult() == $table) {
                        $query = $db->createQuery();
                        $query->select('version')->from($db->quoteName('#__kunena_version'))->order($db->quoteName('id') . ' DESC');
                        $db->setQuery($query, 0, 1);
                        $installed = $db->loadResult();

                        if (!empty($installed)) {
                            if (version_compare($installed, '5.2.99', '<')) {
                                $query = "ALTER TABLE `#__kunena_version` ADD `sampleData` boolean NOT NULL default '0' AFTER `versionname`;";
                                $db->setQuery($query);

                                $db->execute();
                            }

                            $upgrade = 1;
                        }
                    }

                    $file = JPATH_MANIFESTS . '/packages/pkg_kunena.xml';

                    $manifest    = simplexml_load_string((string) file_get_contents($file));
                    $version     = (string) $manifest->version;
                    $build       = (string) $manifest->version;
                    $date        = (string) $manifest->creationDate;
                    $versionname = (string) $manifest->versionname;
                    $installdate = Factory::getDate('now');
                    $state       = '';
                    $sampleData  = 0;

                    if ($upgrade == 1) {
                        $sampleData = 1;
                    } else {
                        // In case of a clean install the ranks and smileys needs to be inserted in the table to avoid else emoticons/ranks not appears
                        $queries  = [];

                        $query = "INSERT INTO `#__kunena_ranks`
    		(`rankId`, `rankTitle`, `rankMin`, `rankSpecial`, `rankImage`) VALUES
    		(1, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK1')}, 0, 0, 'rank1.svg'),
    		(2, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK2')}, 20, 0, 'rank2.svg'),
    		(3, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK3')}, 40, 0, 'rank3.svg'),
    		(4, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK4')}, 80, 0, 'rank4.svg'),
    		(5, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK5')}, 160, 0, 'rank5.svg'),
    		(6, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK6')}, 320, 0, 'rank6.svg'),
    		(7, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK_ADMIN')}, 0, 1, 'rankadmin.svg'),
    		(8, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK_MODERATOR')}, 0, 1, 'rankmod.svg'),
    		(9, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK_SPAMMER')}, 0, 1, 'rankspammer.svg'),
    		(10, {$db->quote('COM_KUNENA_SAMPLEDATA_RANK_BANNED')}, 0, 1, 'rankbanned.svg');";

                        $queries[] = ['kunena_ranks', $query];

                        $query = "INSERT INTO `#__kunena_smileys`
    		(`id`,`code`,`location`,`emoticonbar`,`ordering`) VALUES
    		(1, 'B)', '9.png', 1, 1),
    		(2, '8)', '9.png', 0, 2),
    		(3, '8-)', '9.png', 0, 3),
    		(4, ':-(', '22.png', 0, 4),
    		(5, ':(', '22.png', 1, 5),
    		(6, ':sad:', '22.png', 0, 6),
    		(7, ':cry:', '19.png', 1, 7),
    		(8, ':)', '3.png', 1, 8),
    		(9, ':-)', '3.png', 0, 9),
    		(10, ':cheer:', '2.png', 1, 10),
    		(11, ';)', '24.png', 1, 11),
    		(12, ';-)', '24.png', 0, 12),
    		(13, ':wink:', '24.png', 0, 13),
    		(14, ':kiss:', '12.png', 1, 14),
    		(15, ':P', '14.png', 1, 15),
    		(16, ':p', '14.png', 0, 16),
    		(17, ':-p', '14.png', 0, 17),
    		(18, ':-P', '14.png', 0, 18),
    		(19, ':razz:', '4.png', 1, 19),
    		(20, ':angry:', '23.png', 1, 20),
    		(21, ':mad:', '23.png', 0, 21),
    		(22, ':unsure:', '18.png', 1, 22),
    		(23, ':o', '6.png', 1, 23),
    		(24, ':D', '1.png', 1, 24),
    		(25, ':joy:', '5.png', 1, 25),
    		(26, ':grimace:', '7.png', 1, 26),
    		(27, ':neutral:', '8.png', 1, 27),
    		(28, ':angel:', '10.png', 1, 28),
    		(29, ':sweat:', '11.png', 1, 29),
    		(30, ':upside:', '13.png', 1, 30),
    		(31, ':nerd:', '15.png', 1, 31),
    		(32, ':kissing:', '16.png', 1, 32),
    		(33, ':meh:', '17.png', 1, 33),
    		(34, ':rolleyes:', '20.png', 1, 34);";

                        $queries[] = ['kunena_smileys', $query];

                        foreach ($queries as $query) {
                            // Only insert sample/default data if table is empty
                            $checkQuery = $db->createQuery();
                            $checkQuery->select('*')->from($db->quoteName($db->getPrefix() . $query[0]));
                            $db->setQuery($checkQuery, 0, 1);
                            $filled = $db->loadObject();

                            if (!$filled) {
                                $db->setQuery($query[1]);

                                $db->execute();
                            }
                        }
                    }

                    $query = $db->createQuery();

                    $values = [
                        $db->quote($version),
                        $db->quote($build),
                        $db->quote($date),
                        $db->quote($versionname),
                        $db->quote($sampleData),
                        $db->quote($installdate),
                        $db->quote($state),
                    ];

                    $query->insert($db->quoteName('#__kunena_version'))
                        ->columns(
                            [
                                $db->quoteName('version'),
                                $db->quoteName('build'),
                                $db->quoteName('versiondate'),
                                $db->quoteName('versionname'),
                                $db->quoteName('sampleData'),
                                $db->quoteName('installdate'),
                                $db->quoteName('state'),
                            ]
                        )
                        ->values(implode(', ', $values));
                    $db->setQuery($query);

                    $db->execute();

                    foreach (['aurelia', 'agora'] as $template) {
                        $saved = $this->temporaryFolder() . "/custom-{$template}.scss";

                        if (file_exists($saved)) {
                            File::copy($saved, JPATH_SITE . "/components/com_kunena/template/{$template}/assets/scss/custom.scss");

                            // The copy is for this update only: left in the folder for temporary files, a later update put it back
                            // over the template after the administrator had deleted his custom.scss.
                            File::delete($saved);
                        }
                    }

                    $this->releaseAddons();

                    return true;
                }

                /**
                 * The plugins which are add-ons now, on a site which got them with an earlier Kunena. Joomla keeps a plugin which is no
                 * longer in a package as a part of that package, which nobody can uninstall. On a site with the component of the plugin it
                 * stays, as an extension of its own (with its options, on or off), and the administrator reads where the new version is.
                 * On a site without that component it did nothing: it is removed.
                 *
                 * One of Kunena 6 is switched off: its classes do not fit those of the library of Kunena 8, and every page with an avatar or
                 * a link to a profile ended with a fatal error of PHP. Its new version is an update, which leaves it off: the notice says so.
                 *
                 * An add-on which was installed on its own is left alone, but for that: one of Kunena 6 (EasyBlog and EasyProfile never were in the
                 * package) gives the same fatal error.
                 *
                 * @return  void
                 *
                 * @since   Kunena 8.0
                 */
                protected function releaseAddons(): void
                {
                    $db      = $this->db;
                    $package = $db->createQuery()
                        ->select($db->quoteName('extension_id'))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = ' . $db->quote('package'))
                        ->where($db->quoteName('element') . ' = ' . $db->quote('pkg_kunena'));
                    $query   = $db->createQuery()
                        ->select($db->quoteName(['extension_id', 'element', 'enabled']))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                        ->where($db->quoteName('folder') . ' = ' . $db->quote('kunena'))
                        ->whereIn($db->quoteName('element'), array_keys($this->addons), ParameterType::STRING)
                        ->where($db->quoteName('package_id') . ' > 0')
                        ->where($db->quoteName('package_id') . ' = (' . $package . ')');

                    // Also when the version is not known ("0").
                    $tooOld = version_compare($this->installedVersion, '7.0.0-dev', '<');

                    foreach ($db->setQuery($query)->loadObjectList() as $plugin) {
                        $id      = (int) $plugin->extension_id;
                        $disable = $tooOld && $plugin->enabled;
                        $update  = $db->createQuery()
                            ->update($db->quoteName('#__extensions'))
                            ->set($db->quoteName('package_id') . ' = 0')
                            ->where($db->quoteName('extension_id') . ' = ' . $id);

                        if ($disable) {
                            $update->set($db->quoteName('enabled') . ' = 0');
                        }

                        $db->setQuery($update)->execute();

                        $component = '/components/' . $this->addons[$plugin->element];

                        if (is_dir(JPATH_SITE . $component) || is_dir(JPATH_ADMINISTRATOR . $component)) {
                            $this->app->getLanguage()->load('plg_kunena_' . $plugin->element . '.sys', JPATH_PLUGINS . '/kunena/' . $plugin->element);
                            $name = Text::_('PLG_KUNENA_' . strtoupper($plugin->element));

                            if ($disable) {
                                $this->app->getLanguage()->load('com_plugins', JPATH_ADMINISTRATOR);
                                $this->app->enqueueMessage($name . ': ' . Text::_('COM_PLUGINS_N_ITEMS_UNPUBLISHED_1'), 'warning');
                            }

                            // There is no new version of this one to install.
                            if ($plugin->element === 'uddeim') {
                                continue;
                            }

                            $this->app->enqueueMessage(Text::sprintf('PKG_KUNENA_ADDON', $name, 'https://www.kunena.org'), 'notice');

                            continue;
                        }

                        // Joomla deletes the files behind a link too: the folder of a development site can be a link to a repository.
                        if (!$this->isLinkedToRepository(JPATH_PLUGINS . '/kunena/' . $plugin->element)) {
                            $installer = new Installer();
                            $installer->setDatabase($db);
                            $installer->uninstall('plugin', $id);
                        }
                    }

                    if (!$tooOld) {
                        return;
                    }

                    $query = $db->createQuery()
                        ->select($db->quoteName(['extension_id', 'element']))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                        ->where($db->quoteName('folder') . ' = ' . $db->quote('kunena'))
                        ->where($db->quoteName('enabled') . ' = 1')
                        ->whereIn($db->quoteName('element'), [...array_keys($this->addons), 'easyprofile'], ParameterType::STRING);

                    foreach ($db->setQuery($query)->loadObjectList() as $plugin) {
                        $db->setQuery(
                            $db->createQuery()
                                ->update($db->quoteName('#__extensions'))
                                ->set($db->quoteName('enabled') . ' = 0')
                                ->where($db->quoteName('extension_id') . ' = ' . (int) $plugin->extension_id)
                        )->execute();

                        $this->app->getLanguage()->load('plg_kunena_' . $plugin->element . '.sys', JPATH_PLUGINS . '/kunena/' . $plugin->element);
                        $this->app->getLanguage()->load('com_plugins', JPATH_ADMINISTRATOR);
                        $this->app->enqueueMessage(Text::_('PLG_KUNENA_' . strtoupper($plugin->element)) . ': ' . Text::_('COM_PLUGINS_N_ITEMS_UNPUBLISHED_1'), 'warning');
                    }
                }

                /**
                 * Delete the folders from Kunena directories which has been removed in the install package
                 *
                 * @param   string  $installedVersion  version
                 *
                 * @return  void
                 *
                 * @since   7.0.0
                 */
                protected function deleteRemovedFolder(string $installedVersion)
                {
                    if (version_compare($installedVersion, '6.3.0', '<') && version_compare($installedVersion, '6.0.0', '>=')) {
                        // Set and delete the following folders
                        $deleteFolders   = [];
                        // Administrator folders
                        $deleteFolders[] = '/administrator/components/com_kunena/api';
                        $deleteFolders[] = '/administrator/components/com_kunena/forms';
                        $deleteFolders[] = '/administrator/components/com_kunena/install';
                        $deleteFolders[] = '/administrator/components/com_kunena/language';
                        $deleteFolders[] = '/administrator/components/com_kunena/media';
                        $deleteFolders[] = '/administrator/components/com_kunena/services';
                        $deleteFolders[] = '/administrator/components/com_kunena/sql';
                        $deleteFolders[] = '/administrator/components/com_kunena/src';
                        $deleteFolders[] = '/administrator/components/com_kunena/tmpl';
                        // Site folders
                        $deleteFolders[] = '/components/com_kunena/language';
                        $deleteFolders[] = '/components/com_kunena/src';
                        $deleteFolders[] = '/components/com_kunena/template/system';
                        $deleteFolders[] = '/components/com_kunena/tmpl';
                        // Library folders
                        $deleteFolders[] = '/libraries/kunena/Src';

                        foreach ($deleteFolders as $folder) {
                            if (is_dir(JPATH_ROOT . $folder) && !Folder::delete(JPATH_ROOT . $folder)) {
                                echo Text::sprintf('JLIB_INSTALLER_ERROR_FILE_FOLDER', $folder) . '<br>';
                            }
                        }
                    }
                }

                /**
                 * The folder for temporary files of the Joomla configuration (the folder tmp of the site when none is set).
                 *
                 * @return  string
                 * @since   8.0
                 */
                private function temporaryFolder(): string
                {
                    return rtrim((string) $this->app->get('tmp_path', JPATH_SITE . '/tmp'), '/\\');
                }

                /**
                 * Get the version of the current installed Kunena from Joomla! extensions table
                 *
                 * @return  string Installed version number or 0 when not installed
                 * @since   7.0.0
                 */
                private function getInstalledVersion(): string
                {
                    $type    = 'package';
                    $element = 'pkg_kunena';

                    $db    = $this->db;
                    $query = $db->createQuery();

                    $query->select($db->quoteName('manifest_cache'))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = :type')
                        ->where($db->quoteName('element') . ' = :element')
                        ->bind(':type', $type, ParameterType::STRING)
                        ->bind(':element', $element, ParameterType::STRING);

                    // if (!is_null($this->folder)) {
                    //     $query->where($db->quoteName('folder') . ' = :folder')
                    //         ->bind(':folder', $this->folder, ParameterType::STRING);
                    // }

                    $db->setQuery($query);

                    $result = $db->loadResult();

                    if ($result) {
                        $return = json_decode($result);

                        if ($return) {
                            return $return->version;
                        }

                        return '0';
                    }

                    return '0';
                }

                /**
                 * Check all the requirements mandatory to allow to install Kunena
                 *
                 * @param   string  $version  version
                 *
                 * @return boolean|integer
                 *
                 * @since Kunena 2.0
                 */
                public function checkRequirements($version)
                {
                    $db   = $this->db;
                    $pass = $this->checkVersion('PHP', $this->getCleanPhpVersion());
                    $pass &= $this->checkVersion('Joomla!', JVERSION);
                    $pass &= $this->checkDbVersion($db->getVersion());
                    $pass &= $this->checkDbo($db->name, ['mysql', 'mysqli', 'pdomysql']);
                    $pass &= $this->checkPhpExtensions($this->extensions);
                    $pass &= $this->checkKunena($version);

                    return $pass;
                }

                /**
                 * The folders of the site in which the extensions of the package are installed.
                 *
                 * @param   SimpleXMLElement|null  $manifest  The manifest of the package.
                 *
                 * @return  string[]
                 *
                 * @since   Kunena 8.0
                 */
                protected function packageFolders(?SimpleXMLElement $manifest): array
                {
                    $folders = $this->folders;

                    foreach ($manifest->files->file ?? [] as $file) {
                        if ((string) $file['type'] === 'plugin') {
                            $folders[] = JPATH_PLUGINS . '/' . $file['group'] . '/' . $file['id'];
                        }
                    }

                    return $folders;
                }

                /**
                 * Refuses to install over, or to uninstall, a Git repository: on a development site the folders of Kunena are links to
                 * it, and Joomla would overwrite or delete the files behind them. The version says nothing about it: a nightly build is
                 * a development version too, in folders of its own.
                 *
                 * @param   string    $type     The type of change (install, update, discover_install or uninstall).
                 * @param   string[]  $folders  The folders of the package.
                 *
                 * @return  boolean  False when one of the folders is a link to a Git repository.
                 *
                 * @since   Kunena 8.0
                 */
                protected function checkLinkedFolders(string $type, array $folders): bool
                {
                    foreach ($folders as $folder) {
                        if (!$this->isLinkedToRepository($folder)) {
                            continue;
                        }

                        if ($type === 'uninstall') {
                            // The language file of the package is only in its zip file, so this text is in one of the component.
                            $this->app->getLanguage()->load('com_kunena.install', JPATH_ADMINISTRATOR . '/components/com_kunena');
                            $this->app->getLanguage()->load('com_kunena.install', JPATH_ADMINISTRATOR);
                        }

                        $key = $type === 'uninstall' ? 'COM_KUNENA_INSTALL_UNINSTALL_GIT' : 'PKG_KUNENA_CHECK_GIT';
                        $this->app->enqueueMessage(Text::sprintf($key, $folder), 'error');

                        return false;
                    }

                    return true;
                }

                /**
                 * Is a folder of the site a link to a Git repository?
                 *
                 * @param   string  $folder  The folder.
                 *
                 * @return  boolean
                 *
                 * @since   Kunena 8.0
                 */
                private function isLinkedToRepository(string $folder): bool
                {
                    $real   = realpath($folder);
                    $parent = realpath(\dirname($folder));

                    // Compared with the real parent: a site which is itself behind a link is no reason, and is_link() does not know
                    // the junctions of Windows.
                    if ($real === false || $parent === false || strcasecmp($real, $parent . DIRECTORY_SEPARATOR . basename($folder)) === 0) {
                        return false;
                    }

                    // A folder which is a link for another reason (a disk for the media) is no repository: .git is a folder in a
                    // checkout, a file in a worktree.
                    for ($above = $real; !file_exists($above . '/.git'); $above = \dirname($above)) {
                        if ($above === \dirname($above)) {
                            return false;
                        }
                    }

                    return true;
                }

                /**
                 * @param   string  $name     name
                 * @param   string  $version  version
                 *
                 * @return boolean
                 *
                 * @throws Exception
                 * @since Kunena 2.0
                 */
                protected function checkVersion($name, $version)
                {
                    $app = Factory::getApplication();

                    $major = $minor = 0;

                    foreach ($this->versions[$name] as $major => $minor) {
                        if (!$major || version_compare($version, $major, '<')) {
                            continue;
                        }

                        if (version_compare($version, $minor, '>=')) {
                            return true;
                        }

                        break;
                    }

                    if (!$major) {
                        $supportedVersions = $this->versions[$name];
                        unset($supportedVersions[0]);
                        $minor = end($supportedVersions);
                    }

                    $recommended = end($this->versions[$name]);
                    reset($this->versions[$name]);
                    if (version_compare($version, next($this->versions[$name]), '<=')) {
                        $app->enqueueMessage(
                            Text::sprintf('PKG_KUNENA_CHECK_VERSION_RECOMMENDED', $name, $version, $minor, $recommended),
                            'notice'
                        );
                    } else {
                        $app->enqueueMessage(
                            Text::sprintf('PKG_KUNENA_CHECK_VERSION', $name, $version, $minor),
                            'notice'
                        );
                    }

                    return false;
                }

                /**
                 * Check MariaDB and MySQL versions
                 *
                 * @param   string  $version  The version string of the database server.
                 *
                 * @return  boolean  True when the version is supported.
                 *
                 * @since Kunena 6.2
                 */
                protected function checkDbVersion($version)
                {
                    if (preg_match('/(?:.*-)?(\d+\.\d+\.\d+)-MariaDB.*/', $version, $matches)) {
                        return $this->checkVersion('mariaDB', $matches[1]);
                    }

                    return $this->checkVersion('MySQL', $version);
                }

                /**
                 *  On some hosting the PHP version given with the version of the packet in the distribution
                 *
                 * @return string
                 *
                 * @since Kunena 6.0
                 */
                protected function getCleanPhpVersion()
                {
                    $version = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;

                    return $version;
                }

                /**
                 * @param   string  $name   name
                 * @param   array   $types  types
                 *
                 * @return boolean
                 *
                 * @throws Exception
                 * @since version 2.0
                 */
                protected function checkDbo($name, $types)
                {
                    $app = Factory::getApplication();

                    if (\in_array($name, $types)) {
                        return true;
                    }

                    $app->enqueueMessage(Text::sprintf('PKG_KUNENA_CHECK_DATABASE', $name), 'notice');

                    return false;
                }

                /**
                 * @param   array  $extensions  extensions
                 *
                 * @return integer
                 *
                 * @throws Exception
                 * @since version 2.0
                 */
                protected function checkPhpExtensions($extensions)
                {
                    $app = Factory::getApplication();

                    $pass = 1;

                    foreach ($extensions as $name) {
                        if (!\extension_loaded($name)) {
                            $pass = 0;
                            $app->enqueueMessage(Text::sprintf('PKG_KUNENA_CHECK_EXTENSION', $name), 'notice');
                        }
                    }

                    return $pass;
                }

                /**
                 * @param   string  $version  version
                 *
                 * @return boolean
                 *
                 * @throws Exception
                 * @since version 2.0
                 */
                protected function checkKunena($version)
                {
                    $app = Factory::getApplication();
                    $db  = $this->db;

                    // Get installed Kunena version.
                    $table = $db->getPrefix() . 'kunena_version';

                    $db->setQuery("SHOW TABLES LIKE {$db->quote($table)}");

                    if ($db->loadResult() != $table) {
                        return true;
                    }

                    $installed = $db->setQuery(
                        $db->createQuery()
                            ->select('version')
                            ->from('#__kunena_version')->order('id DESC')
                            ->setLimit(1)
                    )->loadResult();

                    if (!$installed) {
                        return true;
                    }

                    // Don't allow to upgrade before the version 6.4.5
                    if (version_compare($installed, '6.4.5', '<')) {
                        $app->enqueueMessage(Text::sprintf('PKG_KUNENA_CHECK_UPGRADE', $installed, '6.4.5'), 'notice');

                        return false;
                    }

                    if ($this->hasUnfinishedUpdate($installed)) {
                        $app->enqueueMessage(Text::sprintf('PKG_KUNENA_CHECK_UNFINISHED', $installed), 'notice');

                        return false;
                    }

                    return true;
                }

                /**
                 * Has Kunena 6 steps of its last updates left which only Kunena 6 can run?
                 *
                 * Kunena 6 runs the steps of the database when its dashboard is opened, and keeps the version before the update
                 * in the column "state" until then. The steps up to 6.4.3 use the library, the plugins and the configuration of
                 * Kunena 6: while this version is installed the plugins are still the old ones, which stops PHP halfway. The steps
                 * after 6.4.3 are plain queries, which the install script of the component runs (readOpenUpdates()).
                 *
                 * @param   string  $installed  The installed version.
                 *
                 * @return  boolean
                 *
                 * @since   Kunena 8.0
                 */
                protected function hasUnfinishedUpdate(string $installed): bool
                {
                    if (version_compare($installed, '7.0.0-DEV', '>=')) {
                        return false;
                    }

                    $query = $this->db->createQuery()
                        ->select($this->db->quoteName('state'))
                        ->from($this->db->quoteName('#__kunena_version'));

                    foreach ($this->db->setQuery($query)->loadColumn() as $state) {
                        if (preg_match('/^\d+\.\d+/', (string) $state) && version_compare($state, '6.4.3', '<')) {
                            return true;
                        }
                    }

                    return false;
                }
            }
        );
    }
};
