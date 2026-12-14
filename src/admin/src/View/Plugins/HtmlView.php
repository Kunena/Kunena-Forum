<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_plugins
 *
 * @copyright   Copyright (C) 2005 - 2013 Open Source Matters, Inc. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Kunena\Forum\Administrator\View\Plugins;

\defined('_JEXEC') or die;

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Kunena\Forum\Administrator\Helper\ConfigHelper;

/**
 * View class for a list of plugins.
 *
 * @package     Joomla.Administrator
 * @subpackage  com_plugins
 *
 * @since       Kunena 1.5
 */
class HtmlView extends BaseHtmlView
{
    /**
     * Form object for search filters
     *
     * @var    Form
     * @since  4.0.0
     */
    public mixed $filterForm = null;

    /**
     * The active search filters
     *
     * @var    array
     * @since  4.0.0
     */
    public mixed $activeFilters = null;

    /**
     * An array of items
     *
     * @var  array
     * @since  4.0.0
     */
    protected $items;

    /**
     * The pagination object
     *
     * @var    Pagination
     * @since  4.0.0
     */
    protected mixed $pagination = null;

    /**
     * The model state
     *
     * @since  6.0
     */
    protected mixed $state = null;

    /**
     * Display the view
     *
     * @param   string|null  $tpl  tpl
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function display($tpl = null)
    {
        $model               = $this->getModel();
        $this->items         = $model->getItems();
        $this->state         = $model->getState();
        $this->pagination    = $model->getPagination();
        $this->filterForm    = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        $lang = Factory::getApplication()->getLanguage();

        foreach ($this->items as $item) {
            $source    = JPATH_PLUGINS . '/' . $item->folder . '/' . $item->element;
            $extension = 'plg_' . $item->folder . '_' . $item->element;
            $lang->load($extension . '.sys', JPATH_ADMINISTRATOR, null, false, false)
                || $lang->load($extension . '.sys', $source, null, false, false)
                || $lang->load($extension . '.sys', JPATH_ADMINISTRATOR, $lang->getDefault(), false, false)
                || $lang->load($extension . '.sys', $source, $lang->getDefault(), false, false);
            $item->name = Text::_($item->name);
        }

        $this->user = Factory::getApplication()->getIdentity();

        // An error of the database is an exception of the model (KunenaListModelTrait): getErrors() is deprecated.

        $this->addToolbar();

        return parent::display($tpl);
    }

    /**
     * Add the page title and toolbar.
     *
     * @return  void The HTML code for the select tag
     *
     * @since   Kunena 1.6
     */
    protected function addToolbar(): void
    {
        // Get the toolbar object instance
        $toolbar = $this->getDocument()->getToolbar();

        // Set the title bar text
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_PLUGIN_MANAGER'), 'puzzle');

        $canDo   = ContentHelper::getActions('com_plugins');
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_PLUGINS_MANAGER_PLUGINS'), 'plug plugin');

        if ($canDo->get('core.manage') && $canDo->get('core.edit.state')) {
            $toolbar->publish('plugins.publish', 'JTOOLBAR_ENABLE')->listCheck(true);
            $toolbar->unpublish('plugins.unpublish', 'JTOOLBAR_DISABLE')->listCheck(true);
            $toolbar->checkin('plugins.checkin');
        }

        // The extensions of kunena.org, installed by the installer of Joomla: for a user who may use it.
        if ($this->getCurrentUser()->authorise('core.manage', 'com_installer')) {
            $toolbar->linkButton('install', 'COM_KUNENA_EXTENSIONS_INSTALL_BUTTON')
                ->url(Route::_('index.php?option=com_kunena&view=extensions', false))
                ->icon('icon-download');
        }

        $canDo = ContentHelper::getActions('com_kunena');

        if ($canDo->get('core.admin') || $canDo->get('core.options')) {
            $toolbar->linkButton('options', 'JTOOLBAR_OPTIONS')->url(ConfigHelper::link());
        }

        $helpUrl = 'https://docs.kunena.org/en/manual/backend/plugins';
        $toolbar->help('COM_KUNENA', false, $helpUrl);
    }
}
