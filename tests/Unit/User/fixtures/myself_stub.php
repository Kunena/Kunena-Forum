<?php

/**
 * Kunena Component
 *
 * Stand-in for the helper of the users, which needs a running site: the current user is the one of the test.
 *
 * @package  Kunena.Tests
 * @license  https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Forum\Libraries\User;

abstract class KunenaUserHelper
{
    public static ?KunenaUser $myself = null;

    public static function getMyself(): ?KunenaUser
    {
        return self::$myself;
    }

    public static function get($identifier = null, $reload = false): ?KunenaUser
    {
        return $identifier instanceof KunenaUser ? $identifier : self::$myself;
    }
}
