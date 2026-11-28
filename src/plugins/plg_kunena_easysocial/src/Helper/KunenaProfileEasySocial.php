<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Easysocial
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @copyright       Copyright (C) 2010 - 2014 Stack Ideas Sdn Bhd. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * EasySocial is free software. This version may have been modified pursuant
 * to the GNU General Public License, and as distributed it includes or
 * is derivative of works licensed under the GNU General Public License or
 * other free or open source software licenses.
 * See COPYRIGHT.php for copyright notices and details.
 */

namespace Kunena\Forum\Plugin\Kunena\Easysocial\Helper;

\defined('_JEXEC') or die('Unauthorized Access');

use ES;
use Exception;
use FD;
use FRoute;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Integration\KunenaProfile;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\User\KunenaUser;

/**
 * @package     Kunena
 *
 * @since       Kunena 5.0
 */
class KunenaProfileEasySocial extends KunenaProfile
{
    /**
     * @param   Registry  $params  params
     *
     * @since   Kunena 5.0
     */
    public function __construct(Registry $params)
    {
        $this->params = $params;
    }

    /**
     * Function to get User List URL
     *
     * @param   string  $action  action
     * @param   bool    $xhtml   xhtml
     *
     * @return  string|false
     * @since   Kunena 5.0
     */
    public function getUserListURL(string $action = '', bool $xhtml = \true): string|false
    {
        $config = KunenaFactory::getConfig();
        $my     = Factory::getApplication()->getIdentity();

        if ($config->userlistAllowed == 0 && $my->guest) {
            return false;
        }

        return FRoute::users([], $xhtml);
    }

    /**
     * Function to get User Profile URL
     *
     * @param   int     $userid     userid
     * @param   string  $task       task
     * @param   bool    $xhtml      xhtml
     * @param   string  $avatarTab  avatarTab
     *
     * @return  string|false
     * @since   Kunena 5.0
     * @throws  Exception
     */
    public function getProfileURL(int $userid, $task = '', bool $xhtml = true, string $avatarTab = ''): string|false
    {
        if ($userid) {
            $user = ES::user($userid);

            // When simple urls are enabled, we just hardcode the url
            $config  = ES::config();
            $jConfig = ES::jConfig();

            if (!ES::isSh404Installed() && $config->get('users.simpleUrl') && $jConfig->getValue('sef')) {
                return rtrim(Uri::root(), '/') . '/' . $user->getAlias(false);
            }

            // If it's not configured for simple urls, just set the alias
            $alias = $user->getAlias();
        } else {
            $alias = $userid;
        }

        $options = ['id' => $alias];

        if ($task) {
            $options['layout'] = $task;
        }

        $url = FRoute::profile($options, $xhtml);

        return $url;
    }

    /**
     * @param   int  $limit  limit
     *
     * @return array
     *
     * @since   Kunena 5.0
     */
    public function getTopHits(int $limit = 0): array
    {
        return [];
    }

    /**
     * Function to get the User Profile
     *
     * @param   KunenaLayout  $view    view
     * @param   Registry      $params  params
     *
     * @return  string
     * @since   Kunena 5.0
     */
    public function showProfile(KunenaLayout $view, Registry $params): string
    {
        $userid = $view->profile->userid;

        $user = FD::user($userid);

        $gender = $user->getFieldData('GENDER');

        if (!empty($gender)) {
            $view->profile->gender = $gender;
        }

        $data     = $user->getFieldData('BIRTHDAY');
        $json     = FD::json();
        $birthday = null;

        // Legacy
        if (isset($data['date']) && $json->isJsonString($data['date']) && !$birthday) {
            $birthday = $this->getLegacyDate($data['date']);
        }

        // Legacy
        if ($json->isJsonString($data) && !$birthday) {
            $birthday = $this->getLegacyDate($data);
        }

        // New format
        if (isset($data['date']) && !$birthday) {
            $birthday = FD::date($data['date']);
        }

        if (!\is_null($birthday)) {
            $view->profile->birthdate = $birthday->format('Y-m-d');
        }

        return '';
    }

    /**
     * The date of a birthday of the old format of EasySocial: a JSON text {"day":..,"month":..,"year":..}. The parameter was an int,
     * and that text gave a TypeError (the topic page and the profile of that user failed).
     *
     * @param   string  $birthday  birthday
     *
     * @return  mixed
     *
     * @since   Kunena 5.0
     */
    public function getLegacyDate(string $birthday)
    {
        $birthday = json_decode($birthday);
        $birthday = FD::date($birthday->day . '-' . $birthday->month . '-' . $birthday->year);

        return $birthday;
    }

    /**
     * Function to get User Profile Edit URL
     *
     * @param   int   $userid  userid
     * @param   bool  $xhtml   xhtml
     *
     * @return  string|false
     * @since   Kunena 5.0
     * @throws  Exception
     */
    public function getEditProfileURL(int $userid, bool $xhtml = true): string|false
    {
        $options = ['layout' => 'edit'];

        return FRoute::profile($options, $xhtml);
    }

    /**
     * Return username of user
     *
     * @param   KunenaUser  $user         user
     * @param   string      $visitorname  name
     * @param   bool        $escape       escape
     *
     * @return  string
     * @since   Kunena 5.2
     */
    public function getProfileName(KunenaUser $user, string $visitorname = '', bool $escape = true): string
    {
        $config          = ES::config();
        $displayusername = $config->get('users.displayName');

        if ($user->userid > 0) {
            $name = $displayusername == 'username' ? FD::user($user->userid)->username : FD::user($user->userid)->name;
        } else {
            // The name which the guest gave (the author of a post): it was the visitor name only, empty for the posts of guests.
            $name = $user->name ?: $visitorname;
        }

        // Escaped when it is asked (the default): the forum puts the name into its links and attributes as it is given.
        return $escape ? htmlspecialchars((string) $name, \ENT_COMPAT, 'UTF-8') : (string) $name;
    }
}
