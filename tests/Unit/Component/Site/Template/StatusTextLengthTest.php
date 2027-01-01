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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The dialog of the status text took 255 characters and the server keeps 191: the end was gone, and the site said that it was saved.
 */
final class StatusTextLengthTest extends UnitTestCase
{
    public function testTheFieldTakesWhatTheServerKeeps(): void
    {
        preg_match("/postedText\\('status_text'\\), 0, (\\d+)\\)/", Files::read('src/site/src/Controllers/UserController.php'), $kept);
        preg_match('/maxlength="(\d+)"/', Files::read('src/site/template/aurelia/layouts/widget/modal/default.php'), $field);

        $this->assertSame('191', $kept[1] ?? null);
        $this->assertSame($kept[1], $field[1] ?? null);
    }

    /**
     * The place of a member has 50 characters in the database: a longer one was cut without a word.
     */
    public function testThePlaceStopsAtItsLength(): void
    {
        $this->assertStringContainsString('name="location" maxlength="50"', file_get_contents(\dirname(__DIR__, 5) . '/src/site/template/aurelia/layouts/user/edit/profile/default.php'));
    }

    /**
     * And in the form of the backend, with the name of the website, which has 50 too (KunenaUser::save()).
     */
    public function testTheFormOfTheBackendStopsAtTheLengths(): void
    {
        $form = Files::read('src/admin/tmpl/user/edit.php');

        $this->assertStringContainsString('name="location" maxlength="50"', $form);
        $this->assertStringContainsString('name="websitename" maxlength="50"', $form);
        $this->assertStringContainsString('maxlength="50" name="websitename"', Files::read('src/site/template/aurelia/layouts/user/edit/profile/default.php'));
    }
}
