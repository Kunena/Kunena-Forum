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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * A message which was deleted (or whose topic was deleted) after it was posted is mailed to nobody from the queue: the rights of
 * the category let the administrators (or the moderators, with the option to see the deleted posts) read it, and each of them on
 * the list got the whole text of the deleted post (the spam which was deleted before the task ran).
 */
#[AllowMockObjectsWithoutExpectations]
class KunenaMessageNotificationDeletedTest extends UnitTestCase
{
    private mixed $access = null;

    protected function setUp(): void
    {
        parent::setUp();

        $access = $this->createStub(KunenaAccess::class);
        $access->method('hasAccessType')->willReturn(true);
        $property     = new ReflectionProperty(KunenaAccess::class, 'instance');
        $this->access = $property->getValue();
        $property->setValue(null, $access);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(KunenaAccess::class, 'instance'))->setValue(null, $this->access);

        parent::tearDown();
    }

    public static function holds(): array
    {
        return [
            'the message is deleted'    => [2, 0, false],
            'its topic is deleted'      => [0, 3, false],
            'the message is published'  => [0, 0, true],
        ];
    }

    #[DataProvider('holds')]
    public function testADeletedMessageIsMailedToNobody(int $messageHold, int $topicHold, bool $expected): void
    {
        $topic       = $this->createStub(KunenaTopic::class);
        $topic->hold = $topicHold;

        $category             = $this->createStub(KunenaCategory::class);
        $category->accesstype = 'joomla.level';

        // An administrator may read the deleted posts.
        $message = $this->createPartialMock(KunenaMessage::class, ['getTopic', 'getCategory', 'isAuthorised']);
        $message->method('getTopic')->willReturn($topic);
        $message->method('getCategory')->willReturn($category);
        $message->method('isAuthorised')->willReturn(true);
        $message->hold = $messageHold;

        $admin           = $this->createStub(KunenaUser::class);
        $admin->username = 'admin';
        $admin->blocked  = 0;
        $admin->method('exists')->willReturn(true);

        $this->assertSame($expected, $message->mayGetNotification($admin, true));
    }
}
