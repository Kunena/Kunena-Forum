<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Models
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Model;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Client\ClientHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\MVC\Model\FormModel;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Template\KunenaTemplateHelper;
use stdClass;

/**
 * template Model for Kunena
 *
 * @since  6.0
 */
class TemplateModel extends AdminModel
{
    /**
     * The component of the model. Joomla reads it from the namespace of the class (what follows "\Component\"), which the namespace
     * of Kunena has not: it made "com_m" of it.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected $option = 'com_kunena';

    /**
     * @see     FormModel::getForm()
     *
     * @param   array  $data      data
     *
     * @param   bool   $loadData  loadData
     *
     * @return  Form|false  The form, false when it does not load (the reason is shown as a message).
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function getForm($data = [], $loadData = true): Form|false
    {
        $app = Factory::getApplication();

        // Load the configuration definition file.
        $template = $this->getState('template');
        $xml      = KunenaTemplate::getInstance($template)->getConfigXml();

        // Get the form.
        try {
            $form = $this->loadForm('com_kunena.template', $xml, ['control' => 'jform', 'load_data' => $loadData, 'file' => false], true, '//config');
        } catch (Exception $e) {
            $app->enqueueMessage($e->getMessage(), 'error');
        }

        if (empty($form)) {
            return false;
        }

        return $form;
    }

    /**
     * @return  boolean|stdClass
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function getTemplateDetails()
    {
        $app = Factory::getApplication();

        $template = $app->getUserState('kunena.edit.template');
        $details  = KunenaTemplateHelper::parseXmlFile((string) $template);

        if (empty($template)) {
            $template = $this->getState('template');
            $details  = KunenaTemplateHelper::parseXmlFile((string) $template);
        }

        return $details;
    }

    /**
     * @return  string|null
     *
     * @since   Kunena 6.0
     */
    public function getFileScssParsed()
    {
        $app = Factory::getApplication();

        $template = $app->getUserState('kunena.templatename');
        $filename = $app->getUserState('kunena.editscss.filename');

        $file    = KPATH_SITE . '/template/' . $template . '/assets/scss/' . $filename;
        $content = $this->takeUnwritten($file) ?? @file_get_contents($file);

        if ($content === false) {
            return null;
        }

        return self::fieldText($content);
    }

    /**
     * @return  string|null
     *
     * @since   Kunena 6.0
     */
    public function getFileContentParsed()
    {
        $app = Factory::getApplication();

        $filename = $app->getUserState('kunena.editCss.filename');
        $file     = KPATH_MEDIA . '/core/css/' . $filename;
        $content  = $this->takeUnwritten($file) ?? @file_get_contents($file);

        if ($content === false) {
            return null;
        }

        return self::fieldText($content);
    }

    /**
     * What was typed in this file when it could not be written (TemplateController::keepUnwritten()), once.
     *
     * @param   string  $file  The path of the file.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function takeUnwritten(string $file): ?string
    {
        $app       = Factory::getApplication();
        $unwritten = $app->getUserState('com_kunena.edit.template.file');
        $app->setUserState('com_kunena.edit.template.file', null);

        return \is_array($unwritten) && ($unwritten['file'] ?? '') === $file ? (string) $unwritten['content'] : null;
    }

    /**
     * The content of a file for the text field of the editor. A file which is not saved as UTF-8 (an "é" of an older editor in a comment) is
     * converted: htmlspecialchars() gives nothing for it, so the field was empty, and saving it emptied the file.
     *
     * @param   string  $content  The content of the file.
     *
     * @since   Kunena 8.0
     */
    private static function fieldText(string $content): string
    {
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return htmlspecialchars($content, ENT_COMPAT, 'UTF-8');
    }

    /**
     * Method to populate the model state automatically.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     * @param   string|null  $ordering   ordering
     * @param   string|null  $direction  direction
     *
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function populateState($ordering = null, $direction = null): void
    {
        // List state information.
        $context = 'com_kunena.admin.templates';

        $app = Factory::getApplication();

        // Adjust the context to support modal layouts.
        $layout = $app->getInput()->get('layout');

        if ($layout) {
            $context .= '.' . $layout;
        }

        // Edit state information
        $value = $this->getUserStateFromRequest($context . '.edit', 'name', '', 'cmd');
        $this->setState('template', $value);

        $app->setUserState('kunena.edit.templatename', $value);
    }

    /**
     * @param   string  $key        key
     * @param   string  $request    request
     * @param   mixed   $default    default
     * @param   string  $type       type
     * @param   bool    $resetPage  resetPage
     *
     * @return  mixed|null
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function getUserStateFromRequest(string $key, string $request, $default = null, $type = 'none', $resetPage = true)
    {
        $app      = Factory::getApplication();
        $input    = $app->getInput();
        $oldState = $app->getUserState($key);
        $curState = $oldState ?? $default;
        $newState = $input->get($request, null, $type);

        // Another filter starts at the first page. One which is not in the request did not change: the next page never opened.
        if ($newState !== null && $curState != $newState && $resetPage) {
            $input->set('limitstart', 0);
        }

        // Save the new value only if it is set in this request.
        if ($newState !== null) {
            $app->setUserState($key, $newState);
        } else {
            $newState = $curState;
        }

        return $newState;
    }

    /**
     * @return  boolean
     *
     * @since   Kunena 6.0
     */
    public function getFTPCredentials()
    {
        // Set FTP credentials, if given
        return ClientHelper::setCredentialsFromRequest('ftp');
    }

    /**
     * Load the data associated with the form
     *
     * @return array|mixed
     * @throws Exception
     * @since Kunena 3.0
     * @see   FormModel::loadFormData()
     */
    protected function loadFormData()
    {
        // The settings which could not be written (TemplateController::internalSaveParamFile()): once, and of this template only.
        $app      = Factory::getApplication();
        $template = $this->getState('template');
        $refused  = $app->getUserState('com_kunena.edit.template.data');
        $app->setUserState('com_kunena.edit.template.data', null);

        if (\is_array($refused) && ($refused['template'] ?? '') === $template && !empty($refused['params'])) {
            return $refused['params'];
        }

        return KunenaTemplate::getInstance($template)->params->toArray();
    }
}
