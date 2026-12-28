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

namespace Kunena\Forum\Administrator\View\Template;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Filesystem\Folder;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Template\KunenaTemplateChecksums;

/**
 * Template view for Kunena backend
 *
 * @since  Kunena 6.0
 */
class HtmlView extends BaseHtmlView
{
    public mixed $templatename = null;

    /**
     * @var    array|null  The modified and the missing files of the template, or null when it has no list of checksums.
     * @since  Kunena 8.0
     */
    public ?array $modifiedFiles = null;

    /**
     * The files of a list with the file of the own styles, also when that file does not exist yet.
     *
     * @param   array   $files  The names of the files in the folder.
     * @param   string  $own    The name of the file of the own styles.
     *
     * @return  array
     *
     * @since   Kunena 8.0
     */
    public static function withOwnFile(array $files, string $own): array
    {
        if (!\in_array($own, $files, true)) {
            $files[] = $own;
            sort($files);
        }

        return $files;
    }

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
        $app   = Factory::getApplication();
        $model = $this->getModel();

        if ($this->getLayout() == "choosecss") {
            $this->setToolBarChooseCss();
            $this->templatename = $app->getUserState('kunena.templatename');

            // The file of the own styles is in the list also before it exists: it is made when it is saved. The page made an empty
            // file when it was opened (a page which is only viewed wrote a file).
            $this->dir   = KPATH_MEDIA . '/core/css';
            $this->files = self::withOwnFile(is_dir($this->dir) ? Folder::files($this->dir, '\.css$', false, false) : [], 'custom.css');

            parent::display($tpl);

            return;
        } elseif ($this->getLayout() == "choosescss") {
            $this->setToolBarChooseScss();
            $this->templatename = $app->getUserState('kunena.templatename');

            // As the style sheets: custom.scss is in the list before it exists, and no file is made by opening the page.
            $this->dir   = KPATH_SITE . '/template/' . $this->templatename . '/assets/scss';
            $this->files = self::withOwnFile(is_dir($this->dir) ? Folder::files($this->dir, '\.scss$', false, false) : [], 'custom.scss');

            parent::display($tpl);

            return;
        } elseif ($this->getLayout() == "editscss") {
            $this->setToolBarEditScss();
            $this->templatename = $app->getUserState('kunena.templatename');
            $this->filename     = $app->getUserState('kunena.editscss.filename');
            $this->content      = $model->getFileScssParsed();

            $this->scss_path = KPATH_SITE . '/template/' . $this->templatename . '/assets/scss/' . $this->filename;
            $this->ftp       = $model->getFTPcredentials();

            parent::display($tpl);

            return;
        } elseif ($this->getLayout() == "editcss") {
            $this->setToolBarEditCss();
            $this->templatename = $app->getUserState('kunena.templatename');
            $this->filename     = $app->getUserState('kunena.editCss.filename');
            $this->content      = $model->getFileContentParsed();
            $this->cssPath      = KPATH_MEDIA . '/core/css/' . $this->filename;
            $this->ftp          = $model->getFTPcredentials();

            parent::display($tpl);

            return;
        } elseif ($this->getLayout() == "addnew") {
            $this->setToolBarAddnew();

            parent::display($tpl);

            return;
        }
        $this->form         = $model->getForm();
        $this->details      = $model->getTemplatedetails();
        $this->templatename = Factory::getApplication()->getUserState('kunena.edit.templatename');

        // A template has to be chosen in the list first: without a template there is nothing to edit.
        if (!$this->details || empty($this->templatename)) {
            Factory::getApplication()->redirect('index.php?option=com_kunena&view=templates');
        }

        // The files of the template which differ from its list of checksums; the name of the user state is not trusted as a path.
        $this->modifiedFiles = preg_match('/^[\w\-]+$/', (string) $this->templatename)
            ? KunenaTemplateChecksums::compare(KPATH_SITE . '/template', $this->templatename)
            : null;

        $template           = KunenaTemplate::getInstance($this->templatename);
        $template->initializeBackend();

        $this->templateFile = KPATH_SITE . '/template/' . $this->templatename . '/config/params.ini';

        if (!file_exists($this->templateFile) && is_dir(KPATH_SITE . '/template/' . $this->templatename . '/config/')) {
            $ourFileHandle = fopen($this->templateFile, 'w');

            if ($ourFileHandle) {
                fclose($ourFileHandle);
            }
        }

        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function setToolBarChooseCss(): void
    {
        ToolbarHelper::spacer();
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_TEMPLATE_MANAGER'), 'color-palette');
        ToolbarHelper::custom('template.editCss', 'edit.png', 'edit_f2.png', 'COM_KUNENA_A_TEMPLATE_MANAGER_EDITCSS');
        ToolbarHelper::spacer();
        ToolbarHelper::spacer();
        ToolbarHelper::cancel();
        ToolbarHelper::spacer();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function setToolBarChooseScss(): void
    {
        ToolbarHelper::spacer();
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_TEMPLATE_MANAGER'), 'color-palette');
        ToolbarHelper::custom('template.editScss', 'edit.png', 'edit_f2.png', 'COM_KUNENA_A_TEMPLATE_MANAGER_EDITSCSS');
        ToolbarHelper::spacer();
        ToolbarHelper::spacer();
        ToolbarHelper::cancel();
        ToolbarHelper::spacer();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function setToolBarEditScss(): void
    {
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_TEMPLATE_MANAGER'), 'color-palette');
        ToolbarHelper::spacer();
        ToolbarHelper::apply('template.applyScss');
        ToolbarHelper::spacer();
        ToolbarHelper::save('template.saveScss');
        ToolbarHelper::spacer();
        ToolbarHelper::spacer();
        ToolbarHelper::cancel();
        ToolbarHelper::spacer();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function setToolBarEditCss(): void
    {
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_TEMPLATE_MANAGER'), 'color-palette');
        ToolbarHelper::spacer();
        ToolbarHelper::apply('template.applyCss');
        ToolbarHelper::spacer();
        ToolbarHelper::save('template.saveCss');
        ToolbarHelper::spacer();
        ToolbarHelper::spacer();
        ToolbarHelper::cancel();
        ToolbarHelper::spacer();
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function setToolBarAddnew(): void
    {
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_NEW'), 'color-palette');
        ToolbarHelper::cancel();
        ToolbarHelper::spacer();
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
        ToolbarHelper::title(Text::_('COM_KUNENA') . ': ' . Text::_('COM_KUNENA_TEMPLATE_MANAGER'), 'color-palette');
        ToolbarHelper::spacer();
        ToolbarHelper::apply('template.applychanges');
        ToolbarHelper::spacer();
        ToolbarHelper::save('template.save');
        ToolbarHelper::spacer();
        // Asked first: every setting of the template goes back to its default at once, it does not only undo what was typed.
        $this->getDocument()->getToolbar()->confirmButton('checkin', 'COM_KUNENA_TRASH_RESTORE_TEMPLATE_SETTINGS', 'template.restore')
            ->message('COM_KUNENA_TOOLS_CONFIRM')
            ->icon('icon-checkin')
            ->listCheck(false);
        ToolbarHelper::spacer();
        ToolbarHelper::cancel();
        ToolbarHelper::spacer();
        $helpUrl = 'https://docs.kunena.org/en/manual/backend/templates/edit-template-settings';
        ToolbarHelper::help('COM_KUNENA', false, $helpUrl);
    }
}
