<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Controller;

\defined('_JEXEC') or die();

use Exception;
use Joomla\Archive\Archive;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Version;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Http\HttpFactory;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Controller\KunenaController;
use Kunena\Forum\Libraries\Installer\KunenaExtensionCatalog;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplateHelper;
use Throwable;

/**
 * Kunena Backend Templates Controller
 *
 * @since   Kunena 2.0
 */
class TemplatesController extends KunenaController
{
    /**
     * @var     null|string
     * @since   Kunena 2.0
     */
    protected mixed $baseurl = null;

    /**
     * @var     array
     * @since   Kunena 2.0
     */
    protected mixed $locked = ['aurelia', 'agora', 'system'];

    /**
     * Construct
     *
     * @param   array  $config  config
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->baseurl = 'administrator/index.php?option=com_kunena&view=templates';
    }

    /**
     * Install a template from a package which is uploaded.
     *
     * @since   Kunena 2.0
     * @throws Exception
     */
    public function install(): bool
    {
        $file = $this->input->files->get('install_package', null, 'raw');

        if (!$this->mayInstall()) {
            return false;
        }

        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || !empty($file['error'])) {
            $this->app->enqueueMessage(
                Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_EXTRACT_MISSING', $this->escape($file['name'] ?? '')),
                'error',
            );
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return false;
        }

