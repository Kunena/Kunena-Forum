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

use Joomla\CMS\Factory;
use Kunena\Forum\Administrator\Controller\ToolsController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * Tools > Merge users, into an account of Joomla which never opened the forum.
 */
final class MergeIntoNewAccountTest extends ControllerTestCase
{
    protected array $superUsers = [10];

    protected function controller(): string
    {
        return ToolsController::class;
    }

    public function testTheKarmaAndTheRoleGoToTheOtherAccount(): void
    {
        \defined('KPATH_ADMIN') || \define('KPATH_ADMIN', \dirname(__DIR__, 5) . '/src/admin');

        Factory::$language->method('getPluralSuffixes')->willReturn([]);
        $this->user(10);
        $this->user(20, ['karma' => 7, 'moderator' => 1]);
        $this->user(21, null);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 20, 'category_id' => self::CATEGORY, 'role' => 1, 'params' => '']);

        $this->runTask('mergeUsers', 10, ['from' => 20, 'into' => 21, 'block' => 1], 'post', 'administrator');

        $this->assertSame('success', $this->messages[0][1] ?? null, json_encode($this->messages));
        $this->assertSame([21 => 7], array_diff_key($this->column('#__kunena_users', 'karma', '1', 'userid'), [10 => 0, 20 => 0]));
        $this->assertSame([21 => 1], array_diff_key($this->column('#__kunena_users', 'moderator', '1', 'userid'), [10 => 0, 20 => 0]));
    }
}
