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

use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * "Read Only Mode": nobody writes, but an administrator still manages the categories in the backend, and a moderator sees what he may see.
 */
final class ReadOnlyCategoryRightsTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int MEMBER = 20;

    protected function controller(): string
    {
        return TopicController::class;
    }

    public function testTheRightsOfTheCategoryInReadOnlyMode(): void
    {
        $this->setting(['readOnly' => 1]);
        array_map($this->user(...), [self::ADMIN, self::MEMBER]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);

        foreach ([self::ADMIN => true, self::MEMBER => false] as $userid => $expected) {
            // The application and the user of a task.
            $this->runTask('post', $userid, [], 'wrong', 'site');
            $category = KunenaCategoryHelper::get(self::CATEGORY);
            $user     = KunenaUserHelper::get($userid);

            $this->assertSame($expected, $category->isAuthorised('admin', $user), "User $userid");
            $this->assertSame($expected, $category->isAuthorised('moderate', $user), "User $userid");
            $this->assertTrue($category->isAuthorised('read', $user), "User $userid");
            $this->assertFalse($category->isAuthorised('topic.create', $user), "User $userid");
            $this->assertFalse($category->isAuthorised('topic.reply', $user), "User $userid");
        }
    }
}
