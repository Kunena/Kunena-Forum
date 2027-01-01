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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Joomla\CMS\Application\ConsoleApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Dispatcher;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionProperty;
use stdClass;

/**
 * Who gets the e-mail of a queued notification, which is sent later than the message was posted. The task takes who may not get it
 * any more off the list, as sent: a recipient who was refused by mistake never got the e-mail, and nothing told it.
 */
final class KunenaMessageQueuedRecipientTest extends UnitTestCase
{
    private const int CATEGORY = 5;

    private const int MEMBER = 801;

    /**
     * An account of Joomla which never opened the forum: no row in #__kunena_users.
     */
    private const int NO_PROFILE = 802;

    private const int BLOCKED = 803;

    private const int DELETED = 804;

    private const int MODERATOR = 805;

    private array $statics = [];

    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        \defined('KPATH_SITE') or \define('KPATH_SITE', \dirname(__DIR__, 6) . '/src/site');

        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('en-GB');
        $language->method('load')->willReturn(true);
        $language->method('_')->willReturnArgument(0);

        $application = $this->createStub(ConsoleApplication::class);
        // The first use of KunenaUserHelper loads the current user.
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $application->method('getLanguage')->willReturn($language);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');

        $this->saved = [Factory::$application, Factory::$language, EmptyDatabase::install()];

        Factory::$application = $application;
        Factory::$language    = $language;

        $mailers = $this->createStub(MailerFactoryInterface::class);
        $mailers->method('createMailer')->willReturnCallback(static fn (): Mail => new Mail());
        Factory::$container->share(MailerFactoryInterface::class, static fn (): Stub => $mailers);

        $user = fn (int $id, string $username, bool $profile, int $blocked = 0): KunenaUser => $this->bare(
            KunenaUser::class,
            ['userid' => $id, 'username' => $username, '_exists' => $profile, 'blocked' => $blocked, 'banned' => null],
        );

