<?php

/**
 * Kunena Plugin
 *
 * @package         Kunena.Plugins
 * @subpackage      Easysocial
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @copyright      Copyright (C) 2010 - 2014 Stack Ideas Sdn Bhd. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * EasySocial is free software. This version may have been modified pursuant
 * to the GNU General Public License, and as distributed it includes or
 * is derivative of works licensed under the GNU General Public License or
 * other free or open source software licenses.
 * See COPYRIGHT.php for copyright notices and details.
 */

namespace Kunena\Forum\Plugin\Kunena\Easysocial\Helper;

\defined('_JEXEC') or die('Unauthorized Access');

use CFactory;
use FD;
use FRoute;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Forum\Libraries\User\KunenaUser;

/**
 * Class \Kunena\Forum\Libraries\Integration\AvatarEasySocial
 *
 * @since   Kunena 5.0
 */
class KunenaAvatarEasySocial extends KunenaAvatar
{
    /**
     * The large size of an avatar of EasySocial: the value of its constant SOCIAL_AVATAR_LARGE.
     *
     * @var    string
     * @since  Kunena 8.0
     */
    private const AVATAR_LARGE = 'large';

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
     * @param   array  $userlist  userlist
     *
     * @return  void
     *
     * @since   Kunena 5.0
     */
    public function load(array $userlist): void
    {
        KunenaProfiler::enabled() ? KunenaProfiler::instance()->start('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;

        // Why using class from Jomsocial here ??
        if (class_exists('CFactory') && method_exists('CFactory', 'loadUsers')) {
            CFactory::loadUsers($userlist);
        }

        KunenaProfiler::enabled() ? KunenaProfiler::instance()->stop('function ' . __CLASS__ . '::' . __FUNCTION__ . '()') : null;
    }

    /**
     * @return  string
     *
     * @since   Kunena 5.0
     */
    public function getEditURL(): string
    {
        return FRoute::profile(['layout' => 'edit']);
    }

    /**
     * @param   KunenaUser  $user   user
     * @param   int         $sizex  sizex
     * @param   int         $sizey  sizey
     *
     * @return  mixed
     *
     * @since   Kunena 5.0
     */
    protected function _getURL(KunenaUser $user, int $sizex, int $sizey): string // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $user = KunenaFactory::getUser($user);

        $user = FD::user($user->userid);

        // The size is a constant of EasySocial, which only EasySocial defines: read by its name, with its value as the default, so
        // the code does not name a constant which is unknown without EasySocial ("Undefined constant").
        return $user->getAvatar(\defined('SOCIAL_AVATAR_LARGE') ? \constant('SOCIAL_AVATAR_LARGE') : self::AVATAR_LARGE);
    }
}
