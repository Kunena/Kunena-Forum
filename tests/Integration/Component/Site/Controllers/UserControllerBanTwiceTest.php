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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Database\QueryMonitorInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * A double click on "Ban": both requests read that the user is not banned, and both stored a ban. "Unban" ended one of them.
 */
final class UserControllerBanTwiceTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int MEMBER = 20;

    protected function controller(): string
    {
        return UserController::class;
    }

    public function testTheBanOfAnotherRequestWhichWasFasterIsTheOnlyOne(): void
    {
        $this->moderatorAndMember();

        // The other request stores its ban after this one has read that there is none.
        $driver = $this->getDBDriver();
        $table  = $driver->replacePrefix('#__kunena_users_banned');
        $driver->setMonitor(new class ($driver->getConnection(), $table) implements QueryMonitorInterface {
            private bool $read = false;

            private bool $done = false;

            public function __construct(private readonly object $connection, private readonly string $table)
            {
            }

            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                if ($this->read && !$this->done) {
                    $this->done = true;
                    $this->connection->query("INSERT INTO $this->table (userid, blocked, expiration, created_by, created_time, comments, params)
                        VALUES (20, 0, '9999-12-31 23:59:59', 10, '2026-01-01 00:00:00', '[]', '[]')");
                }

                $this->read = $this->read || (stripos($sql, 'SELECT') !== false && str_contains($sql, $this->table));
            }

            public function stopQuery(): void
            {
            }
        });

        try {
            $this->runTask('ban', self::ADMIN, ['userid' => self::MEMBER], 'post', 'site');
        } finally {
            $driver->setMonitor(null);
        }

        $this->assertCount(1, $this->fetchAll('SELECT id FROM #__kunena_users_banned WHERE userid = ' . self::MEMBER));
        $this->assertContains(['COM_KUNENA_USER_BAN_ALREADY', 'error'], $this->messages);
    }

    /**
     * "Remove ban" for a user whose ban is lifted already: the second request banned the user again, for the time of the old ban.
     */
    public function testRemovingABanWhichIsGoneDoesNotBanAgain(): void
    {
        $this->moderatorAndMember();

        $this->runTask('ban', self::ADMIN, ['userid' => self::MEMBER, 'delban' => '1', 'banlevel' => 0, 'expiration' => '9999-12-31 23:59:59', 'reason_public' => 'Spam'], 'post', 'site');

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_users_banned WHERE userid = ' . self::MEMBER));
        $this->assertContains(['COM_KUNENA_USER_UNBANNED_DONE', 'success'], $this->messages);
    }

    /**
     * The form of the profile was opened before another moderator banned the user for the whole site: it changed that ban.
     */
    public function testAFormOfANewBanDoesNotChangeTheBanOfAnother(): void
    {
        $this->moderatorAndMember();
        $this->insertRow('#__kunena_users_banned', ['id' => 7, 'userid' => self::MEMBER, 'blocked' => 1, 'expiration' => '9999-12-31 23:59:59', 'reason_public' => 'Spam',
            'created_by' => 10, 'created_time' => '2026-01-01 00:00:00', 'comments' => '[]', 'params' => '[]']);

        $this->runTask('ban', self::ADMIN, ['userid' => self::MEMBER, 'banid' => 0, 'banlevel' => 0, 'expiration' => '2099-01-01 00:00:00', 'reason_public' => 'Rude'], 'post', 'site');

        $this->assertSame([['7', '1', 'Spam']], array_map(static fn (array $ban): array => array_map(strval(...), array_values($ban)), $this->fetchAll('SELECT id, blocked, reason_public FROM #__kunena_users_banned')));
        $this->assertContains(['COM_KUNENA_USER_BAN_ALREADY', 'warning'], $this->messages);

        // The form which shows this ban changes it.
        $this->runTask('ban', self::ADMIN, ['userid' => self::MEMBER, 'banid' => 7, 'banlevel' => 1, 'expiration' => '9999-12-31 23:59:59', 'reason_public' => 'Rude'], 'post', 'site');
        $this->assertSame('Rude', $this->fetchAll('SELECT reason_public FROM #__kunena_users_banned')[0]['reason_public']);
    }

    /**
     * The form of a ban was opened before the ban was lifted: a changed reason banned the user again.
     */
    public function testAFormOfABanWhichIsGoneDoesNotBanAgain(): void
    {
        $this->moderatorAndMember();

        $this->runTask('ban', self::ADMIN, ['userid' => self::MEMBER, 'banid' => 7, 'banlevel' => 0, 'expiration' => '9999-12-31 23:59:59', 'reason_public' => 'Spam'], 'post', 'site');

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_users_banned WHERE userid = ' . self::MEMBER));
        $this->assertContains(['COM_KUNENA_USER_UNBANNED_DONE', 'warning'], $this->messages);
    }

    /**
     * The task reads the field only when the form has it.
     */
    public function testTheFormSaysWhichBanItShows(): void
    {
        $this->assertStringContainsString('name="banid"', (string) file_get_contents(\dirname(__DIR__, 5) . '/src/site/template/aurelia/layouts/user/ban/form/default.php'));
    }

    private function moderatorAndMember(): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', JPATH_ROOT . '/components/com_kunena');
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::ADMIN);
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
    }
}
