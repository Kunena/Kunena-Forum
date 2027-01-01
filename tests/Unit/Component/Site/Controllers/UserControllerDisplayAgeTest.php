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

namespace Kunena\Tests\Unit\Component\Site\Controllers;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The settings of the profile offer and save the four choices of "Display Age Or Birthdate": the choices 2 (birthday) and 3 (hidden)
 * of Kunena 7.1 became 1, the birthdate. (The form and the save need a whole site: their code is read.)
 */
final class UserControllerDisplayAgeTest extends UnitTestCase
{
    public function testTheFormHasTheFourChoices(): void
    {
        $form = Files::read('src/site/src/Controller/User/Edit/Settings/UserEditSettingsDisplay.php');

        $this->assertSame(1, preg_match("/item->name\\s*= 'displayagebirthdate';.*?settings\\[\\] = /s", $form, $m));
        foreach (['COM_KUNENA_AGE', 'COM_KUNENA_BIRTHDATE', 'COM_KUNENA_BIRTHDAY', 'COM_KUNENA_HIDDEN'] as $value => $key) {
            $this->assertStringContainsString("HTMLHelper::_('select.option', $value, Text::_('$key'))", $m[0]);
        }

        $this->assertSame(4, substr_count($m[0], "'select.option'"));
    }

    public function testTheSaveTakesTheFourChoices(): void
    {
        $this->assertStringContainsString(
            "\$choice('displayagebirthdate', [0, 1, 2, 3], 1)",
            Files::read('src/site/src/Controllers/UserController.php'),
        );
    }
}