        // The package goes to the folder of the temporary files with a name of its own (only its extension, which tells the
        // kind of archive, is kept), not to the folder of the templates which the web server shows.
        $extension = preg_match('/\.(zip|tar|tgz|tar\.gz|tbz2|tar\.bz2|gz|bz2)$/i', (string) $file['name'], $m) ? strtolower($m[1]) : 'zip';
        $package   = KunenaPath::tmpdir() . '/kinstall-' . bin2hex(random_bytes(8)) . '.' . $extension;
        $result    = File::upload($file['tmp_name'], $package, false, true)
            && $this->installPackage($package, (string) $file['name']);

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));

        return $result;
    }

    /**
     * Install a template of kunena.org, from the address of its file (the list of kunena.org under the installed templates).
     * Only a file of the host of that list, over https: the address comes from the form.
     *
     * @since   Kunena 8.0
     * @throws Exception
     */
    public function installurl(): bool
    {
        $url = trim($this->input->post->getString('install_url', ''));

        if (!$this->mayInstall()) {
            return false;
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));

        if (!KunenaExtensionCatalog::allowsDownload($url)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_URL_REFUSED'), 'error');

            return false;
        }

        try {
            $response = (new HttpFactory())->getHttp(['timeout' => 60, 'userAgent' => (new Version())->getUserAgent('Joomla', true, false)])->get($url, [], 60);
            $status   = $response->getStatusCode();
            $body     = (string) $response->getBody();
        } catch (Throwable) {
            $status = 0;
            $body   = '';
        }

        // The kind of the archive from its first bytes: the address (task=download.file&id=...) has no name of a file.
        $extension = match (true) {
            str_starts_with($body, "PK\x03\x04") => 'zip',
            str_starts_with($body, "\x1f\x8b")   => 'tar.gz',
            str_starts_with($body, 'BZh')        => 'tar.bz2',
            default                              => '',
        };

        if ($status !== 200 || $extension === '') {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_DOWNLOAD_FAILED', $this->escape($url)), 'error');

            return false;
        }

        $package = KunenaPath::tmpdir() . '/kinstall-' . bin2hex(random_bytes(8)) . '.' . $extension;

        if (!File::write($package, $body)) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_DOWNLOAD_FAILED', $this->escape($url)), 'error');

            return false;
        }

        return $this->installPackage($package, $url);
    }

    /**
     * The token of the form and the right to install templates; without them, the user goes back to the templates.
     *
     * @since   Kunena 8.0
     * @throws Exception
     */
    private function mayInstall(): bool
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
        } elseif (!KunenaTemplateHelper::canInstall()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
        } else {
            return true;
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));

        return false;
    }

    /**
     * Install the templates of a package: an uploaded one or one of kunena.org. The package is deleted afterwards.
     *
     * @param   string  $package  The package, in the folder of the temporary files.
     * @param   string  $name     Its name for the messages: the name of the uploaded file, or the address of kunena.org.
     *
     * @since   Kunena 8.0
     * @throws Exception
     */
    private function installPackage(string $package, string $name): bool
    {
        // A folder of its own for the files of the package, removed at the end whatever happened: the folder kinstall was the same
        // for every install and stayed after a failed one, and the next package which has its template at the root moved the
        // files of the old one into the folder of the templates.
        $tmpKunena = KunenaPath::tmpdir() . '/kinstall-' . bin2hex(random_bytes(8)) . '/';
        $dest      = KPATH_SITE . '/template/';
        $result    = true;

        try {
            $archive = new Archive();
            $archive->extract($package, $tmpKunena);
        } catch (Exception) {
            $this->app->enqueueMessage(
                Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_EXTRACT_FAILED', $this->escape($name)),
                'error',
            );
            $result = false;
        }

        File::delete($package);

        if ($result) {
            if (is_dir($tmpKunena)) {
                $templates = KunenaTemplateHelper::parseXmlFiles($tmpKunena);

                if ($templates !== []) {
                    foreach ($templates as $template) {
                        // Never overwrite locked templates, whatever the case of the folder of the package: on Windows and
                        // macOS "Agora" is the folder agora, which was deleted and replaced.
                        // (system: the fallback layouts of every template, which a package replaced.) The admin is told.
                        if (\in_array(strtolower((string) $template->directory), array_map(strtolower(...), $this->locked), true)) {
                            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_LOCKED', $this->escape((string) $template->directory)), 'error');
                            $result = false;

                            continue;
                        }

                        // The folder is the name of the template, which the edit, the default and the uninstall take only of
                        // letters, digits, - and _: a package folder "mytpl-1.0" was installed, and could then not be edited,
                        // made the default or uninstalled.
                        if (!preg_match('/^[\w\-]+$/', (string) $template->directory)) {
                            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_WRONG_FOLDER', $this->escape((string) $template->directory)), 'error');
                            $result = false;

                            continue;
                        }

                        // Check that the template is compatible with the actual Kunena version
                        if (!KunenaTemplateHelper::templateIsKunenaCompatible($template->targetversion)) {
                            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_COMPATIBLE_WITH_KUNENA_INSTALLED_VERSION', $template->name, $template->version), 'error');
                            $result = false;
                        } else {
                            if (is_file($dest . $template->directory . '/config/params.ini')) {
                                if (is_file($tmpKunena . $template->sourcedir . '/config/params.ini')) {
                                    File::delete($tmpKunena . $template->sourcedir . '/config/params.ini');
                                }

                                // The settings of the installed template go into the new one. The sourcedir is the name of the
                                // folder of the package, without a slash: "mytemplateconfig/params.ini" does not exist, so the
                                // update of a template with settings stopped with "File::move: Rename failed".
                                // (Copied, as the next ones: the installed template stays whole until the new one is there.)
                                File::copy($dest . $template->directory . '/config/params.ini', $tmpKunena . $template->sourcedir . '/config/params.ini');
                            }

                            if (is_dir($dest . $template->directory . '/assets/images')) {
                                // The images of the site go over those of the package, whose new ones stay: its folder was deleted, and the
                                // pages of the new version showed no image where it came with a new one.
                                // The package may have no folder for them: the move failed without a word, and the images were
                                // deleted with the old template.
                                Folder::create($tmpKunena . $template->sourcedir . '/assets');
                                $this->copyFolder($dest . $template->directory . '/assets/images', $tmpKunena . $template->sourcedir . '/assets/images', true);
                            }

                            if (is_file($dest . $template->directory . '/assets/scss/custom.scss')) {
                                // Without its folder in the package the move stopped the update on an error page (custom.css too).
                                Folder::create($tmpKunena . $template->sourcedir . '/assets/scss');
                                File::copy($dest . $template->directory . '/assets/scss/custom.scss', $tmpKunena . $template->sourcedir . '/assets/scss/custom.scss');
                            }

                            if (is_file($dest . $template->directory . '/assets/css/custom.css')) {
                                Folder::create($tmpKunena . $template->sourcedir . '/assets/css');
                                File::copy($dest . $template->directory . '/assets/css/custom.css', $tmpKunena . $template->sourcedir . '/assets/css/custom.css');
                            }

                            // The old template is set aside, and deleted when the new one is there. It was deleted first: with the temporary files on
                            // another disk PHP does not move a folder, and the template was gone with its settings, its images and its CSS.
                            $target = $dest . $template->directory;
                            $old    = $target . '-old-' . bin2hex(random_bytes(4));
                            $aside  = is_dir($target);

                            try {
                                $success = (!$aside || Folder::move($target, $old) === true) && $this->copyFolder($tmpKunena . $template->sourcedir, $target);
                            } catch (Exception) {
                                $success = false;
                            }

                            if ($aside && is_dir($old)) {
                                if (!$success && is_dir($target)) {
                                    Folder::delete($target);
                                }

                                $success ? Folder::delete($old) : Folder::move($old, $target);
                            }

                            if (!$success) {
                                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_FAILED', $template->directory), 'error');
                                $result = false;
                            } else {
                                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_SUCCESS', $template->directory), 'success');
                            }
                        }
                    }

                    // Delete the tmp install directory
                    if (is_dir($tmpKunena)) {
                        Folder::delete($tmpKunena);
                    }

                    // Clear all cache, just in case.
                    KunenaCacheHelper::clearAll();
                } else {
                    $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_MISSING_FILE'), 'error');
                    $result = false;
                }
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE') . ' ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_UNINSTALL') . ': ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DIR_NOT_EXIST'), 'error');
            }
        }

        if (is_dir($tmpKunena)) {
            Folder::delete($tmpKunena);
        }

        return $result;
    }

    /**
     * Copy a folder. Joomla leaves the folder which it read open, and Windows neither renames nor deletes an open one: PHP lets go of it when
     * another one is opened.
     *
     * @param   string  $from  The folder.
     * @param   string  $to    Its copy.
     * @param   bool    $over  The folder can be there: its files with the same names are replaced, the others stay.
     *
     * @since   Kunena 8.0
     * @throws  Exception
     */
    private function copyFolder(string $from, string $to, bool $over = false): bool
    {
        try {
            return Folder::copy($from, $to, '', $over) === true;
        } finally {
            if ($handle = opendir(__DIR__)) {
                closedir($handle);
            }
        }
    }

    /**
     * Method to just redirect to main manager in case of use of cancel button
     *
     * @param   string|null  $key  key
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 3.0.5
     */
    public function cancel($key = null)
    {
        $this->app->redirect(KunenaRoute::_($this->baseurl, false));
    }
}
