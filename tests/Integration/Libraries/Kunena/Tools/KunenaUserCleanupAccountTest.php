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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Administrator\Controller\UsersController;
use Kunena\Forum\Libraries\Tools\KunenaUserCleanup;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Throwable;

/**
 * The tool "Clean up a user" bans a user who never opened the forum (a spammer who only registered) too, and tells that a ban was refused:
 * both ended in an error page, after the posts were deleted.
 */
final class KunenaUserCleanupAccountTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int MEMBER = 20;

    protected array $superUsers = [self::ADMIN];

    protected function controller(): string
    {
        return UsersController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::ADMIN);

        // The application, with the administrator as its user.
        $this->runTask('ban', self::ADMIN, [], 'wrong', 'administrator');
    }

    public function testAUserWithoutAProfileIsBanned(): void
    {
        $this->user(self::MEMBER, null);

        $done = $this->ban(self::MEMBER);

        $this->assertSame(KunenaUserCleanup::ACCOUNT_BAN, $done);
        $this->assertCount(1, $this->fetchAll('SELECT id FROM #__kunena_users_banned WHERE userid = ' . self::MEMBER));
    }

    public function testARefusedBanIsTold(): void
    {
        // An own account cannot be banned: any refusal of the ban is an exception.
        $done = $this->ban(self::ADMIN);

        $this->assertSame(KunenaUserCleanup::ACCOUNT_KEEP, $done);
    }

    /**
     * "Block" for a user with a ban of some days (the one of the warnings): the block ended with that ban.
     */
    public function testABlockOfAUserWithATemporaryBanDoesNotEnd(): void
    {
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_users_banned', ['userid' => self::MEMBER, 'blocked' => 0, 'expiration' => gmdate('Y-m-d H:i:s', time() + 604800),
            'created_by' => self::ADMIN, 'created_time' => '2026-01-01 00:00:00', 'comments' => '[]', 'params' => '[]']);

        KunenaUserCleanup::apply(self::MEMBER, KunenaUserCleanup::options(['account' => KunenaUserCleanup::ACCOUNT_BLOCK]));

        $this->assertEquals(
            [['blocked' => 1, 'expiration' => '9999-12-31 23:59:59']],
            $this->fetchAll('SELECT blocked, expiration FROM #__kunena_users_banned WHERE userid = ' . self::MEMBER),
        );
    }

    /**
     * What the tool did with the account, or the text of its error page.
     */
    private function ban(int $userid): string
    {
        try {
            return KunenaUserCleanup::apply($userid, KunenaUserCleanup::options(['account' => KunenaUserCleanup::ACCOUNT_BAN]))['account'];
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }
}
