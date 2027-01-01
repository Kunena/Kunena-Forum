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
 * The username may be changed in the profile of the forum only when Joomla allows it: on a site whose options of the users have no
 * value for "Change Username" Joomla refuses it (its default is No), and the forum allowed it (its default was Yes), in the form and
 * in the save. (The form and the save need a whole site: their code is read.)
 */
final class UserChangeUsernameDefaultTest extends UnitTestCase
{
    public function testTheDefaultIsTheOneOfJoomla(): void
    {
        foreach (['src/site/src/Controllers/UserController.php', 'src/site/src/Controller/User/Edit/User/UserEditUserDisplay.php'] as $file) {
            $source = Files::read($file);

            $this->assertStringContainsString("get('change_login_name', 0)", $source, $file);
            $this->assertStringNotContainsString("get('change_login_name', 1)", $source, $file);
        }
    }
}
