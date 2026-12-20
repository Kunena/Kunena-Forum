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

namespace Kunena\Forum\Administrator\View\User;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use StdClass;

/**
 * User view for Kunena backend
 *
 * @since  Kunena 1.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $config = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $avatar = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $editavatar = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $maxSig = '';

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $maxPersonalText = '';

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $selectMod = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $sub = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $ipslist = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $selectOrder = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $settings = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $selectRank = null;

    /**
     * @var mixed
     * @since Kunena 6.0
     */
    protected mixed $modCats = null;

    /**
     * @param   string|null  $tpl  tpl
     *
     * @return  void
     *
     * @since   Kunena 6.0
     *
     * @throws Exception
     */
    public function display($tpl = null)
    {
        $userids          = (array) Factory::getApplication()->getUserState('kunena.usermove.userids');
        $model            = $this->getModel();

        if ($userids && $this->getLayout() == 'move') {
            $this->setToolBarMove();
            $this->catsList = $model->getMoveCatsList();
            $this->users    = $model->getMoveUser();

            parent::display($tpl);

            return;
        }

        // The page "move the messages" opened by its address, without users ticked in the list: back to the list. The page of
        // one user was prepared for it, and the layout showed PHP warnings for the list and the users it did not have.
        if ($this->getLayout() == 'move') {
            $app = Factory::getApplication();
            KunenaFactory::loadLanguage('com_kunena.controllers', 'admin');
            $app->enqueueMessage(Text::_('COM_KUNENA_PROFILE_NO_USER'), 'error');
            $app->redirect('index.php?option=com_kunena&view=users');

            return;
        }

        $this->user         = $model->getUser();
        $this->sub          = $model->getSubscriptions();
        $this->subsCatsList = $model->getCatSubscriptions();
        $this->ipslist      = $model->getIPlist();

        $avatarIntegration = KunenaFactory::getAvatarIntegration();
        $this->editavatar  = ($avatarIntegration instanceof KunenaAvatar) && $this->user->avatar;
        $this->avatar      = $this->user->getAvatarImage(KunenaFactory::getTemplate()->params->get('avatarType'), 'profile');

        // Make the select list for the moderator flag
        $yesnoMod [] = HTMLHelper::_('select.option', '1', Text::_('COM_KUNENA_YES'));
        $yesnoMod [] = HTMLHelper::_('select.option', '0', Text::_('COM_KUNENA_NO'));

        // Build the html select list
        $this->selectMod = HTMLHelper::_('select.genericlist', $yesnoMod, 'moderator', 'class="form-select" aria-invalid="false"', 'value', 'text', $this->user->moderator);

        // The order of the messages, with the values of the profile of the site (KunenaUser::getMessageOrdering()): 0 the order
        // of the forum, 1 the last post first, 2 the first post first. 0 was "first post first" here, so with the forum on "last
        // post first" the choice gave the opposite, and the choice 2 of a user was lost at each save.
        $yesnoOrder [] = HTMLHelper::_('select.option', '0', Text::_('JDEFAULT'));
        $yesnoOrder [] = HTMLHelper::_('select.option', '2', Text::_('COM_KUNENA_USER_ORDER_ASC'));
        $yesnoOrder [] = HTMLHelper::_('select.option', '1', Text::_('COM_KUNENA_USER_ORDER_DESC'));

        // Build the html select list
        $item             = new StdClass();
        $item->name       = 'hidemail';
        $item->label      = Text::_('COM_KUNENA_USER_HIDEEMAIL');
        $options          = [];
        $options[]        = HTMLHelper::_('select.option', 0, Text::_('COM_KUNENA_NO'));
        $options[]        = HTMLHelper::_('select.option', 1, Text::_('COM_KUNENA_YES'));
        $options[]        = HTMLHelper::_('select.option', 2, Text::_('COM_KUNENA_A_ONLY_REGISTERED'));
        $item->field      = HTMLHelper::_(
            'select.genericlist',
            $options,
            'hidemail',
            'class="form-select" size="1"',
            'value',
            'text',
            $this->escape($this->user->hideEmail),
            'khidemail'
        );
        $this->settings[] = $item;

        $item             = new StdClass();
        $item->name       = 'displayagebirthdate';
        $item->label      = Text::_('COM_KUNENA_USER_DISPLAY_AGE_BIRTHDATE');
        $options          = [];
        $options[]        = HTMLHelper::_('select.option', 0, Text::_('COM_KUNENA_AGE'));
        $options[]        = HTMLHelper::_('select.option', 1, Text::_('COM_KUNENA_BIRTHDATE'));
        $options[]        = HTMLHelper::_('select.option', 2, Text::_('COM_KUNENA_BIRTHDAY'));
        $options[]        = HTMLHelper::_('select.option', 3, Text::_('COM_KUNENA_HIDDEN'));
        $item->field      = HTMLHelper::_(
            'select.genericlist',
            $options,
            'displayagebirthdate',
            'class="form-select" size="1"',
            'value',
            'text',
            $this->escape($this->user->displayAgeBirthdate ?? 1),
            'kdisplayagebirthdate'
        );
        $this->settings[] = $item;

        $item             = new StdClass();
        $item->name       = 'showonline';
        $item->label      = Text::_('COM_KUNENA_USER_AMDIN_SHOWONLINE');
        $options          = [];
        $options[]        = HTMLHelper::_('select.option', 0, Text::_('COM_KUNENA_NO'));
        $options[]        = HTMLHelper::_('select.option', 1, Text::_('COM_KUNENA_YES'));
        $item->field      = HTMLHelper::_(
            'select.genericlist',
            $options,
            'showonline',
            'class="form-select" size="1"',
            'value',
            'text',
            $this->escape($this->user->showOnline),
            'kshowonline'
        );
        $this->settings[] = $item;

        $item             = new StdClass();
        $item->name       = 'cansubscribe';
        $item->label      = Text::_('COM_KUNENA_USER_ADMIN_CANSUBSCRIBE');
        $options          = [];
        $options[]        = HTMLHelper::_('select.option', -1, Text::_('COM_KUNENA_USER_ADMIN_ORDER_KUNENA_GLOBAL'));
        $options[]        = HTMLHelper::_('select.option', 0, Text::_('COM_KUNENA_NO'));
        $options[]        = HTMLHelper::_('select.option', 1, Text::_('COM_KUNENA_YES'));
        $item->field      = HTMLHelper::_(
            'select.genericlist',
            $options,
            'cansubscribe',
            'class="form-select" size="1"',
            'value',
            'text',
            $this->escape($this->user->canSubscribe),
            'kcansubscribe'
        );
        $this->settings[] = $item;

        $item             = new StdClass();
        $item->name       = 'userlisttime';
        $item->label      = Text::_('COM_KUNENA_USER_ADMIN_USERLISTTIME');
        $options          = [];
        $options[]        = HTMLHelper::_('select.option', -2, Text::_('COM_KUNENA_USER_ADMIN_ORDER_KUNENA_GLOBAL'));
        $options[]        = HTMLHelper::_('select.option', -1, Text::_('COM_KUNENA_SHOW_ALL'));
        $options[]        = HTMLHelper::_('select.option', 0, Text::_('COM_KUNENA_SHOW_LASTVISIT'));
        $options[]        = HTMLHelper::_('select.option', 4, Text::_('COM_KUNENA_SHOW_4_HOURS'));
        $options[]        = HTMLHelper::_('select.option', 8, Text::_('COM_KUNENA_SHOW_8_HOURS'));
        $options[]        = HTMLHelper::_('select.option', 12, Text::_('COM_KUNENA_SHOW_12_HOURS'));
        $options[]        = HTMLHelper::_('select.option', 24, Text::_('COM_KUNENA_SHOW_24_HOURS'));
        $options[]        = HTMLHelper::_('select.option', 48, Text::_('COM_KUNENA_SHOW_48_HOURS'));
        $options[]        = HTMLHelper::_('select.option', 168, Text::_('COM_KUNENA_SHOW_WEEK'));
        $options[]        = HTMLHelper::_('select.option', 720, Text::_('COM_KUNENA_SHOW_MONTH'));
        $options[]        = HTMLHelper::_('select.option', 8760, Text::_('COM_KUNENA_SHOW_YEAR'));
        $item->field      = HTMLHelper::_(
            'select.genericlist',
            $options,
            'userlisttime',
            'class="form-select" size="1"',
            'value',
            'text',
            $this->escape($this->user->userListtime),
            'kuserlisttime'
        );
        $this->settings[] = $item;

        $this->selectOrder = HTMLHelper::_('select.genericlist', $yesnoOrder, 'newOrder', 'class="form-select" size="1"', 'value', 'text', $this->user->ordering);
        $this->modCats     = $model->getListModCats();
        $this->selectRank  = $model->getListUserRanks();

        $this->config = KunenaConfig::getInstance();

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
        // Set the title bar text
        ToolbarHelper::title(Text::_('COM_KUNENA'), 'users');
        ToolbarHelper::spacer();
        ToolbarHelper::apply('user.applychanges');
        ToolbarHelper::spacer();
        ToolbarHelper::save('user.save');
        ToolbarHelper::spacer();
        ToolbarHelper::cancel('cancel', 'COM_KUNENA_CANCEL');
        ToolbarHelper::spacer();
        $helpUrl = 'https://docs.kunena.org/en/manual/backend/users/edit-user';
        ToolbarHelper::help('COM_KUNENA', false, $helpUrl);
    }

    /**
     * @return  void
     *
     * @since   Kunena 6.0
     */
    protected function setToolBarMove(): void
    {
        // Set the title bar text
        ToolbarHelper::title(Text::_('COM_KUNENA'), 'users');
        ToolbarHelper::spacer();
        ToolbarHelper::custom('user.moveMessages', 'save.png', 'save_f2.png', 'COM_KUNENA_MOVE_USERMESSAGES', false);
        ToolbarHelper::spacer();
        ToolbarHelper::cancel();
        ToolbarHelper::spacer();
    }
}
