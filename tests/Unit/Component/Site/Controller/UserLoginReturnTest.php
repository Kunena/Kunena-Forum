<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The login of the forum goes to the (internal) return address after a good login: the login of Joomla gives true when the user is
 * logged in (the one of Community Builder gives no error), and the address was followed only when the result was empty, so after a
 * failed login of Joomla and never after a good one. (The task needs a whole site: its code is read.)
 */
final class UserLoginReturnTest extends UnitTestCase
{
    public function testTheReturnAddressFollowsAGoodLogin(): void
    {
        $controller = Files::read('src/site/src/Controllers/UserController.php');

        $this->assertStringContainsString('$loggedIn = $error === true || $error === null;', $controller);
        $this->assertStringContainsString('if ($loggedIn && $return && KunenaRoute::isInternal($return)) {', $controller);

        // The login of Joomla, as the controller reads it (the one of Community Builder is tested with its add-on).
        $this->assertStringContainsString('return Factory::getApplication()->login($credentials, $options);', Files::read('src/plugins/plg_kunena_joomla/src/Helper/KunenaLoginJoomla.php'));
    }
}
