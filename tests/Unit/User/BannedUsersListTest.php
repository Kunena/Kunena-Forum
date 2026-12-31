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

namespace Kunena\Tests\Unit\User;

use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controller\User\Ban\Manager\UserBanManagerDisplay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The list of the banned users is for the moderators only: every visitor could open its address.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class BannedUsersListTest extends TestCase
{
    private function open(bool $exists, bool $moderator): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);

        require_once __DIR__ . '/fixtures/ban_manager_stubs.php';
        require_once __DIR__ . '/../../../src/site/src/Controller/User/Ban/Manager/UserBanManagerDisplay.php';

        KunenaUserHelper::$exists    = $exists;
        KunenaUserHelper::$moderator = $moderator;

        (new ReflectionMethod(UserBanManagerDisplay::class, 'before'))->invoke(new UserBanManagerDisplay());
    }

    public static function strangers(): array
    {
        return ['a guest' => [false, 401], 'a member' => [true, 403]];
    }

    #[DataProvider('strangers')]
    public function testItIsClosedForWhoIsNoModerator(bool $exists, int $code): void
    {
        try {
            $this->open($exists, false);
        } catch (KunenaExceptionAuthorise $e) {
            $this->assertSame($code, $e->getCode());
            $this->assertSame(0, KunenaBan::$asked);

            return;
        }

        $this->fail('The list was open.');
    }

    public function testAModeratorGetsIt(): void
    {
        $this->open(true, true);

        $this->assertGreaterThan(0, KunenaBan::$asked);
    }
}
