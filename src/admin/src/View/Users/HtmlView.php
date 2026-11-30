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

namespace Kunena\Forum\Administrator\View\Users;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Button\DropdownButton;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Kunena\Forum\Administrator\Helper\ConfigHelper;

/**
 * Users view for Kunena backend
 *
 * @since   Kunena 1.X
 */
class HtmlView extends BaseHtmlView
{
    /**
     * The model state
     *
     * @since  6.0
     */
    protected mixed $state = null;

    /**
     * DisplayDefault
     *
     * @param   string|null  $tpl  tpl
     *
     * @return  mixed
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function display($tpl = null)
    {
        $model               = $this->getModel();
        $this->users         = $model->getItems();
        $this->state         = $model->getState();
        $this->pagination    = $model->getPagination();
        $this->modCatList    = $model->getModcatsList();
        $this->filterForm    = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        // The categories of the subscriptions: a list of its own (the moderators have the other one, in the same form).
        $this->subscribeCatList = $model->getSubscribeCatsList();

        $this->addToolbar();

        return parent::display($tpl);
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
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_USER_MANAGER'), 'users');
        ToolbarHelper::editList('users.edit');

        $toolbar->standardButton(
            'cancel',
            'COM_KUNENA_LOGOUT',
            'users.logout'
        )
            ->listCheck(true);

        /** @var  DropdownButton $dropdown */
        $dropdown = $toolbar->dropdownButton('status-group')
            ->text('JTOOLBAR_CHANGE_STATUS')
            ->toggleSplit(false)
            ->icon('icon-ellipsis-h')
            ->buttonClass('btn btn-action')
            ->listCheck(true);

        $childBar = $dropdown->getChildToolbar();
        $childBar->standardButton('move', 'COM_KUNENA_MOVE_USERMESSAGES', 'users.move')
            ->listCheck(true);
        $childBar->standardButton('trash', 'COM_KUNENA_TRASH_USERMESSAGES', 'users.trashusermessages')
            ->listCheck(true);
        // Asked first, as the other deletes of the backend: one click deleted the accounts of Joomla (with their data of the
        // forum) or all their subscriptions, which cannot be undone.
        $childBar->confirmButton('delete', 'JTOOLBAR_DELETE', 'users.remove')
            ->message('JGLOBAL_CONFIRM_DELETE')
            ->listCheck(true);
        $childBar->confirmButton('delete', 'COM_KUNENA_REMOVE_CATSUBSCRIPTIONS', 'users.removecatsubscriptions')
            ->message('JGLOBAL_CONFIRM_DELETE')
            ->listCheck(true);
        $childBar->confirmButton('delete', 'COM_KUNENA_REMOVE_TOPICSUBSCRIPTIONS', 'users.removetopicsubscriptions')
            ->message('JGLOBAL_CONFIRM_DELETE')
            ->listCheck(true);

        $childBar->popupButton('batch', 'COM_KUNENA_VIEW_USERS_TOOLBAR_ASSIGN_MODERATORS')
            ->selector('joomla-dialog-moderators')
            ->listCheck(true);
        // $childBar->popupButton('batch', 'COM_KUNENA_VIEW_USERS_TOOLBAR_ASSIGN_MODERATORS')
        //     ->popupType('inline')
        //     ->textHeader(Text::_('COM_KUNENA_VIEW_USERS_TOOLBAR_ASSIGN_MODERATORS'))
        //     ->url('#joomla-dialog-moderators')
        //     ->modalWidth('800px')
        //     ->modalHeight('fit-content')
        //     ->listCheck(true);

        $childBar->popupButton('batch', 'COM_KUNENA_VIEW_USERS_TOOLBAR_SUBSCRIBE_USERS_CATEGORIES')
            ->selector('joomla-dialog-subscribecatsusers')
            ->listCheck(true);
        //    $childBar->popupButton('batch', 'COM_KUNENA_VIEW_USERS_TOOLBAR_SUBSCRIBE_USERS_CATEGORIES')
        //         ->popupType('inline')
        //         ->textHeader(Text::_('COM_KUNENA_VIEW_USERS_TOOLBAR_SUBSCRIBE_USERS_CATEGORIES'))
        //         ->url('#joomla-dialog-subscribecatsusers')
        //         ->modalWidth('800px')
        //         ->modalHeight('fit-content')
        //         ->listCheck(true);

        $canDo = ContentHelper::getActions('com_kunena');

        if ($canDo->get('core.admin') || $canDo->get('core.options')) {
            $toolbar->linkButton('options', 'JTOOLBAR_OPTIONS')->url(ConfigHelper::link());
        }

        $helpUrl = 'https://docs.kunena.org/en/manual/backend/users';
        $toolbar->help('COM_KUNENA', false, $helpUrl);
    }
}