        $this->replace(PluginHelper::class, 'plugins', []);
        $this->replace(KunenaConfig::class, 'instance', $this->config());
        $this->replace(KunenaAvatar::class, 'instance', null);
        $this->replace(KunenaUserHelper::class, '_me', $user(0, '', false));
        $this->replace(KunenaUserHelper::class, '_instances', [
            self::MEMBER     => $user(self::MEMBER, 'member', true),
            self::NO_PROFILE => $user(self::NO_PROFILE, 'noprofile', false),
            self::BLOCKED    => $user(self::BLOCKED, 'blocked', true, 1),
            self::DELETED    => $user(self::DELETED, '', false),
            self::MODERATOR  => $user(self::MODERATOR, 'moderator', true),
        ]);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->statics) as [$class, $name, $value]) {
            (new ReflectionProperty($class, $name))->setValue(null, $value);
        }

        if ($this->saved) {
            [Factory::$application, Factory::$language, Factory::$container] = $this->saved;
        }
    }

    /**
     * Without the integration which gives an access type (JomSocial here) nobody seems to have the right to read
     * its categories: all the subscribers were taken off the list without an e-mail.
     */
    public function testACategoryWhoseRightsNobodyKnowsIsMailedToTheList(): void
    {
        $this->category('jomsocial', []);

        $this->assertSame([self::MEMBER, self::NO_PROFILE, self::MODERATOR], $this->mailed(0));
    }

    /**
     * An account without a profile of the forum does not exist for Kunena (KunenaUser::exists()), but it may be subscribed.
     */
    public function testAnAccountWithoutAProfileGetsTheMail(): void
    {
        $this->category('joomla.level', [self::MEMBER, self::NO_PROFILE, self::MODERATOR]);

        $this->assertSame([self::MEMBER, self::NO_PROFILE, self::MODERATOR], $this->mailed(0));
    }

    /**
     * Where the rights are known, they count: the message may have been moved to a closed category since.
     */
    public function testWhoMayNotReadTheCategoryAnyMoreGetsNoMail(): void
    {
        $this->category('joomla.level', [self::MODERATOR]);

        $this->assertSame([self::MODERATOR], $this->mailed(0));
    }

    public static function accessTypes(): array
    {
        return ['known' => ['joomla.level'], 'not known' => ['jomsocial']];
    }

    #[DataProvider('accessTypes')]
    public function testADeletedMessageIsNotMailed(string $type): void
    {
        $this->category($type, [self::MEMBER, self::NO_PROFILE, self::MODERATOR]);

        $this->assertSame([], $this->mailed(2));
    }

    /**
     * A message which waits for approval is for the moderators: also for one without a profile (an administrator who never opened the
     * forum), who is on the list as a moderator, as Kunena knows no moderator without a profile.
     */
    #[DataProvider('accessTypes')]
    public function testAMessageWhichWaitsForApprovalIsMailedToTheModerators(string $type): void
    {
        $this->category($type, [self::MEMBER, self::NO_PROFILE, self::MODERATOR]);

        $this->assertSame([self::MODERATOR], $this->mailed(1));
        $this->assertSame([self::NO_PROFILE, self::MODERATOR], $this->mailed(1, [self::NO_PROFILE]));
    }

    /**
     * The whole topic went back to wait for approval after the post: the posts of it are for the moderators only, also where nobody
     * knows the rights of the category.
     */
    #[DataProvider('accessTypes')]
    public function testAMessageOfATopicWhichWaitsForApprovalIsMailedToTheModerators(string $type): void
    {
        $this->category($type, [self::MEMBER, self::NO_PROFILE, self::MODERATOR]);

        $this->assertSame([self::MODERATOR], $this->mailed(0, [], 1));
        $this->assertSame([self::NO_PROFILE, self::MODERATOR], $this->mailed(0, [self::NO_PROFILE], 1));
        $this->assertSame([], $this->mailed(0, [], 2));
    }

    /**
     * A post which was published, and went back to wait for approval before the task ran (its author corrected it, or it was reported): its
     * subscribers were taken off the list, and the approval tells only those of a post which was not published before.
     */
    public function testTheSubscribersOfAPostWhichWaitsAgainStayOnTheList(): void
    {
        $this->category('joomla.level', [self::MEMBER, self::NO_PROFILE, self::MODERATOR]);

        $this->assertSame([[self::MODERATOR], [self::MODERATOR]], $this->send(1, [], null, 1));
        $this->assertSame([[self::MODERATOR], [self::MODERATOR]], $this->send(0, [], 1, 1));

        // It is approved, or deleted.
        $this->assertSame([self::MEMBER, self::NO_PROFILE, self::MODERATOR], $this->send(0, [], null, 1)[0]);
        $this->assertCount(5, $this->send(2, [], null, 1)[1]);
    }

    /**
     * An address of an imported account which Joomla takes and the mailer refuses: the e-mails to all who came after it on the list never went.
     */
    public function testAnAddressWhichTheMailerRefusesDoesNotStopTheOthers(): void
    {
        $mail = new class () extends Mail {
            public array $sent = [];

            public function send()
            {
                $this->sent[] = $this->getToAddresses()[0][0];

                return true;
            }
        };

        $this->assertFalse(KunenaEmail::send($mail, ['x@1..1', 'joe@example.org']));
        $this->assertSame(['joe@example.org'], $mail->sent);
    }

    private function config(): KunenaConfig
    {
        return $this->bare(KunenaConfig::class, ['config' => [
            'boardTitle'          => 'Forum',
            'email'               => 'forum@example.test',
            'emailSenderName'     => 'Forum',
            'emailVisibleAddress' => '',
            'fallbackEnglish'     => 0,
            'modSeeDeleted'       => '2',
            'readOnly'            => 0,
        ]]);
    }

    /**
     * The category of the message, and who may read it. Only the access types of Joomla are known, as on the console.
     */
    private function category(string $type, array $readers): void
    {
        $allowed = array_fill_keys([self::MEMBER, self::NO_PROFILE, self::BLOCKED, self::DELETED, self::MODERATOR], []);

        foreach ($readers as $reader) {
            $allowed[$reader] = [self::CATEGORY => self::CATEGORY];
        }

        // A moderator reads his category whatever its access type is.
        $allowed[self::MODERATOR] = [self::CATEGORY => self::CATEGORY];

        $this->replace(KunenaAccess::class, 'instance', $this->bare(KunenaAccess::class, [
            'accesstypes'        => ['all' => [], 'joomla.level' => [new stdClass()], 'joomla.group' => [new stdClass()]],
            'allowedCategories'  => $allowed,
            'adminsByUserid'     => [],
            'moderatorsByUserid' => [self::MODERATOR => [self::CATEGORY => 1]],
        ]));
        $this->replace(KunenaCategoryHelper::class, '_instances', [
            self::CATEGORY => $this->bare(KunenaCategory::class, [
                'id' => self::CATEGORY, 'name' => 'Category', 'accesstype' => $type, 'published' => 1, 'params' => new Registry(), '_exists' => true,
            ]),
        ]);
    }

    /**
     * Send the notification to all the accounts: the users who got the e-mail. Everybody is taken off the list of the queue.
     */
    private function mailed(int $hold, array $moderators = [], ?int $topicHold = null): array
    {
        [$mailed, $taken] = $this->send($hold, $moderators, $topicHold);

        $this->assertSame([self::MEMBER, self::NO_PROFILE, self::BLOCKED, self::DELETED, self::MODERATOR], $taken);

        return $mailed;
    }

    /**
     * The users who got the e-mail, and the users who were taken off the list.
     */
    private function send(int $hold, array $moderators = [], ?int $topicHold = null, int $notified = 0): array
    {
        // The message gives the users whom it would mail (the body of the e-mail needs the template of a site).
        $class = new class () extends KunenaMessage {
            public array $mailed = [];

            public function __construct()
            {
            }

            protected function deliverNotification(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId, bool $follower, string $email, string $language, bool $approvedAuthor = false): bool
            {
                $this->mailed[] = $recipientId;

                return true;
            }
        };
        $message = $this->bare($class::class, [
            'id'      => 11,
            'catid'   => self::CATEGORY,
            'userid'  => 42,
            'hold'    => $hold,
            'notified' => $notified,
            '_exists' => true,
            '_config' => KunenaConfig::getInstance(),
            '_topic'  => $this->bare(KunenaTopic::class, ['id' => 1, 'category_id' => self::CATEGORY, 'hold' => $topicHold ?? $hold, '_exists' => true]),
        ]);

        $list = [];
        $taken = [];

        foreach ([self::MEMBER, self::NO_PROFILE, self::BLOCKED, self::DELETED, self::MODERATOR] as $id) {
            $list[] = (object) ['id' => $id, 'email' => "u$id@example.test", 'subscription' => 1, 'moderator' => (int) \in_array($id, $moderators, true), 'admin' => 0];
        }

        $message->sendNotificationNow($list, 'Topic', 'https://forum.example.test/topic', 0, [], static function ($index) use (&$taken): void {
            $taken[] = $index;
        });

        return [$message->mailed, array_map(static fn (int $index): int => $list[$index]->id, $taken)];
    }

    private function replace(string $class, string $name, mixed $value): void
    {
        $property        = new ReflectionProperty($class, $name);
        $this->statics[] = [$class, $name, $property->getValue()];
        $property->setValue(null, $value);
    }
}
