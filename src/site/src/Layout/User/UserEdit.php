<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Site
 * @subpackage      Layout.User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site\Layout\User;

\defined('_JEXEC') or die;

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Event\KunenaUserTabsEditEvent;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use stdClass;

/**
 * KunenaLayoutUserItem
 *
 * @since   Kunena 5.1
 */
class UserEdit extends KunenaLayout
{
    /**
     * @var     KunenaUser
     * @since   Kunena 6.0
     */
    public mixed $profile = null;

    public mixed $output = null;

    public mixed $user = null;

    public mixed $headerText = null;

    public mixed $pagination = null;

    public mixed $config = null;

    public mixed $ktemplate = null;

    /**
     * Method to get tabs for edit profile
     *
     * @return  array
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function getTabsEdit()
    {
        $myProfile = $this->profile->isMyself() || KunenaUserHelper::getMyself()->isAdmin() || KunenaUserHelper::getMyself()->isModerator();

        // Define all tabs.
        $tabs = [];

        // The account of Joomla (name, e-mail address, password): for the user himself and an administrator of the forum who may
        // edit the users of Joomla, as UserController::save() saves it. A moderator saw the account of a member (with the e-mail
        // address which he hides), changed it, and got "saved" for a change which was not kept.
        $identity       = Factory::getApplication()->getIdentity();
        $mayEditAccount = $this->profile->isMyself() || (KunenaUserHelper::getMyself()->isAdmin() && $identity && $identity->authorise('core.edit', 'com_users'));

        if ($myProfile && $mayEditAccount) {
            $tab          = new stdClass();
            $tab->title   = Text::_('COM_KUNENA_PROFILE_EDIT_USER');
            $tab->content = $this->subRequest('User/Edit/User');
            $tab->active  = true;
            $tabs['User'] = $tab;
        }

        if ($myProfile) {
            $tab             = new stdClass();
            $tab->title      = Text::_('COM_KUNENA_PROFILE_EDIT_PROFILE');
            $tab->content    = $this->subRequest('User/Edit/Profile');
            $tab->active     = !isset($tabs['User']);
            $tabs['profile'] = $tab;
        }

        if ($myProfile) {
            if (KunenaConfig::getInstance()->allowAvatarUpload || KunenaConfig::getInstance()->allowAvatarGallery) {
                $tab            = new stdClass();
                $tab->title     = Text::_('COM_KUNENA_PROFILE_EDIT_AVATAR');
                $tab->content   = $this->subRequest('User/Edit/Avatar');
                $tab->active    = false;
                $tabs['avatar'] = $tab;
            }
        }

        // The settings are the choices of the user: saved for him and for an administrator only (UserController::saveSettings()).
        // A moderator saw them, changed one, and got "saved" for a change which was not kept.
        if ($this->profile->isMyself() || KunenaUserHelper::getMyself()->isAdmin()) {
            $tab              = new stdClass();
            $tab->title       = Text::_('COM_KUNENA_PROFILE_EDIT_SETTINGS');
            $tab->content     = $this->subRequest('User/Edit/Settings');
            $tab->active      = false;
            $tabs['settings'] = $tab;
        }

        PluginHelper::importPlugin('kunena');

        $dispatcher = Factory::getContainer()->get(DispatcherInterface::class);
        $plugins    =  $dispatcher->dispatch(
            'onKunenaUserTabsEdit',
            new KunenaUserTabsEditEvent(
                'onKunenaUserTabsEdit',
                ['tabs' => $tabs]
            )
        );

        //$tabs = $tabs + $plugins;

        return $tabs;
    }
}
