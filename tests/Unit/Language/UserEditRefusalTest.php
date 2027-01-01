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

namespace Kunena\Tests\Unit\Language;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * KunenaUser::tryAuthorise() tells who may not edit a profile, in the frontend (pages and tasks) and in the backend. Both load
 * com_kunena.libraries.ini. The text was in com_kunena.views.ini of the backend, so a visitor read the key; a copy in
 * com_kunena.views.ini of the frontend, which is loaded later, replaces the translation.
 */
final class UserEditRefusalTest extends UnitTestCase
{
    private const string KEY = 'COM_KUNENA_VIEW_USER_EDIT_AUTH_FAILED';

    public function testTextIsInTheFileOfTheLibrary(): void
    {
        $strings = Files::language('src/admin/language/en-GB/com_kunena.libraries.ini');

        $this->assertSame('You are not allowed to edit user %s.', $strings[self::KEY] ?? null);
    }

    public function testNoLanguageHasItInTheFilesOfTheViews(): void
    {
        $files = glob(Files::path('src/{admin,site}/language/*/com_kunena.views.ini'), GLOB_BRACE) ?: [];
        $found = [];

        foreach ($files as $file) {
            $path = substr($file, \strlen(Files::root()) + 1);

            if (isset(Files::language($path)[self::KEY])) {
                $found[] = $path;
            }
        }

        $this->assertGreaterThan(100, \count($files));
        $this->assertSame([], $found);
    }
}
