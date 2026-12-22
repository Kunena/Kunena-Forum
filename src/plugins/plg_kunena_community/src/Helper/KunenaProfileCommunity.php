<?php

/**
 * Kunena Plugin
 *
 * @package          Kunena.Plugins
 * @subpackage       Community
 *
 * @copyright   (C)  2008 - @currentyear@ Kunena Team. All rights reserved.
 * @copyright   (C)  2013 - 2014 iJoomla, Inc. All rights reserved.
 * @license          https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link             https://www.kunena.org
 **/

namespace Kunena\Forum\Plugin\Kunena\Community\Helper;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Error\KunenaError;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Integration\KunenaProfile;
use Kunena\Forum\Libraries\User\KunenaUser;

/**
 * Class KunenaProfileCommunity
 *
 * @since   Kunena 6.0
 */
class KunenaProfileCommunity extends KunenaProfile
{
    /**
     * @param   Registry  $params  params
     *
     * @since   Kunena 6.0
     */
    public function __construct(Registry $params)
    {
        $this->params = $params;
    }

    /**
     * @param   string  $action  action
     * @param   bool    $xhtml   xhtml
     *
     * @return string
     * @since   Kunena 5.0
     * @throws \Exception
     */
    public function getUserListURL(string $action = '', bool $xhtml = true): string
    {
        $config = KunenaFactory::getConfig();
        $my     = Factory::getApplication()->getIdentity();

        if ($config->userlistAllowed == 0 && $my->id == 0) {
            return false;
        }

        return \CRoute::_('index.php?option=com_community&view=search&task=browse', $xhtml);
    }

    /**
     * @param   int  $limit  limit
     *
     * @return  array
     *
     * @throws  \RuntimeException
     *
     * @since   Kunena 5.0
     */
    public function getTopHits(int $limit = 0): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->createQuery();
        $query->select('cu.userid AS id, cu.view AS count')
            ->from($db->quoteName('#__community_users', 'cu'))
            ->innerJoin($db->quoteName('#__users', 'u') . ' ON u.id = cu.userid')
            ->where('cu.view > 0')
            ->order('cu.view DESC');
        $query->setLimit($limit);
        $db->setQuery($query);

        try {
            $top = (array) $db->loadObjectList();
        } catch (\RuntimeException $e) {
            KunenaError::displayDatabaseError($e);
        }

        return $top;
    }

    /**
     * @param   int   $userid  userid
     * @param   bool  $xhtml   xhtml
     *
     * @return bool
     *
     * @since   Kunena 5.0
     */
    public function getEditProfileURL(int $userid, bool $xhtml = true): string
    {
        return $this->getProfileURL($userid, 'edit', $xhtml);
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
     * @throws  \Exception
     */
    public function getProfileURL(int $userid, $task = '', bool $xhtml = true, string $avatarTab = ''): string|false
    {
        // Make sure that user profile exist.
        if (!$userid || \CFactory::getUser($userid) === null) {
            return false;
        }

        return \CRoute::_('index.php?option=com_community&view=profile&userid=' . (int) $userid, $xhtml);
    }

    /**
     * Return username of user
     *
     * @param   KunenaUser  $user         user
     * @param   string      $visitorname  name
     * @param   bool        $escape       escape
     *
     * @return string
     *
     * @since Kunena 5.2
     */
    public function getProfileName(KunenaUser $user, string $visitorname = '', bool $escape = true): string
    {
        // The name goes into the links and attributes of the forum as it is given: it is escaped when it is asked (the
        // default), as the profile of Kunena does.
        $name = static fn ($value): string => $escape ? htmlspecialchars((string) $value, \ENT_COMPAT, 'UTF-8') : (string) $value;

        $cconfig         = \CFactory::getConfig();
        $displayusername = $cconfig->get('displayname');

        if ($user->id == 0) {
            return $name($user->name);
        } elseif ($displayusername == 'name') {
            return $name(\CFactory::getUser($user->userid)->name);
        } else {
            return $name(\CFactory::getUser($user->userid)->username);
        }
    }
}
