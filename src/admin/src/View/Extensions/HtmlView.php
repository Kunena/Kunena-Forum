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

namespace Kunena\Forum\Administrator\View\Extensions;

\defined('_JEXEC') or die();

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;

/**
 * Kunena > Plugins > Install: the extensions of kunena.org which fit this Kunena, each installed with the installer of Joomla
 * (Install from URL) and the file of kunena.org.
 *
 * @since   Kunena 8.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * The extensions of the list (ExtensionsModel::getItems()).
     *
     * @var    array<int, array<string, mixed>>
     * @since  Kunena 8.0
     */
    protected array $items = [];

    /**
     * Why the list could not be read, '' when it was.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected string $failure = '';

    /**
     * The series of this Kunena: 8.0.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    protected string $series = '';

    /**
     * Display the view.
     *
     * @param   string|null  $tpl  The template.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     *
     * @throws  NotAllowed  For a user who may not install extensions in Joomla.
     */
    public function display($tpl = null)
    {
        // The installer of Joomla checks it again: the page shows nothing to a user who could not use it.
        if (!$this->getCurrentUser()->authorise('core.manage', 'com_installer')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $model         = $this->getModel();
        $this->items   = $model->getItems(Factory::getApplication()->getInput()->getInt('refresh', 0) === 1);
        $this->failure = $model->getFailure();
        $this->series  = KunenaForum::versionMajor();

        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * The title and the toolbar.
     *
     * @return  void
     *
     * @since   Kunena 8.0
     */
    protected function addToolbar(): void
    {
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_EXTENSIONS_TITLE'), 'puzzle-piece');

        $toolbar->linkButton('back', 'JTOOLBAR_BACK')
            ->url(Route::_('index.php?option=com_kunena&view=plugins', false))
            ->icon('icon-arrow-left');
        $toolbar->linkButton('refresh', 'COM_KUNENA_EXTENSIONS_REFRESH')
            ->url(Route::_('index.php?option=com_kunena&view=extensions&refresh=1', false))
            ->icon('icon-refresh');
        $toolbar->help('COM_KUNENA', false, 'https://docs.kunena.org/en/manual/backend/plugins');
    }
}
