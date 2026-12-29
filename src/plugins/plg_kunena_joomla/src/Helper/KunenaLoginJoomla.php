<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Joomla
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Kunena\Joomla\Helper;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Libraries\Login\KunenaLoginAbstract;

/**
 * @since   Kunena 6.0
 */
class KunenaLoginJoomla extends KunenaLoginAbstract
{
    /**
     * Method to login via Joomla! framework
     *
     * @param   string       $username    Username of user
     * @param   string       $password    Password of user
     * @param   boolean      $rememberme  Remember the user next time it wants login
     * @param   string|null  $secretkey   The secretkey given by user when TFA is enabled
     *
     * @return  boolean|Exception  True on success, false if failed or silent handling is configured, or a \Exception object on authentication error.
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function loginUser(string $username, string $password, bool $rememberme = false, $secretkey = null)
    {
        $credentials = ['username' => $username, 'password' => $password];

        if ($secretkey) {
            $credentials['secretkey'] = $secretkey;
        }

        $options = ['remember' => $rememberme, 'silent' => false];

        return Factory::getApplication()->login($credentials, $options);
    }

    /**
     * @param   string|null  $return  The URL to go to after the logout (not used).
     *
     * @return  boolean|string
     *
     * @throws  Exception
     * @since   Kunena 6.0
     */
    public function logoutUser($return = null)
    {
        $error = Factory::getApplication()->logout();

        return \is_bool($error) ? '' : $error;
    }

    /**
     * @since   Kunena 6.0
     */
    public function getRememberMe(): bool
    {
        return (bool) PluginHelper::isEnabled('system', 'remember');
    }

    /**
     * @since   Kunena 6.0
     */
    public function getLoginURL(): string
    {
        return Route::_('index.php?option=com_users&view=login');
    }

    /**
     * @since   Kunena 6.0
     */
    public function getLogoutURL(): string
    {
        return Route::_('index.php?option=com_users&view=login');
    }

    /**
     * The page after a logout: the menu item of the option "Page after logout", as the login module of Joomla has it. Empty without a
     * menu item (none is chosen, or it is gone): the user stays on the page.
     *
     * @since   Kunena 8.0
     */
    public function getLogoutReturnURL(): string
    {
        $id   = (int) $this->params?->get('logout', 0);
        $item = $id > 0 ? Factory::getApplication()->getMenu()?->getItem($id) : null;

        if (!$item) {
            return '';
        }

        $language = $item->language !== '*' && Multilanguage::isEnabled() ? '&lang=' . $item->language : '';

        return (string) Route::_('index.php?Itemid=' . (int) $item->id . $language, false);
    }

    /**
     * @return  void|string
     * @since   Kunena 6.0
     */
    public function getRegistrationURL()
    {
        $usersConfig = ComponentHelper::getParams('com_users');

        if ($usersConfig->get('allowUserRegistration')) {
            return Route::_('index.php?option=com_users&view=registration');
        }

        return;
    }

    /**
     * @since   Kunena 6.0
     */
    public function getResetURL(): string
    {
        return Route::_('index.php?option=com_users&view=reset');
    }

    /**
     * @since   Kunena 6.0
     */
    public function getRemindURL(): string
    {
        return Route::_('index.php?option=com_users&view=remind');
    }

    /**
     * Return the parameters of the plugin
     *
     * @since   Kunena 5.1
     */
    public function getParams(): ?object
    {
        return $this->params;
    }
}
