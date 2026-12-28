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
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\Utilities\ArrayHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Tools\KunenaCategoryPermissions;
use Kunena\Forum\Libraries\Tools\KunenaCategoryTransfer;
use Kunena\Forum\Libraries\Tools\KunenaMailPreview;
use Kunena\Forum\Libraries\Tools\KunenaMailTest;
use Kunena\Forum\Libraries\Tools\KunenaSettingsHistory;
use Kunena\Forum\Libraries\Tools\KunenaSettingsSnapshot;

/**
 * The tools which copy categories, settings and permissions, and those of the mails. A part of the ToolsController.
 *
 * @psalm-require-extends FormController
 *
 * @since   Kunena 8.0
 */
trait ToolsTransferTrait
{
    /**
     * Downloads the categories (a branch or all) and the configuration when asked, as a JSON file (tool "Export and import").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function exportCategories(): void
    {
        if (!$this->toolAllowed('transfer')) {
            return;
        }

        $root   = $this->input->post->getInt('root', 0);
        $config = $this->input->post->getInt('with_config', 0) ? KunenaConfig::getInstance()->toArray() : null;
        $data   = KunenaCategoryTransfer::export(KunenaCategoryTransfer::rowsOnSite(true), $root, $config);
        $name   = 'kunena-export-' . Factory::getDate()->format('Y-m-d') . '.json';

        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"', true);
        $this->app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $this->app->sendHeaders();

        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $this->app->close();
    }

    /**
     * Imports a JSON file of an export (tool "Export and import"): the categories below the chosen parent, the configuration
     * when asked.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function importCategories(): void
    {
        if (!$this->toolAllowed('transfer')) {
            return;
        }

        $file = $this->input->files->get('import_file', [], 'raw');

        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || (int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_TRANSFER_ERROR_FILE'), 'error');

            return;
        }

        $data  = json_decode((string) file_get_contents($file['tmp_name']), true);
        $error = KunenaCategoryTransfer::validate($data);

        if ($error !== null) {
            $this->app->enqueueMessage(Text::_($error), 'error');

            return;
        }

        $parent = $this->input->post->getInt('parent', 0);

        if ($parent > 0 && !KunenaCategoryHelper::get($parent)->exists()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_TRANSFER_ERROR_PARENT'), 'error');

            return;
        }

        $result = KunenaCategoryTransfer::importOnSite(
            $data,
            $parent,
            (bool) $this->input->post->getInt('unpublished', 0),
            (bool) $this->input->post->getInt('with_config', 0)
        );

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_TRANSFER_N_IMPORTED', $result['categories']), 'success');

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_TRANSFER_N_FAILED', $result['failed']), 'warning');
        }

        if ($result['config']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_TRANSFER_N_CONFIG', $result['config']), 'success');
        }
    }

    /**
     * Sends a test e-mail with the sender of the forum (tool "Test email").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function sendTestMail(): void
    {
        if (!$this->toolAllowed('mailtest')) {
            return;
        }

        $to     = trim($this->input->post->getString('to', ''));
        $result = KunenaMailTest::send($to);

        if ($result['ok']) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_MAILTEST_SENT', $to), 'success');
        } else {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_MAILTEST_FAILED', $result['error']), 'error');
        }
    }

    /**
     * Sends a template of the e-mails of Kunena with sample data to an address (tool "E-mail templates").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function sendMailPreview(): void
    {
        $template = $this->input->post->getString('template', '');
        $language = $this->input->post->getString('language', '');

        if (!$this->toolAllowed('mailpreview&' . http_build_query(['template' => $template, 'language' => $language]))) {
            return;
        }

        $to     = trim($this->input->post->getString('to', ''));
        $result = KunenaMailPreview::sendOnSite($template, $language, $to);

        if ($result['ok']) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_MAILTEST_SENT', $to), 'success');
        } else {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_MAILTEST_FAILED', Text::_($result['error'])), 'error');
        }
    }

    /**
     * Saves the texts of a mail template for a language (tool "E-mail templates"), as Joomla does in System, Mail Templates.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function saveMailTemplate(): void
    {
        $template = $this->input->post->getString('template', '');
        $language = $this->input->post->getString('language', '');

        if (!$this->toolAllowed('mailpreview&' . http_build_query(['template' => $template, 'language' => $language]))) {
            return;
        }

        // The subject and the text are plain text; the HTML goes through the text filters of Joomla, as in its own form.
        $texts = [
            'subject'  => $this->input->post->get('subject', '', 'raw'),
            'body'     => $this->input->post->get('body', '', 'raw'),
            'htmlbody' => ComponentHelper::filterText((string) $this->input->post->get('htmlbody', '', 'raw')),
        ];
        $error = KunenaMailPreview::saveOnSite($template, $language, $texts);

        if ($error !== '') {
            $this->app->enqueueMessage(Text::_($error), 'error');

            // The form shows the refused texts again: it had the stored ones, and everything which was typed was gone.
            $this->app->setUserState('com_kunena.tools.mailpreview.typed', $texts + ['template' => $template, 'language' => $language]);

            return;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_MAILS_SAVED'), 'success');

        // A tag which the template does not know is sent as it is: most likely a typing error.
        $edit    = KunenaMailPreview::editableOnSite($template, $language);
        $unknown = KunenaMailPreview::unknownTags(implode(' ', $texts), $edit['tags'] ?? []);

        if ($unknown) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_TOOLS_MAILS_UNKNOWN_TAGS', '{' . implode('}, {', $unknown) . '}'), 'warning');
        }
    }

    /**
     * Downloads the settings which differ from the defaults (tool "Settings snapshot").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function exportSettings(): void
    {
        if (!$this->toolAllowed('settings')) {
            return;
        }

        $json = KunenaSettingsSnapshot::exportOnSite();
        $name = 'kunena-settings-' . gmdate('Y-m-d') . '.json';

        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"', true);
        $this->app->setHeader('Content-Length', (string) \strlen($json), true);
        $this->app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $this->app->sendHeaders();

        echo $json;

        $this->app->close();
    }

    /**
     * Reads an uploaded snapshot and shows what it changes (tool "Settings snapshot").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function previewSettings(): void
    {
        if (!$this->toolAllowed('settings')) {
            return;
        }

        $file     = (array) $this->input->files->get('snapshot', [], 'raw');
        $path     = (string) ($file['tmp_name'] ?? '');
        $settings = $path !== '' && is_uploaded_file($path) && (int) ($file['size'] ?? 0) <= KunenaSettingsSnapshot::MAX_FILE
            ? KunenaSettingsSnapshot::read((string) file_get_contents($path)) : null;

        if ($settings === null) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SETTINGS_BAD_FILE'), 'error');

            return;
        }

        $this->app->setUserState('com_kunena.admin.tools.settings', $settings);
    }

    /**
     * Saves the settings of the uploaded snapshot (tool "Settings snapshot").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function importSettings(): void
    {
        if (!$this->toolAllowed('settings')) {
            return;
        }

        $settings = $this->app->getUserState('com_kunena.admin.tools.settings');
        $this->app->setUserState('com_kunena.admin.tools.settings', null);

        if (!\is_array($settings)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_SETTINGS_NO_PREVIEW'), 'warning');

            return;
        }

        $before = KunenaSettingsHistory::paramsOnSite();
        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_SETTINGS_N_SAVED', KunenaSettingsSnapshot::importOnSite($settings)), 'success');
        KunenaSettingsHistory::recordOnSite($before, 'import');
    }

    /**
     * Forgets the uploaded snapshot (tool "Settings snapshot").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function cancelSettings(): void
    {
        if (!$this->toolAllowed('settings')) {
            return;
        }

        $this->app->setUserState('com_kunena.admin.tools.settings', null);
    }

    /**
     * Copies the access of a category to others (tool "Copy category permissions").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function copyPermissions(): void
    {
        $source  = $this->input->post->getInt('source', 0);
        $targets = ArrayHelper::toInteger((array) $this->input->post->get('targets', [], 'array'));
        $mods    = (bool) $this->input->post->getInt('moderators', 0);

        if (!$this->toolAllowed('copypermissions&' . http_build_query(['source' => $source, 'targets' => $targets, 'moderators' => (int) $mods]))) {
            return;
        }

        $result = KunenaCategoryPermissions::copyOnSite($source, $targets, $mods);

        $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_COPYPERMS_N_CHANGED', $result['changed']), $result['changed'] ? 'success' : 'info');

        if ($result['failed']) {
            $this->app->enqueueMessage(Text::plural('COM_KUNENA_TOOLS_COPYPERMS_N_FAILED', $result['failed']), 'warning');
        }
    }

    /**
     * Gives a mail template the texts of Kunena again for a language (tool "E-mail templates").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function resetMailTemplate(): void
    {
        $template = $this->input->post->getString('template', '');
        $language = $this->input->post->getString('language', '');

        if (!$this->toolAllowed('mailpreview&' . http_build_query(['template' => $template, 'language' => $language]))) {
            return;
        }

        KunenaMailPreview::resetOnSite($template, $language);
        $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_MAILS_RESET_DONE'), 'success');
    }
}
