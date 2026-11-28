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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The save of a user in the backend keeps his choice between his age and his birthdate: the form of the backend has no such field,
 * and the save read it as 0, so every save of an administrator (a signature, a rank) showed his age instead of his birthdate.
 * (The save needs a whole site: its code is read.)
 */
class UserSaveDisplayAgeTest extends UnitTestCase
{
    public function testTheChoiceStaysWhenTheFormHasNoField(): void
    {
        $form = Files::read('src/admin/tmpl/user/edit.php') . Files::read('src/admin/src/View/User/HtmlView.php');

        // When the form gets the field one day, the default below is still right.
        if (!str_contains($form, 'displayagebirthdate')) {
            $controller = Files::read('src/admin/src/Controller/UserController.php');

            $this->assertStringContainsString("getInt('displayagebirthdate', (int) \$user->displayAgeBirthdate)", $controller);
            $this->assertStringNotContainsString("getInt('displayagebirthdate');", $controller);
        } else {
            $this->addToAssertionCount(1);
        }
    }
}
