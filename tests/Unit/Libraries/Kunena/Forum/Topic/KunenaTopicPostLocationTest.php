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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Topic;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The place of a message in its topic (which page of the topic a link to the message opens) is counted from the messages before
 * it. A short cut compared the id of the message with the number of the unread messages of the topic: the message whose id was
 * that number (the message 5 of a topic with 5 unread messages, on a young forum) opened the page of the first unread message.
 */
final class KunenaTopicPostLocationTest extends UnitTestCase
{
    /**
     * [property, value] which were replaced.
     */
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        // Loading the helper of the users makes the current user: it needs an application, a database and the avatars.
        $site = $this->createStub(CMSApplicationInterface::class);
        $site->method('getDispatcher')->willReturn(new Dispatcher());
        $db = $this->createStub(DatabaseDriver::class);
        $db->method('getTableColumns')->willReturn(['userid' => 'int']);

        $this->replace(Factory::class, 'application', $site);
        $this->replace(Factory::class, 'container', (new Container())->set(DatabaseInterface::class, $db)->set('DatabaseDriver', $db));
        $this->replace(KunenaConfig::class, 'instance', self::bare(KunenaConfig::class, ['config' => []]));
        $this->replace(KunenaAvatar::class, 'instance', new KunenaAvatar());

        // A guest, also when another test left a user.
        $this->replace(KunenaUserHelper::class, '_me', self::bare(KunenaUser::class, ['userid' => 0]));

        // The message 5 has two visible messages before it and seventeen after it.
        $this->replace(KunenaMessageHelper::class, '_location', [5 => (object) ['hold' => [0 => ['before' => 2, 'after' => 17]]]]);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->saved) as [$property, $value]) {
            $property->setValue(null, $value);
        }

        $this->saved = [];
    }

    private function replace(string $class, string $name, mixed $value): void
    {
        $property      = new ReflectionProperty($class, $name);
        $this->saved[] = [$property, $property->getValue()];
        $property->setValue(null, $value);
    }

    public function testAMessageWhoseIdIsTheNumberOfUnreadMessagesHasItsOwnPlace(): void
    {
        // A topic of 20 messages (the ids 100 to 200), 5 of them unread. (A shadow topic: its place needs no category.)
        $topic                = (new ReflectionClass(KunenaTopic::class))->newInstanceWithoutConstructor();
        $topic->moved_id      = 1;
        $topic->posts         = 20;
        $topic->first_post_id = 100;
        $topic->last_post_id  = 200;
        $topic->lastread      = 150;
        $topic->unread        = 5;

        $this->assertSame(2, $topic->getPostLocation(5, 'asc', [0 => 0]));
        $this->assertSame(17, $topic->getPostLocation(5, 'desc', [0 => 0]));

        // The first and the last message keep their short cut.
        $this->assertSame(0, $topic->getPostLocation(100, 'asc', [0 => 0]));
        $this->assertSame(19, $topic->getPostLocation(200, 'asc', [0 => 0]));
    }
}
