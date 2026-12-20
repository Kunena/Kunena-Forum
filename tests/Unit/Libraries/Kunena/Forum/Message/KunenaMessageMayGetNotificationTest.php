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

use Joomla\CMS\Application\ConsoleApplication;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use stdClass;

/**
 * Who of the list of a queued notification, made when the message was posted, still gets the e-mail. Who is refused is taken off the
 * list as sent: a user who was refused by mistake never got the e-mail, and nothing told it.
 */
class KunenaMessageMayGetNotificationTest extends UnitTestCase
{
    private const CATEGORY = 5;

    private const MODERATOR = 805;

    private mixed $access = null;

    private mixed $application = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        $application = $this->createStub(ConsoleApplication::class);
        $application->method('isClient')->willReturnCallback(static fn ($client) => $client === 'cli');

        $this->application    = Factory::$application;
        Factory::$application = $application;

        $instance     = new ReflectionProperty(KunenaAccess::class, 'instance');
        $this->access = $instance->getValue();

        // On the console only the access types of Joomla are known.
        $instance->setValue(null, $this->bare(KunenaAccess::class, [
            'accesstypes'        => ['all' => [], 'joomla.level' => [new stdClass()]],
            'adminsByUserid'     => [],
            'moderatorsByUserid' => [self::MODERATOR => [self::CATEGORY => 1]],
        ]));
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            (new ReflectionProperty(KunenaAccess::class, 'instance'))->setValue(null, $this->access);
            Factory::$application = $this->application;
        }
    }

    /**
     * The access type, the state (hold) of the message, whether Kunena lets the user read it, the user, whether he is on the list as a
     * moderator, and whether he gets the e-mail.
     */
    public static function recipients(): array
    {
        return [
            'may read it'                                      => ['joomla.level', 0, true, 'member', false, true],
            'may not read it any more'                         => ['joomla.level', 0, false, 'member', false, false],
            'no profile of the forum'                          => ['joomla.level', 0, true, 'no profile', false, true],
            'blocked since'                                    => ['joomla.level', 0, true, 'blocked', false, false],
            'deleted since'                                    => ['joomla.level', 0, true, 'deleted', false, false],
            'waits for approval, moderator'                    => ['joomla.level', 1, true, 'moderator', true, true],
            'waits for approval, administrator, no profile'    => ['joomla.level', 1, false, 'no profile', true, true],
            'waits for approval, subscriber without a profile' => ['joomla.level', 1, false, 'no profile', false, false],
            'deleted message, administrator, no profile'       => ['joomla.level', 2, false, 'no profile', true, false],
            'rights not known, subscriber'                     => ['jomsocial', 0, false, 'member', false, true],
            'rights not known, blocked'                        => ['jomsocial', 0, false, 'blocked', false, false],
            'rights not known, waits, subscriber'              => ['jomsocial', 1, false, 'member', false, false],
            'rights not known, waits, moderator'               => ['jomsocial', 1, false, 'moderator', true, true],
            'rights not known, waits, administrator'           => ['jomsocial', 1, false, 'no profile', true, true],
            'rights not known, deleted message'                => ['jomsocial', 2, false, 'moderator', true, false],
        ];
    }

    #[DataProvider('recipients')]
    public function testWhoStillGetsTheMail(string $type, int $hold, bool $mayRead, string $user, bool $moderates, bool $expected): void
    {
        $users = [
            'member'     => ['userid' => 801, 'username' => 'member', '_exists' => true, 'blocked' => 0],
            'no profile' => ['userid' => 802, 'username' => 'noprofile', '_exists' => false, 'blocked' => 0],
            'blocked'    => ['userid' => 803, 'username' => 'blocked', '_exists' => true, 'blocked' => 1],
            'deleted'    => ['userid' => 804, 'username' => null, '_exists' => false, 'blocked' => null],
            'moderator'  => ['userid' => self::MODERATOR, 'username' => 'moderator', '_exists' => true, 'blocked' => 0],
        ];

        $class = new class () extends KunenaMessage {
            public bool $mayRead = false;

            public KunenaCategory $testCategory;

            public KunenaTopic $testTopic;

            public function __construct()
            {
            }

            public function isAuthorised(string $action = 'read', ?KunenaUser $user = null)
            {
                return $this->mayRead;
            }

            public function getCategory(): KunenaCategory
            {
                return $this->testCategory;
            }

            public function getTopic(): ?KunenaTopic
            {
                return $this->testTopic;
            }
        };

        $message = $this->bare($class::class, [
            'id'           => 11,
            'hold'         => $hold,
            'mayRead'      => $mayRead,
            'testCategory' => $this->bare(KunenaCategory::class, ['id' => self::CATEGORY, 'accesstype' => $type, '_exists' => true]),
            'testTopic'    => $this->bare(KunenaTopic::class, ['id' => 1, 'hold' => 0]),
        ]);

        $recipient = $this->bare(KunenaUser::class, $users[$user] + ['banned' => null]);

        $this->assertSame($expected, $this->invoke($message, 'mayGetNotification', $recipient, $moderates));
    }
}
