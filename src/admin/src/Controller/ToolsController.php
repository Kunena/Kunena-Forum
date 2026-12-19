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
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Session\Session;
use Kunena\Forum\Administrator\Controller\Tools\ToolsFilesTrait;
use Kunena\Forum\Administrator\Controller\Tools\ToolsPostsTrait;
use Kunena\Forum\Administrator\Controller\Tools\ToolsRepairTrait;
use Kunena\Forum\Administrator\Controller\Tools\ToolsTransferTrait;
use Kunena\Forum\Administrator\Controller\Tools\ToolsUsersTrait;
use Kunena\Forum\Libraries\Forum\KunenaDiagnostics;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaScheduledTasks;

/**
 * Kunena Cpanel Controller
 *
 * @since   Kunena 2.0
 */
class ToolsController extends FormController
{
    use ToolsFilesTrait;
    use ToolsPostsTrait;
    use ToolsRepairTrait;
    use ToolsTransferTrait;
    use ToolsUsersTrait;

    /**
     * @var     null|string
     * @since   Kunena 2.0
     */
    protected mixed $baseurl = null;

    /**
     * Construct
     *
     * @param   array  $config  config
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $lang = $this->app->getLanguage();
        $lang->load('com_kunena.controllers', KPATH_ADMIN);
        // The messages of the tools of Kunena 8.0 are with their pages.
        $lang->load('com_kunena.views', KPATH_ADMIN);
        $this->baseurl = 'administrator/index.php?option=com_kunena&view=tools';
    }

    /**
     * Diagnostics
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function diagnostics(): void
    {
        if (!Session::checkToken('get')) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl, false));

            return;
        }

        // The right of the other tools which change data (toolAllowed()): the repairs and the deletes of the diagnostics needed the
        // token only.
        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect(KunenaRoute::_($this->baseurl . '&layout=diagnostics', false));

            return;
        }

        // A check of the list only: any method fix_<name> or delete_<name> of the class ran (also an old one of no check).
        $fix    = KunenaDiagnostics::isCheck($this->input->getCmd('fix', '')) ? $this->input->getCmd('fix') : '';
        $delete = KunenaDiagnostics::isCheck($this->input->getCmd('delete', '')) ? $this->input->getCmd('delete') : '';

        if ($fix) {
            $success = KunenaDiagnostics::fix($fix);

            if (!$success) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_DIAGNOSTICS_FIX_FAILED', $fix), 'error');
            }
        } elseif ($delete) {
            $success = KunenaDiagnostics::delete($delete);

            if (!$success) {
                $this->app->enqueueMessage(Text::sprintf('COM_KUNENA_DIAGNOSTICS_DELETE_FAILED', $delete), 'error');
            }
        }

        $this->setRedirect(KunenaRoute::_($this->baseurl . '&layout=diagnostics', false));
    }

    /**
     * Method to just redirect to main manager in case of use of cancel button
     *
     * @param   string|null  $key  key
     *
     * @return  void
     *
     * @since   Kunena 4.0
     *
     * @throws  Exception
     */
    public function cancel($key = null)
    {
        $this->app->redirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * System Report
     *
     * @return  void
     *
     * @since   Kunena 2.0
     *
     * @throws  Exception
     */
    public function systemReport(): void
    {
        $this->setRedirect(KunenaRoute::_($this->baseurl, false));
    }

    /**
     * Runs a scheduled task of Kunena now (tool "Scheduled tasks").
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    public function runScheduledTask(): void
    {
        if (!$this->toolAllowed('scheduledtasks')) {
            return;
        }

        $result = KunenaScheduledTasks::run($this->input->post->getInt('task_id', 0));

        if ($result['ok']) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_TOOLS_TASKS_RUN_DONE'), 'success');
        } else {
            $this->app->enqueueMessage(
                $result['code'] === null ? Text::_('COM_KUNENA_TOOLS_TASKS_RUN_NOT_FOUND') : Text::sprintf('COM_KUNENA_TOOLS_TASKS_RUN_FAILED', $result['code']),
                'error'
            );
        }
    }

    /**
     * A text of the database in a message: no markup.
     *
     * @param   string  $text  The text.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    private function escapeText(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /**
     * The checks of a tool which changes the site: the token of the form and an administrator of Kunena. Sets the redirect back
     * to the layout of the tool in any case.
     *
     * @param   string  $layout  The layout of the tool, with its query when it has one.
     *
     * @return  boolean  True when the tool may go on.
     *
     * @since   Kunena 8.0
     *
     * @throws  Exception
     */
    private function toolAllowed(string $layout): bool
    {
        $this->setRedirect(KunenaRoute::_($this->baseurl . '&layout=' . $layout, false));

        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_KUNENA_ERROR_TOKEN'), 'error');

            return false;
        }

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return false;
        }

        return true;
    }
}
