<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Controller.User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Controller\User\Edit\User;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\User\KunenaUserName;
use Kunena\Forum\Site\Controller\User\Edit\UserEditDisplay;

/**
 * Class ComponentUserControllerEditUserDisplay
 *
 * @since   Kunena 4.0
 */
class UserEditUserDisplay extends UserEditDisplay
{
    /**
     * @var     boolean
     * @since   Kunena 6.0
     */
    public mixed $changeUsername = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    public mixed $frontendForm = null;

    /**
     * @var     string
     * @since   Kunena 6.0
     */
    protected mixed $name = 'User/Edit/User';

    /**
     * The name, the username, the e-mail address and the nickname of the form.
     *
     * @var     string[]
     * @since   Kunena 8.0
     */
    public array $typed = [];

    /**
     * Load user form.
     *
     * @return  void
     * @since   Kunena 6.0
     */
    protected function before()
    {
        parent::before();

        $userParams = ComponentHelper::getParams('com_users');

        // Check if user is allowed to change his name.
        // The default of Joomla (no change of the username): a site whose options of the users have no value was allowed by the forum
        // what Joomla refuses.
        $this->changeUsername = $userParams->get('change_login_name', 0);

        $this->headerText = Text::_('COM_KUNENA_PROFILE_EDIT_USER_TITLE');
        $this->typed      = [
            'name'     => (string) $this->user->get('name'),
            'username' => (string) $this->user->get('username'),
            'email'    => (string) $this->user->get('email'),
            'nickname' => KunenaUserName::getDisplayName((int) $this->user->get('id')),
        ];

        // What was typed in a form which was refused (a password which is too short, a taken address): the text was lost.
        $refused = $this->app->getUserState('com_kunena.profile.refused');

        if (\is_array($refused) && (int) $refused['id'] === (int) $this->user->get('id')) {
            $this->app->setUserState('com_kunena.profile.refused', null);
            $this->typed = $refused['fields'] + $this->typed;
        }
    }

    /**
     * Prepare document.
     *
     * @return  void
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    protected function prepareDocument()
    {
        $menu_item = $this->app->getMenu()->getActive();

        if ($menu_item) {
            $params             = $menu_item->getParams();
            $params_title       = $params->get('page_title');
            $params_description = $params->get('menu-meta_description');

            if (!empty($params_title)) {
                $title = $params->get('page_title');
                $this->setTitle($title);
            } else {
                $this->setTitle($this->headerText);
            }

            if (!empty($params_description)) {
                $description = $params->get('menu-meta_description');
                $this->setDescription($description);
            } else {
                $this->setDescription($this->headerText);
            }
        }
    }
}
