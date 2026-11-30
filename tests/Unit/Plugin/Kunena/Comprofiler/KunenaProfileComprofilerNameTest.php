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

namespace Kunena\Tests\Unit\Plugin\Kunena\Comprofiler;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Plugin\Kunena\Comprofiler\Helper\KunenaProfileComprofiler;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The name of a user with the profiles of Community Builder is escaped when it is asked escaped, as the other profiles do:
 * KunenaUser::getName() leaves the escaping to the profile, and the formatted name of Community Builder (text) went into the
 * links, the titles and the alt texts of the forum as it was, so a name with a tag ran as HTML on every page which shows it.
 */
class KunenaProfileComprofilerNameTest extends UnitTestCase
{
    private const string NAME = '"><img src=x onerror=alert(1)>';

    protected function setUp(): void
    {
        $this->requireJoomla();

        // The two classes of Community Builder which give the formatted name: the name as text.
        if (!class_exists('CBuser', false)) {
            eval('class CBuser { public static function getUserDataInstance($id) { return new class { public function getFormattedName() { return \Kunena\Tests\Unit\Plugin\Kunena\Comprofiler\KunenaProfileComprofilerNameTest::cbName(); } }; } }');
        }

        if (!class_exists('CB\Database\Table\UserTable', false)) {
            eval('namespace CB\Database\Table; class UserTable { private $values = []; public function set($name, $value) { $this->values[$name] = $value; } public function getFormattedName() { return \Kunena\Tests\Unit\Plugin\Kunena\Comprofiler\KunenaProfileComprofilerNameTest::cbName(); } }');
        }

        require_once Files::path('src/plugins/plg_kunena_comprofiler/src/Helper/KunenaProfileComprofiler.php');
    }

    public static function cbName(): string
    {
        return self::NAME;
    }

    public function testTheNameOfAMemberIsEscaped(): void
    {
        $user = $this->createStub(KunenaUser::class);
        $user->method('exists')->willReturn(true);
        $user->userid = 5;

        $this->assertNames($user, '');
    }

    public function testTheNameOfAGuestIsEscaped(): void
    {
        $user = $this->createStub(KunenaUser::class);
        $user->method('exists')->willReturn(false);

        $this->assertNames($user, '');
        $this->assertNames($user, self::NAME);
    }

    private function assertNames(KunenaUser $user, string $visitorname): void
    {
        $profile = new KunenaProfileComprofiler(new Registry());

        $this->assertSame(htmlspecialchars(self::NAME, ENT_COMPAT, 'UTF-8'), $profile->getProfileName($user, $visitorname), 'Escaped.');
        $this->assertSame(self::NAME, $profile->getProfileName($user, $visitorname, false), 'Text when asked for text.');
    }
}
