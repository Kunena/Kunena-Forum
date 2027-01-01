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
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Session\Session;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Cache\KunenaCacheHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Template\KunenaTemplateHelper;

/**
 * Kunena Template Controller
 *
 * @since   Kunena 6.0
 */
class TemplateController extends FormController
{
    /**
     * @var     null|string
     * @since   Kunena 6.0
     */
    protected mixed $baseurl = null;

    /**
     * @var     KunenaConfig
     * @since   Kunena 6.0
     */
    public mixed $config = null;

    public mixed $baseurlTemplate = null;

    /**
     * @var     array
     * @since   Kunena 2.0
     */
    protected mixed $locked = ['aurelia', 'agora'];

    /**
     * @param   array                         $config   An optional associative array of configuration settings.
     * @param   MVCFactoryInterface|null      $factory  The factory.
     * @param   CMSApplicationInterface|null  $app      The CMSApplication for the dispatcher
     * @param   Input|null                    $input    Input
     *
     * @throws Exception
     * @since   Kunena 2.0
     *
     * @see     BaseController
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null, $app = null, $input = null)
    {
        parent::__construct($config, $factory, $app, $input);

        $this->baseurl         = 'administrator/index.php?option=com_kunena&view=templates';
        $this->baseurlTemplate = 'administrator/index.php?option=com_kunena&view=template';
        $this->config          = KunenaFactory::getConfig();
    }

    /**
     * Save template settings
     *
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function save($key = null, $urlVar = null)
    {
        $template = $this->input->getCmd('templatename', '');
        KunenaFactory::loadLanguage('com_kunena.controllers', 'admin');

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // As restore() and the edit of the files: the settings go into a file of the template and from there into its pages and its CSS.
        if (!KunenaTemplateHelper::canChangeFiles()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$template) {
            $this->app->enqueueMessage(
                Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' .
                    Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'),
                'error',
            );

            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Uninstalled while its settings were open: the save made its folder again, with the settings only.
        if (!$this->isSafeTemplateName($template) || !KunenaTemplateHelper::parseXmlFile($template)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_FOUND'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->internalSaveParamFile($template)) {
            return;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_CONFIGURATION_SAVED'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Method to save param.ini file on filesystem.
     *
     * @param   string  $template  The name of the template.
     *
     * @return  boolean  False when the file cannot be written: the page of the settings comes back, with the message and what was chosen.
     *
     * @throws Exception
     * @since   Kunena 3.0
     */
    protected function internalSaveParamFile(string $template): bool
    {
        $params = $this->input->get('jform', [], 'array');

        if ($params['editorType'] == 'ckeditor') {
            $editorButtons = $this->saveCKeditorParamFile($params);
        } else {
            $editorButtons = $this->saveSCeditorParamFile($params);
        }

        $file = KPATH_SITE . '/template/' . $template . '/config/params.ini';

        if (\count($params) > 0) {
            if (\count($editorButtons) > 0) {
                $editorButtons           = implode(',', $editorButtons);
                $params['editorButtons'] = $editorButtons;
            } else {
                $params['editorButtons'] = '';
            }

            $registry = new Registry();
            $registry->loadArray($params);
            $txt    = $registry->toString('INI');
            $return = File::write($file, $txt);

            if (!$return) {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' . Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_FAILED_WRITE_FILE', $file), 'error');

                // The list of the templates came, and everything which was changed had to be chosen again (TemplateModel::loadFormData()).
                $this->app->setUserState('com_kunena.edit.template.data', ['template' => $template, 'params' => $params]);
                $this->setRedirect(KunenaRoute::_($this->baseurl . '&view=template&layout=edit&name=' . $template, false));

                return false;
            }
        }

        return true;
    }

    /**
     * Save param into ini file for CKeditor
     *
     * @param   array  $params  The parameters of the template.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    protected function saveCKeditorParamFile(array $params)
    {
        $editorButtons = [];

        if (!$params['Bold']) {
            $editorButtons[] = 'Bold';
        }

        if (!$params['Italic']) {
            $editorButtons[] = 'Italic';
        }

        if (!$params['Underline']) {
            $editorButtons[] = 'Underline';
        }

        if (!$params['Strike']) {
            $editorButtons[] = 'Strike';
        }

        if (!$params['Superscript']) {
            $editorButtons[] = 'Superscript';
        }

        if (!$params['Subscript']) {
            $editorButtons[] = 'Subscript';
        }

        if (!$params['JustifyRight']) {
            $editorButtons[] = 'JustifyRight';
        }

        if (!$params['JustifyLeft']) {
            $editorButtons[] = 'JustifyLeft';
        }

        if (!$params['JustifyBlock']) {
            $editorButtons[] = 'JustifyBlock';
        }

        if (!$params['JustifyCenter']) {
            $editorButtons[] = 'JustifyCenter';
        }

        if (!$params['RemoveFormat']) {
            $editorButtons[] = 'RemoveFormat';
        }

        if (!$params['Confidential']) {
            $editorButtons[] = 'Confidential';
        }

        if (!$params['Hidetext']) {
            $editorButtons[] = 'Hidetext';
        }

        if (!$params['Spoiler']) {
            $editorButtons[] = 'Spoiler';
        }

        if (!$params['Smiley']) {
            $editorButtons[] = 'Smiley';
        }

        if (!$params['Ebay']) {
            $editorButtons[] = 'Ebay';
        }

        if (!$params['X_Social']) {
            $editorButtons[] = 'X_Social';
        }

        if (!$params['Instagram']) {
            $editorButtons[] = 'Instagram';
        }

        if (!$params['Soundcloud']) {
            $editorButtons[] = 'Soundcloud';
        }

        if (!$params['Map']) {
            $editorButtons[] = 'Map';
        }

        if (!$params['FontSize']) {
            $editorButtons[] = 'FontSize';
        }

        if (!$params['TextColor']) {
            $editorButtons[] = 'TextColor';
        }

        if (!$params['Maximize']) {
            $editorButtons[] = 'Maximize';
        }

        if (!$params['Image']) {
            $editorButtons[] = 'Image';
        }

        if (!$params['Video']) {
            $editorButtons[] = 'Video';
        }

        if (!$params['Link_Unlink']) {
            $editorButtons[] = 'Link,Unlink';
        }

        if (!$params['BulletedList']) {
            $editorButtons[] = 'BulletedList';
        }

        if (!$params['NumberedList']) {
            $editorButtons[] = 'NumberedList';
        }

        if (!$params['Blockquote']) {
            $editorButtons[] = 'Blockquote';
        }

        if (!$params['Code']) {
            $editorButtons[] = 'Code';
        }

        return $editorButtons;
    }

    /**
     * Save param into ini file for SCeditor
     *
     * @param   array  $params  The parameters of the template.
     *
     * @return  array
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    protected function saveSCeditorParamFile(array $params)
    {
        // The parameters set into the $editorButtons array should be all in lowercase
        $editorButtons = [];

        if (!($params['Cut'] ?? 0)) {             // not selectable
            $editorButtons[] = 'cut';
        }

        if (!($params['Copy'] ?? 0)) {             // not selectable
            $editorButtons[] = 'copy';
        }

        if (!($params['Paste'] ?? 0)) {             // not selectable
            $editorButtons[] = 'pastetext';
        }

        if (!($params['Source'] ?? 0)) {             // not selectable
            $editorButtons[] = 'source';
        }

        if (!($params['Undo'] ?? 0)) {             // not selectable
            $editorButtons[] = 'undo,redo';
        }

        if (($params['Quote'] ?? 0)) {
            $editorButtons[] = 'quote';
        }

        if (($params['Bold'] ?? 0)) {
            $editorButtons[] = 'bold';
        }

        if (($params['Italic'] ?? 0)) {
            $editorButtons[] = 'italic';
        }

        if (($params['Underline'] ?? 0)) {
            $editorButtons[] = 'underline';
        }

        if (($params['Strike'] ?? 0)) {
            $editorButtons[] = 'strike';
        }

        if (($params['Superscript'] ?? 0)) {
            $editorButtons[] = 'superscript';
        }

        if (($params['Subscript'] ?? 0)) {
            $editorButtons[] = 'subscript';
        }

        if (($params['JustifyRight'] ?? 0)) {
            $editorButtons[] = 'right';
        }

        if (($params['JustifyLeft'] ?? 0)) {
            $editorButtons[] = 'left';
        }

        if (($params['JustifyBlock'] ?? 0)) {
            $editorButtons[] = 'justify';
        }

        if (($params['JustifyCenter'] ?? 0)) {
            $editorButtons[] = 'center';
        }

        if (($params['RemoveFormat'] ?? 0)) {
            $editorButtons[] = 'removeformat';
        }

        if (($params['Confidential'] ?? 0)) {
            $editorButtons[] = 'confidential';
        }

        if (($params['Hidetext'] ?? 0)) {
            $editorButtons[] = 'hidetext';
        }

        if (($params['Spoiler'] ?? 0)) {
            $editorButtons[] = 'spoiler';
        }

        if (($params['Smiley'] ?? 0)) {
            $editorButtons[] = 'emoticon';
        }

        if (($params['Ebay'] ?? 0)) {
            $editorButtons[] = 'ebay';
        }

        if (($params['X_Social'] ?? 0)) {
            $editorButtons[] = 'x_social';
        }

        if (($params['Instagram'] ?? 0)) {
            $editorButtons[] = 'instagram';
        }

        if (($params['Soundcloud'] ?? 0)) {
            $editorButtons[] = 'soundcloud';
        }

        if (($params['Map'] ?? 0)) {
            $editorButtons[] = 'map';
        }

        if (($params['FontSize'] ?? 0)) {
            $editorButtons[] = 'font,size';
        }

        if (($params['TextColor'] ?? 0)) {
            $editorButtons[] = 'color';
        }

        if (($params['Image'] ?? 0)) {
            $editorButtons[] = 'image';
        }

        if (($params['Video'] ?? 0)) {
            $editorButtons[] = 'video';
        }

        if (($params['Link_Unlink'] ?? 0)) {
            $editorButtons[] = 'link,unlink';
        }

        if (($params['BulletedList'] ?? 0)) {
            $editorButtons[] = 'bulletlist';
        }

        if (($params['NumberedList'] ?? 0)) {
            $editorButtons[] = 'orderedlist';
        }

        if (($params['Table'] ?? 0)) {
            $editorButtons[] = 'table';
        }

        if (($params['Horizontalrule'] ?? 0)) {
            $editorButtons[] = 'horizontalrule';
        }

        if (($params['Blockquote'] ?? 0)) {
            $editorButtons[] = 'quote';
        }

        if (($params['Code'] ?? 0)) {
            $editorButtons[] = 'code';
        }

        if (($params['Maximize'] ?? 0)) {
            $editorButtons[] = 'maximize';
        }

        return $editorButtons;
    }

    /**
     * Apply
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function applychanges(): void
    {
        $template = $this->input->getCmd('templatename', '');

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // As restore() and the edit of the files: the settings go into a file of the template and from there into its pages and its CSS.
        if (!KunenaTemplateHelper::canChangeFiles()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$template) {
            $this->app->enqueueMessage(
                Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' .
                    Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'),
                'error',
            );

            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Uninstalled while its settings were open: the save made its folder again, with the settings only.
        if (!$this->isSafeTemplateName($template) || !KunenaTemplateHelper::parseXmlFile($template)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_FOUND'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->internalSaveParamFile($template)) {
            return;
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_CONFIGURATION_SAVED'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl . '&view=template&layout=edit&name=' . $template, false));
    }

    /**
     * Method to restore the default settings of the template selected
     *
     * @throws  Exception
     * @since   Kunena 5.1
     */
    public function restore(): void
    {
        if (!Session::checkToken('request')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!KunenaTemplateHelper::canChangeFiles()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $template = $this->input->getCmd('templatename');

        if (!$this->isSafeTemplateName($template)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $file = KPATH_SITE . '/template/' . $template . '/config/params.ini';

        if (file_exists($file)) {
            $result = File::delete($file);

            if ($result) {
                File::write($file, '');
            }
        }

        $this->app->enqueueMessage(Text::_('COM_KUNENA_TEMPLATES_SETTINGS_RESTORED_SUCCESSFULLY'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Edit the template selected
     *
     * @param   string|null  $key     key
     * @param   string|null  $urlVar  url var
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function edit($key = null, $urlVar = null)
    {
        $cid      = $this->input->get('cid', [], 'array');
        $template = array_shift($cid);

        // The name of a folder in the templates, no path (../ would lead out of the folder of the templates).
        if (!$this->isSafeTemplateName($template)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $tBaseDir = KunenaPath::clean(KPATH_SITE . '/template');

        if (!is_dir($tBaseDir . '/' . $template)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_FOUND'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $template = KunenaPath::clean($template);
        $this->app->setUserState('kunena.edit.templatename', $template);

        $this->setRedirect(KunenaRoute::_($this->baseurl . "&view=template&layout=edit&name={$template}", false));
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function chooseScss(): void
    {
        $template     = $this->input->getArray(['cid' => '']);
        $templatename = array_shift($template['cid']);

        if (!$this->isSafeTemplateName($templatename)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->app->setUserState('kunena.templatename', $templatename);

        $tBaseDir = KunenaPath::clean(KPATH_SITE . '/template');

        if (!is_dir($tBaseDir . '/' . $templatename . '/assets/scss')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_NO_SCSS'), 'warning');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . "&layout=choosescss", false));
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function editscss(): void
    {
        $template     = $this->app->getInput()->getArray(['cid' => '']);
        $templatename = array_shift($template['cid']);

        $filename = $this->app->getInput()->get('filename');

        if (!$this->isSafeTemplateName($templatename) || !$this->isSafeFilename($filename, 'scss')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_WRONG_SCSS'), 'warning');

            // Back to the files of the template when only the file is wrong; a wrong template name is not put in the address.
            $back = $this->isSafeTemplateName($templatename) ? $this->baseurlTemplate . '&layout=choosescss&id=' . $templatename : $this->baseurl;
            $this->setRedirect(KunenaRoute::_($back, false));

            return;
        }

        $this->app->setUserState('kunena.templatename', $templatename);
        $this->app->setUserState('kunena.editscss.filename', $filename);

        $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . "&layout=editscss", false));
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function chooseCss(): void
    {
        $template     = $this->input->getArray(['cid' => '']);
        $templatename = array_shift($template['cid']);

        if (!$this->isSafeTemplateName($templatename)) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->app->setUserState('kunena.templatename', $templatename);

        $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . "&layout=choosecss", false));
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function editCss(): void
    {
        $template     = $this->app->getInput()->getArray(['cid' => '']);
        $templatename = array_shift($template['cid']);

        $filename = $this->app->getInput()->get('filename');

        if (!$this->isSafeTemplateName($templatename) || !$this->isSafeFilename($filename, 'css')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_WRONG_CSS'), 'error');

            // Back to the files of the template when only the file is wrong; a wrong template name is not put in the address.
            $back = $this->isSafeTemplateName($templatename) ? $this->baseurlTemplate . '&layout=choosecss&id=' . $templatename : $this->baseurl;
            $this->setRedirect(KunenaRoute::_($back, false));

            return;
        }

        $this->app->setUserState('kunena.editCss.tmpl', $templatename);
        $this->app->setUserState('kunena.editCss.filename', $filename);

        $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . "&layout=editcss", false));
    }

    /**
     * Check that a template folder name cannot point outside of the template folder.
     *
     * @param   mixed  $templatename  The template name from the request.
     *
     * @since   Kunena 8.0
     */
    protected function isSafeTemplateName($templatename): bool
    {
        return \is_string($templatename) && preg_match('/^[\w\-]+$/', $templatename) === 1;
    }

    /**
     * Check that a file name is a plain file name with the expected extension.
     *
     * @param   mixed   $filename   The file name from the request.
     * @param   string  $extension  The wanted extension, for example scss or css.
     *
     * @since   Kunena 8.0
     */
    protected function isSafeFilename($filename, string $extension): bool
    {
        // One name and one extension (custom.scss): a name with more of them (x.php.scss) was written into a folder which the
        // web server serves, and a server that maps .php by an extension anywhere in the name runs such a file.
        return \is_string($filename)
            && preg_match('/^[\w\-]+\.' . preg_quote($extension, '/') . '$/Di', $filename) === 1;
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function applyScss(): void
    {
        $this->internalSaveScss();
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function saveScss(): void
    {
        $this->internalSaveScss();
    }

    /**
     * Internal method to save Scss or apply changes
     *
     * @since   Kunena 6.0
     */
    protected function internalSaveScss(): void
    {
        $template     = $this->app->getInput()->getArray(['cid' => '']);
        $templatename = array_shift($template['cid']);

        $filename     = $this->app->getInput()->get('filename');
        $filecontent  = $this->app->getInput()->get('filecontent', '', 'raw');
        $task         = $this->app->getInput()->get('task');

        if (!Session::checkToken('post')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!KunenaTemplateHelper::canChangeFiles()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$templatename) {
            $this->app->enqueueMessage(
                Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': '
                    . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'),
                'error',
            );
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->isSafeTemplateName($templatename) || !$this->isSafeFilename($filename, 'scss')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_WRONG_SCSS'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $file   = KPATH_SITE . '/template/' . $templatename . '/assets/scss/' . $filename;
        $return = File::write($file, $filecontent);

        $ktemplate = KunenaFactory::getTemplate();
        $ktemplate->createCacheDir();

        // The file is saved, but the forum keeps its last style sheet until the error is fixed.
        if ($ktemplate->getScssError() !== '') {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_SCSS_NOT_COMPILED', htmlspecialchars($ktemplate->getScssError(), ENT_QUOTES, 'UTF-8')), 'warning');
        }

        if ($return && $task == 'applyScss') {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_FILE_SAVED'), 'success');
            $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . '&layout=editscss', false));
        } elseif (!$return && $task == 'applyScss') {
            $this->app->enqueueMessage(
                Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': '
                    . Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_FAILED_OPEN_FILE', $file),
                'error',
            );
            $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . '&layout=choosescss', false));
        } elseif ($return && $task == 'saveScss') {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_FILE_SAVED'), 'success');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));
        } else {
            $this->app->enqueueMessage(
                Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': '
                    . Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_FAILED_OPEN_FILE', $file),
                'error',
            );
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));
        }
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function applyCss(): void
    {
        $this->internalSaveCss();
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function saveCss(): void
    {
        $this->internalSaveCss();
    }

    /**
     * Internal method to save Css or apply changes
     *
     * @since   Kunena 6.0
     */
    protected function internalSaveCss(): void
    {
        $template     = $this->app->getInput()->getArray(['cid' => '']);
        $templatename = array_shift($template['cid']);
        $filename     = $this->app->getInput()->get('filename');
        $filecontent  = $this->app->getInput()->get('filecontent', '', 'raw');
        $task         = $this->app->getInput()->get('task');

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!KunenaTemplateHelper::canChangeFiles()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$templatename) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!$this->isSafeTemplateName($templatename) || !$this->isSafeFilename($filename, 'css')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_WRONG_CSS'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $file   = KPATH_MEDIA . '/core/css/' . $filename;
        $return = File::write($file, $filecontent);

        if ($return && $task == 'applyCss') {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_FILE_SAVED'), 'success');
            $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . "&layout=editcss", false));
        } elseif (!$return && $task == 'applyCss') {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' . Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_FAILED_OPEN_FILE', $file), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . "&layout=choosecss", false));
        } elseif ($return && $task == 'saveCss') {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_FILE_SAVED'), 'success');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED') . ': ' . Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_FAILED_OPEN_FILE', $file), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));
        }
    }

    /**
     * Add a new template
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function addnew()
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $this->setRedirect(KunenaRoute::_($this->baseurlTemplate . '&layout=addnew', false));
    }

    /**
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function publish(): void
    {
        $cid = $this->input->get('cid', [], 'array');
        $id  = array_shift($cid);

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // The default template is a setting: the right of the page with the settings (ConfigController::store()).
        $user = $this->app->getIdentity();

        if (!$user->authorise('core.admin', 'com_kunena') && !$user->authorise('core.options', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Only an installed template (its folder has the file of a Kunena template): any name was saved as the default, and every
        // page of the forum fell back to the template of a new install with the notice of an incompatible template.
        if ($id && (!$this->isSafeTemplateName($id) || !KunenaTemplateHelper::parseXmlFile($id))) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if ($id) {
            $this->config->template = $id;
            $this->config->save();
        }

        $template = KunenaFactory::getTemplate($id);
        $template->clearCache();

        $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DEFAULT_SELECTED'), 'success');
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Uninstall Kunena template
     *
     * @throws  Exception
     * @since   Kunena 2.0
     */
    public function uninstall(): void
    {
        $cid      = $this->input->get('cid', [], 'array');
        $id       = array_shift($cid);
        $template = $id;

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (!KunenaTemplateHelper::canInstall()) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Initialize variables
        $otemplate = $this->isSafeTemplateName($id) ? KunenaTemplateHelper::parseXmlFile($id) : false;

        if (!$otemplate) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NOT_SPECIFIED'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Whatever the case of the name: on Windows and macOS "Agora" is the folder agora, which was deleted.
        if (\in_array(strtolower((string) $id), array_map(strtolower(...), $this->locked), true)) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CTRL_TEMPLATES_ERROR_UNINSTALL_SYSTEM_TEMPLATE', $otemplate->name), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        if (KunenaTemplateHelper::isDefault($template)) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CTRL_TEMPLATES_ERROR_UNINSTALL_DEFAULT_TEMPLATE', $otemplate->name), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        $tpl = KPATH_SITE . '/template/' . $template;

        // A folder which is a link (a checkout of the sources, a shared folder): the files which it points to would be deleted.
        $real = realpath($tpl);

        if (is_link($tpl) || ($real !== false && $real !== realpath(KPATH_SITE . '/template') . DIRECTORY_SEPARATOR . basename($real))) {
            $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_CTRL_TEMPLATES_ERROR_UNINSTALL_SYSTEM_TEMPLATE', $otemplate->name), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // Delete the template directory
        if (is_dir($tpl)) {
            $retval = Folder::delete($tpl);

            // Clear all cache, just in case.
            KunenaCacheHelper::clearAll();

            if ($retval) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_UNINSTALL_SUCCESS', $id), 'success');
            } else {
                $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_OPERATION_FAILED'), 'error');
            }
        } else {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE') . ' ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_UNINSTALL') . ': ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DIR_NOT_EXIST'), 'error');
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }
}
