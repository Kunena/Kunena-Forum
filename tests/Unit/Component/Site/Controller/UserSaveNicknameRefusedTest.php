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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A nickname which is not saved is an error of the save of the profile: KunenaUserName::setDisplayName() says it with false (the
 * field of the nickname is gone, or the database refused it), and the page said "Profile saved" with the old nickname. (The task
 * needs a whole site: its code is read.)
 */
class UserSaveNicknameRefusedTest extends UnitTestCase
{
    public function testANicknameWhichIsNotSavedIsAnError(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/UserController.php'));

        $this->assertMatchesRegularExpression(
            '/if \(!KunenaUserName::setDisplayName\(\(int\) \$this->user->id, \$nickname\)\) \{\s*(\/\/[^\n]*\s*)*\$errors\+\+;\s*\$this->app->enqueueMessage\(Text::_\(\'COM_KUNENA_PROFILE_NICKNAME_NOT_SAVED\'\), \'error\'\);/',
            $source
        );
        $this->assertStringContainsString('COM_KUNENA_PROFILE_NICKNAME_NOT_SAVED = ', Files::read('src/site/language/en-GB/com_kunena.ini'));
    }
}
