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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The form of a user in the backend has his choice "Display Age Or Birthdate", and the save keeps it when the form does not send
 * one of the four choices: every save of an administrator (a signature, a rank) showed his age instead of his birthdate.
 * (The form and the save need a whole site: their code is read.)
 */
final class UserSaveDisplayAgeTest extends UnitTestCase
{
    public function testTheFormHasTheFourChoicesWithTheStoredOneSelected(): void
    {
        $form = Files::read('src/admin/src/View/User/HtmlView.php');

        $this->assertSame(1, preg_match("/item->name\\s*= 'displayagebirthdate';.*?settings\\[\\] = /s", $form, $m));
        foreach (['COM_KUNENA_AGE', 'COM_KUNENA_BIRTHDATE', 'COM_KUNENA_BIRTHDAY', 'COM_KUNENA_HIDDEN'] as $value => $key) {
            $this->assertStringContainsString("HTMLHelper::_('select.option', $value, Text::_('$key'))", $m[0]);
        }

        $this->assertSame(4, substr_count($m[0], "'select.option'"));
        $this->assertStringContainsString('$this->escape($this->user->displayAgeBirthdate ?? 1)', $m[0]);
    }

    public function testTheSaveKeepsTheChoiceWithoutOneOfTheFour(): void
    {
        $controller = Files::read('src/admin/src/Controller/UserController.php');

        $this->assertStringContainsString("getInt('displayagebirthdate', -1);", $controller);
        $this->assertStringContainsString(
            'in_array($displayAgeBirthdate, [0, 1, 2, 3], true) ? $displayAgeBirthdate : ($user->displayAgeBirthdate ?? 1);',
            $controller,
        );
    }
}
