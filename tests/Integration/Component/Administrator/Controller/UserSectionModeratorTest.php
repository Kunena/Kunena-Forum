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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Kunena\Forum\Administrator\Controller\UserController;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/** "Moderator: No" of the user page leaves the right in a section (a category which was moved to the top level). */
/**
 * "Moderator: No" in the backend takes the right in a section too, which the list of the page does not have.
 */
final class UserSectionModeratorTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return UserController::class;
    }

    public function testNoModeratorMeansNone(): void
    {
        \defined('KPATH_SITE') || \define('KPATH_SITE', JPATH_ROOT . '/components/com_kunena');
        $this->user(10);
        $this->user(20);
        $this->superUsers = [10];
        $this->rights     = ['core.manage:com_kunena'];
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);

        foreach ([self::SECTION, self::CATEGORY] as $catid) {
            $this->insertRow('#__kunena_user_categories', ['user_id' => 20, 'category_id' => $catid, 'role' => 1, 'params' => '']);
        }

        $this->getDBDriver()->setQuery('UPDATE #__kunena_users SET moderator = 1 WHERE userid = 20')->execute();
        $this->runTask('save', 10, ['uid' => 20, 'moderator' => 0, 'signature' => '', 'newView' => '', 'newRank' => '0', 'newOrder' => 0, 'hidemail' => 1, 'showonline' => 1, 'cansubscribe' => -1, 'userlisttime' => -2, 'gender' => 0], 'post', 'administrator');
        KunenaAccess::getInstance()->clearCache();
        $this->assertFalse(KunenaUserHelper::get(20, true)->isModeratorAnywhere(), 'still staff');
        $this->assertSame([], $this->fetchAll('SELECT category_id FROM #__kunena_user_categories WHERE user_id = 20 AND role = 1'));
        $this->assertSame(0, (int) $this->fetchAll('SELECT moderator FROM #__kunena_users WHERE userid = 20')[0]['moderator']);
    }
}
