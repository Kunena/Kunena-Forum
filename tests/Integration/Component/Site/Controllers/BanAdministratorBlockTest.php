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

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/** An account which an administrator blocked in Joomla is opened by the end of a ban of the forum. */
/**
 * A ban blocks the account, goes on without the block, and blocks it again after an administrator blocked it in Joomla.
 */
final class BanAdministratorBlockTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return UserController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();
        \defined('KPATH_SITE') || \define('KPATH_SITE', JPATH_ROOT . '/components/com_kunena');
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(10);
        $this->user(20);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
    }

    private function ban(array $request): void
    {
        $this->blockSaved = [];
        $this->runTask('ban', 10, ['userid' => 20, 'expiration' => '9999-12-31 23:59:59'] + $request, 'post', 'site');

        foreach ($this->blockSaved as $block) {
            $this->joomla($block);
        }
    }

    private function joomla(int $block): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__users SET block = $block WHERE id = 20")->execute();
    }

    private function blocked(): int
    {
        return (int) $this->fetchAll('SELECT block FROM #__users WHERE id = 20')[0]['block'];
    }

    public function testTheBlockOfAnAdministratorStays(): void
    {
        $this->ban(['banlevel' => 1]);
        $this->assertSame(1, $this->blocked(), 'the forum blocks the account');
        $this->ban(['banlevel' => 0]);
        $this->assertSame(0, $this->blocked(), 'only a ban of the forum is left');
        // An administrator blocks the account in the users of Joomla.
        $this->joomla(1);
        $this->ban(['banlevel' => 1]);
        $this->ban(['banlevel' => 1, 'delban' => '1']);
        $this->assertSame(1, $this->blocked(), 'the block of the administrator stays');
    }
    /**
     * A ban of an older version has no note of who blocked the account: after an edit of its reason the end of the ban left the account blocked
     * for good.
     */
    public function testTheEndOfAnOldBanWhichWasEditedOpensTheAccount(): void
    {
        $this->joomla(1);
        $this->insertRow('#__kunena_users_banned', ['id' => 1, 'userid' => 20, 'blocked' => 1, 'expiration' => '9999-12-31 23:59:59', 'created_by' => 10, 'created_time' => '2024-01-01 00:00:00', 'reason_private' => '', 'reason_public' => '', 'comments' => '[]', 'params' => '[]']);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users SET banned = '9999-12-31 23:59:59' WHERE userid = 20")->execute();
        $this->ban(['banlevel' => 1, 'reason_public' => 'Another reason']);
        $this->assertSame(1, $this->blocked());
        $this->ban(['banlevel' => 1, 'delban' => '1']);
        $this->assertSame(0, $this->blocked());
    }
}
