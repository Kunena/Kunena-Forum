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

namespace Kunena\Forum\Administrator\Controller\Tools;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Session\Session;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Install\KunenaObsoleteFiles;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaAvatarFiles;
use Kunena\Forum\Libraries\Tools\KunenaCacheFolders;
use Kunena\Forum\Libraries\Tools\KunenaContentLimits;
use Kunena\Forum\Libraries\Tools\KunenaImageOptimizer;
use Kunena\Forum\Libraries\Tools\KunenaLanguageOverrides;
use Kunena\Forum\Libraries\Tools\KunenaMissingAttachments;
use Kunena\Forum\Libraries\Tools\KunenaOrphanFiles;
use Kunena\Forum\Libraries\Tools\KunenaSearchIndex;

/**
 * The tools for the files: attachments, images and avatars, the overrides and the caches. A part of the ToolsController.
 *
 * @psalm-require-extends FormController
 *
 * @since   Kunena 8.0
 */
trait ToolsFilesTrait
{
    /**
     * Deletes the chosen files which Kunena no longer ships (tool "Prune old files"). Only an administrator of Kunena, and only
     * the files of the list which can be deleted (KunenaObsoleteFiles): the paths of the request are checked against it.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function pruneFiles(): void
    {
        $back = KunenaRoute::_($this->baseurl . '&layout=prunefiles', false);

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect($back);

            return;
        }

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect($back);

            return;
        }

        $paths = array_values(array_filter((array) $this->input->post->get('files', [], 'array'), 'is_string'));

        if (!$paths) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_PRUNE_FILES_NONE_CHOSEN'), 'warning');
            $this->setRedirect($back);

            return;
        }

        $result = KunenaObsoleteFiles::deleteOnSite($paths);

        if ($result['deleted']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_PRUNE_FILES_N_DELETED', \count($result['deleted'])), 'success');
        }

        if ($result['skipped']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_PRUNE_FILES_N_SKIPPED', \count($result['skipped'])), 'warning');
        }

        $this->setRedirect($back);
    }

    /**
     * Deletes the orphaned files of a folder (tool "Orphaned files"): the attachments or the avatars which no row names. The
     * list is made again on the server: no path of the request is trusted.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function deleteOrphans(): void
    {
        if (!$this->toolAllowed('orphanfiles')) {
            return;
        }

        $folder = $this->input->post->getCmd('scope') === 'avatars' ? KunenaOrphanFiles::AVATARS : KunenaOrphanFiles::ATTACHMENTS;
        $result = KunenaOrphanFiles::deleteOnSite($folder);

        $this->app->enqueueMessage(
            Text::plural('COM_KUNENA_TOOLS_ORPHANS_N_DELETED', $result['deleted'], HTMLHelper::_('number.bytes', $result['bytes'])),
            $result['deleted'] ? 'success' : 'info'
        );

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_ORPHANS_N_FAILED', $result['failed']), 'warning');
        }
    }

    /**
     * Deletes the attachments whose file is missing (tool "Orphaned files"): only the chosen ids which are missing now.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function deleteMissingAttachments(): void
    {
        if (!$this->toolAllowed('orphanfiles')) {
            return;
        }

        $ids     = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));
        $deleted = $ids ? KunenaOrphanFiles::deleteMissingOnSite($ids) : 0;

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_ORPHANS_MISSING_N_DELETED', $deleted), $deleted ? 'success' : 'info');
    }

    /**
     * Empties the caches of Kunena (tool "Empty the caches").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function emptyCaches(): void
    {
        if (!$this->toolAllowed('caches')) {
            return;
        }

        $names = array_values(array_filter((array) $this->input->post->get('folders', [], 'array'), 'is_string'));

        // emptyOnSite() takes no name as all the folders: with nothing ticked every cache was emptied.
        if (!$names) {
            $this->app->enqueueMessage(Text::_('JLIB_HTML_PLEASE_MAKE_A_SELECTION_FROM_THE_LIST'), 'warning');

            return;
        }

        $result = KunenaCacheFolders::emptyOnSite($names);

        $this->app->enqueueMessage(
            Text::plural('COM_KUNENA_TOOLS_CACHES_N_EMPTIED', $result['files'], HTMLHelper::_('number.bytes', $result['bytes'])),
            'success'
        );
    }

    /**
     * Removes the Kunena items from the index of Smart Search (tool "Search index"); the indexer adds them again.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function purgeSearchIndex(): void
    {
        if (!$this->toolAllowed('searchindex')) {
            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_SEARCHINDEX_N_PURGED', KunenaSearchIndex::purge()), 'success');
    }

    /**
     * Resizes and saves again the chosen images, a batch at a time (tool "Optimize images").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function optimizeImages(): void
    {
        if (!$this->toolAllowed('optimizeimages')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_IMAGES_NONE_CHOSEN'), 'warning');

            return;
        }

        $result = KunenaImageOptimizer::optimizeOnSite($ids, (bool) $this->input->post->getInt('webp', 0));

        // The images which stay as they are come last from now on, without their tick.
        $tried = (array) $this->app->getUserState('com_kunena.tools.optimizeimages.tried', []);
        $this->app->setUserState('com_kunena.tools.optimizeimages.tried', array_values(array_unique(array_merge($tried, $result['tried']))));

        $this->app->enqueueMessage(
            Text::plural('COM_KUNENA_TOOLS_IMAGES_N_DONE', $result['done'], HTMLHelper::_('number.bytes', $result['saved'])),
            $result['done'] ? 'success' : 'info'
        );

        if ($result['kept']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_IMAGES_N_KEPT', $result['kept']), 'info');
        }

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_IMAGES_N_FAILED', $result['failed']), 'warning');
        }

        if (\count($ids) > KunenaImageOptimizer::BATCH) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_IMAGES_BATCH', KunenaImageOptimizer::BATCH), 'info');
        }
    }

    /**
     * Deletes the records of the chosen attachments whose file is gone (tool "Missing attachment files").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function deleteMissingFiles(): void
    {
        if (!$this->toolAllowed('missingfiles')) {
            return;
        }

        $result = KunenaMissingAttachments::deleteOnSite(ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array')));

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_MISSINGFILES_N_DELETED', $result['deleted']), $result['deleted'] ? 'success' : 'info');

        if ($result['skipped']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_MISSINGFILES_N_SKIPPED', $result['skipped']), 'warning');
        }
    }

    /**
     * Removes the chosen language overrides (tool "Language overrides check").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function removeOverrides(): void
    {
        if (!$this->toolAllowed('overrides')) {
            return;
        }

        $files = KunenaLanguageOverrides::parse((array) $this->input->post->get('keys', [], 'array'));

        if (!$files) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_OVERRIDES_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_OVERRIDES_N_REMOVED', KunenaLanguageOverrides::removeOnSite($files)), 'success');
    }

    /**
     * Removes the avatars of the chosen users (tool "Avatar files").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function removeAvatars(): void
    {
        if (!$this->toolAllowed('avatarfiles')) {
            return;
        }

        $ids = ArrayHelper::toInteger((array) $this->input->post->get('ids', [], 'array'));

        if (!$ids) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_AVATARS_NONE_CHOSEN'), 'warning');

            return;
        }

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_AVATARS_N_REMOVED', KunenaAvatarFiles::removeOnSite($ids)), 'success');
    }

    /**
     * Deletes the chosen attachments or shortens the chosen signatures (tool "Content over the limits").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function fixContentLimits(): void
    {
        if (!$this->toolAllowed('contentlimits')) {
            return;
        }

        $attachments = ArrayHelper::toInteger((array) $this->input->post->get('attachments', [], 'array'));
        $signatures  = ArrayHelper::toInteger((array) $this->input->post->get('signatures', [], 'array'));

        if (!$attachments && !$signatures) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_LIMITS_NONE_CHOSEN'), 'warning');

            return;
        }

        if ($attachments) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_LIMITS_N_DELETED', KunenaContentLimits::deleteAttachmentsOnSite($attachments)), 'success');
        }

        if ($signatures) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_LIMITS_N_SHORTENED', KunenaContentLimits::shortenSignaturesOnSite($signatures)), 'success');
        }
    }
}
