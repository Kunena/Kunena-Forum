<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Views
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\View\Templates;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Kunena\Forum\Administrator\Helper\ConfigHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;

/**
 * Templates view for Kunena backend
 *
 * @since   Kunena 6.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var mixed
     * @since Kunena 6.0
     */
    public mixed $templates = [];

    /**
     * The templates of kunena.org which fit this Kunena (TemplatesModel::getKunenaOrgTemplates()).
     *
     * @var    array<int, array<string, mixed>>
     * @since  Kunena 8.0
     */
    public array $kunenaOrgItems = [];

    /**
     * Why the list of kunena.org could not be read, '' when it was.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    public string $kunenaOrgFailure = '';

    /**
     * The series of this Kunena: 8.0.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    public string $kunenaOrgSeries = '';

    /**
     * @param   string|null  $tpl  tpl
     *
     * @return  void
     *
     * @throws Exception
     * @since   Kunena 6.0
     */
    public function display($tpl = null)
    {
        $model            = $this->getModel();
        $this->templates  = $model->getTemplates();
        $this->pagination = $model->getPagination();

        // The templates of kunena.org, under the installed ones (&refresh=1 reads the list of kunena.org again).
        $kunenaOrg               = $model->getKunenaOrgTemplates(Factory::getApplication()->getInput()->getInt('refresh', 0) === 1);
        $this->kunenaOrgItems    = $kunenaOrg['items'];
        $this->kunenaOrgFailure  = $kunenaOrg['failure'];
        $this->kunenaOrgSeries   = KunenaForum::versionMajor();

        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * Add the page title and toolbar.
     *
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function addToolbar(): void
    {
        // Get the toolbar object instance
        $toolbar = $this->getDocument()->getToolbar();

        // Set the title bar text
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_TEMPLATE_MANAGER'), 'color-palette');

        $toolbar->addNew('template.addnew', 'COM_KUNENA_TEMPLATES_NEW_TEMPLATE');
        ToolbarHelper::custom('template.edit', 'edit', 'edit', 'COM_KUNENA_EDIT');
        ToolbarHelper::custom('template.publish', 'star', 'star', 'COM_KUNENA_A_TEMPLATE_MANAGER_DEFAULT');
        // Asked first: the folder of the template is deleted, with the changes of the site in it.
        ToolbarHelper::deleteList('COM_KUNENA_TOOLS_CONFIRM', 'template.uninstall', 'COM_KUNENA_A_TEMPLATE_MANAGER_UNINSTALL');
        ToolbarHelper::custom('template.chooseCss', 'edit', 'edit', 'COM_KUNENA_A_TEMPLATE_MANAGER_EDITCSS');
        ToolbarHelper::custom('template.chooseScss', 'edit', 'edit', 'COM_KUNENA_A_TEMPLATE_MANAGER_EDITSCSS');

        $canDo = ContentHelper::getActions('com_kunena');

        if ($canDo->get('core.admin') || $canDo->get('core.options')) {
            ToolbarHelper::link(ConfigHelper::link(), 'JTOOLBAR_OPTIONS', 'options');
        }

        $helpUrl = 'https://docs.kunena.org/en/manual/backend/templates/add-template';
        ToolbarHelper::help('COM_KUNENA', false, $helpUrl);
    }
}
