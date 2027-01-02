<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Integration
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Login;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Kunena\Forum\Libraries\Event\KunenaGetLoginEvent;

/**
 * @since   Kunena 6.0
 */
class KunenaLogin
{
    /**
     * @var     KunenaLogin|false
     * @since   Kunena 6.0
     */
    protected static mixed $instance = false;

    /**
     * @var     array| KunenaLogin[]
     * @since   Kunena 6.0
     */
    protected mixed $instances = [];

    /**
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public function __construct()
    {
        PluginHelper::importPlugin('kunena');

        $loginEvent = new KunenaGetLoginEvent('onKunenaGetLogin');
        Factory::getApplication()->getDispatcher()->dispatch('onKunenaGetLogin', $loginEvent);

        $classes = $loginEvent->getArgument('result', []);

        foreach ($classes as $class) {
            if ($class instanceof KunenaLoginAbstract) {
                $this->instances[] = $class;
            }
        }
    }

    /**
     * @since   Kunena 6.0
     */
    public function enabled(): bool
    {
        return !empty($this->instances);
    }

    /**
     * @param   mixed  $integration  integration
     *
     * @return  boolean|KunenaLogin
     *
     * @since   Kunena 6.0
     *
     * @throws  Exception
     */
    public static function getInstance($integration = null)
    {
        if (self::$instance === false) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * @since   Kunena 6.0
     */
    public function getLoginURL()
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'getLoginURL')) {
                return $login->getLoginURL();
            }
        }

        return false;
    }

    /**
     * @since   Kunena 6.0
     */
    public function getLogoutURL()
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'getLogoutURL')) {
                return $login->getLogoutURL();
            }
        }

        return false;
    }

    /**
     * Return the parameters of the plugin
     *
     * @return  boolean|false
     *
     * @since   Kunena 5.1
     */
    public function getParams()
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'getParams')) {
                return $login->getParams();
            }
        }

        return false;
    }

    /**
     * The page which the login plugin has for the user after a logout: empty when it has none.
     *
     * @since   Kunena 8.0
     */
    public function getLogoutReturnURL(): string
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'getLogoutReturnURL')) {
                return (string) $login->getLogoutReturnURL();
            }
        }

        return '';
    }

    /**
     * The address of the registration: null when the registration of the users is off, false when no login plugin gives one.
     *
     * @return  string|false|null
     *
     * @since   Kunena 6.0
     */
    public function getRegistrationURL()
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'getRegistrationURL')) {
                return $login->getRegistrationURL();
            }
        }

        return false;
    }

    /**
     * @since   Kunena 6.0
     */
    public function getRememberMe(): bool
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'getRememberMe')) {
                return $login->getRememberMe();
            }
        }

        return false;
    }

    /**
     * @since   Kunena 6.0
     */
    public function getRemindURL()
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'getRemindURL')) {
                return $login->getRemindURL();
            }
        }

        return false;
    }

    /**
     * @since   Kunena 6.0
     */
    public function getResetURL()
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'getResetURL')) {
                return $login->getResetURL();
            }
        }

        return false;
    }

    /**
     * Method to login user by leverage Kunena plugin enabled
     *
     * @param   string       $username    The username of user which need to be logged
     * @param   string       $password    The password of user which need to be logged
     * @param   boolean      $rememberme  If the user want to be remembered the next time it want to log
     * @param   string|null  $secretkey   The secret key for the TFA feature
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     */
    public function loginUser(string $username, string $password, bool $rememberme = false, $secretkey = null)
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'loginUser')) {
                return $login->loginUser($username, $password, $rememberme, $secretkey);
            }
        }

        return false;
    }

    /**
     * @param   string|null  $return  The URL to go to after the logout.
     *
     * @return  null|string
     *
     * @since   Kunena 6.0
     */
    public function logoutUser($return = null)
    {
        foreach ($this->instances as $login) {
            if (method_exists($login, 'logoutUser')) {
                return $login->logoutUser($return);
            }
        }

        return false;
    }
}
