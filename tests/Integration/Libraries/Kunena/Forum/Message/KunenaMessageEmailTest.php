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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Message;

use Joomla\CMS\Application\ConsoleApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Email\KunenaDigest;
use Kunena\Forum\Libraries\Email\KunenaEmailUnsubscribe;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageSchedule;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\User\KunenaTopicUserHelper;
use Kunena\Forum\Libraries\Integration\KunenaPrivate;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use stdClass;

/**
 * The e-mails of the messages: the e-mail to a user who is mentioned in a post ([mention userid=43]name[/mention]) and the headers of
 * the notifications. The test keeps the e-mails instead of sending them (the mailer of the container gives a Mail which only records).
 */
final class KunenaMessageEmailTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const int CATEGORY = 2;

    private const int TOPIC = 1;

    private const int AUTHOR = 42;

    private const int MENTIONED = 43;

    private const int FIRST = 10;

    private const int REPLY = 11;

    private const int NOW = 1_700_000_000;

    private array $saved = [];

    private array $userColumns = [];

    private bool $userLanguage = false;

    /**
     * The e-mails which were sent: [address, subject, body].
     */
    private array $mails = [];

    /**
     * The languages which were loaded: [file, language].
     */
    private array $loaded = [];

    /**
     * The users of Joomla, as the user factory gives them.
     */
    private array $joomlaUsers = [];

    private array $options = [];

    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        // As in KunenaMessageScheduleTest, with the e-mails on: the mailer keeps them.
        $driver      = $this->getDBDriver();
        $dispatcher  = new Dispatcher();
        $container   = new Container();
        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturnCallback(function (int $id): User {
            if (!isset($this->joomlaUsers[$id])) {
                $user            = new User();
                $user->id        = $id;
                $user->sendEmail = 1;
                $this->joomlaUsers[$id] = $user;
            }

            return $this->joomlaUsers[$id];
        });
        $test  = $this;
        $mails = $this->createStub(MailerFactoryInterface::class);
        $mails->method('createMailer')->willReturnCallback(static fn (): object => new class ($test) extends Mail {
            public function __construct(private $test)
            {
                parent::__construct();
            }

            public function send()
            {
                $this->test->sent($this->getToAddresses(), $this->Subject, $this->Body);

                return true;
            }
        });
        $joomlaConfig = new Registry(['live_site' => 'https://forum.example', 'mailonline' => 1, 'sitename' => 'Forum', 'secret' => 'test-secret']);
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));
        $container->share(UserFactoryInterface::class, static fn (): Stub => $userFactory);
        $container->share(MailerFactoryInterface::class, static fn (): Stub => $mails);
        $container->share('config', static fn (): Registry => $joomlaConfig);
        $language = $this->createStub(Language::class);
        $language->method('transliterate')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        $language->method('_')->willReturnArgument(0);
        $language->method('load')->willReturnCallback(function ($file, $path = '', $lang = null): true {
            $this->loaded[] = [$file, $lang];

            return true;
        });
        $application = $this->createStub(ConsoleApplication::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');
        $application->method('getConfig')->willReturn($joomlaConfig);
        $application->method('get')->willReturnCallback(static fn ($name, $default = null) => $joomlaConfig->get($name, $default));
        $application->method('getLanguage')->willReturn($language);

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, [
            'threadsPerPage'        => 20,
            'ratingEnabled'         => 0,
            'readOnly'              => 0,
            'boardOffline'          => 0,
            'askEmail'              => 1,
            'floodProtection'       => 0,
            'attachmentLimit'       => 0,
            'showNew'               => 1,
            'pubWrite'              => 0,
            'sendEmails'            => 1,
            'mentionEmail'          => 1,
            'fallbackEnglish'       => 0,
            'useMailTemplates'      => 0,
            'useSystemEmails'       => 0,
            'emailSenderName'       => '',
            'email'                 => 'forum@forum.example',
            'boardTitle'            => 'Forum',
            'allowSubscriptions'    => 0,
            'mailModerators'        => 0,
            'mailAdministrators'    => 0,
        ]);
        $this->options = ['config' => $config];

        $access = $this->createStub(KunenaAccess::class);
        $access->method('getAllowedCategories')->willReturn([self::CATEGORY => self::CATEGORY]);
        $access->method('getAllowedHold')->willReturn([0]);
        $access->method('getSubscribers')->willReturn([]);
        $access->method('hasAccessType')->willReturn(true);

        $this->saved = [
            'categories'  => $this->replace(KunenaCategoryHelper::class, '_instances', []),
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'language'    => Factory::$language,
            'config'      => $this->replace(KunenaConfig::class, 'instance', $config),
            'access'      => $this->replace(KunenaAccess::class, 'instance', $access),
            'plugins'     => $this->replace(PluginHelper::class, 'plugins', []),
            'uriBase'     => $this->replace(Uri::class, 'base', []),
            'uriRoot'     => $this->replace(Uri::class, 'root', []),
            'uris'        => $this->replace(Uri::class, 'instances', []),
            'host'        => $_SERVER['HTTP_HOST'] ?? null,
        ];

        $_SERVER['HTTP_HOST'] = 'forum.example';

        Factory::$container   = $container;
        Factory::$application = $application;
        Factory::$language    = $language;

        $this->saved['me']    = $this->replace(KunenaUserHelper::class, '_me', new KunenaUser(0));
        $this->saved['users'] = $this->replace(KunenaUserHelper::class, '_instances', []);
        $this->saved['params'] = $this->replace(KunenaUserHelper::class, 'joomlaParams', []);

        $columns = array_column($this->fetchAll('SHOW COLUMNS FROM #__users'), 'Field');

        foreach (['registerDate' => 'datetime NOT NULL', 'lastvisitDate' => 'datetime NULL'] as $column => $type) {
            if (!\in_array($column, $columns, true)) {
                $driver->setQuery("ALTER TABLE #__users ADD $column $type")->execute();
                $this->userColumns[] = $column;
            }
        }

        // The language of a user is a column which the upgrade of the installation adds (kunena.install.upgrade.xml).
        if (!\in_array('language', array_column($this->fetchAll('SHOW COLUMNS FROM #__kunena_users'), 'Field'), true)) {
            $driver->setQuery('ALTER TABLE #__kunena_users ADD language text NULL')->execute();
            $this->userLanguage = true;
        }

        // The language files of the e-mail are read from the folder of the site of Kunena.
        if (!\defined('KPATH_SITE')) {
            \define('KPATH_SITE', \dirname(__DIR__, 6) . '/src/site');
        }

        $this->insertRow('#__users', ['id' => self::AUTHOR, 'name' => 'Author', 'username' => 'author', 'email' => 'author@forum.example', 'params' => '', 'registerDate' => '2020-01-01 00:00:00']);
        $this->insertRow('#__users', ['id' => self::MENTIONED, 'name' => 'Anna', 'username' => 'anna', 'email' => 'anna@forum.example', 'params' => '', 'registerDate' => '2020-01-01 00:00:00']);

        DBTestHelper::markDirty('#__kunena_user_topics');
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            Factory::$language    = $this->saved['language'];
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(KunenaAccess::class, 'instance', $this->saved['access']);
            $this->replace(PluginHelper::class, 'plugins', $this->saved['plugins']);
            $this->replace(KunenaCategoryHelper::class, '_instances', $this->saved['categories']);
            $this->replace(KunenaUserHelper::class, '_instances', $this->saved['users']);
            $this->replace(KunenaUserHelper::class, '_me', $this->saved['me']);
            $this->replace(KunenaUserHelper::class, 'joomlaParams', $this->saved['params']);
            $this->replace(Uri::class, 'base', $this->saved['uriBase']);
            $this->replace(Uri::class, 'root', $this->saved['uriRoot']);
            $this->replace(Uri::class, 'instances', $this->saved['uris']);

            if ($this->saved['host'] === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $this->saved['host'];
            }

            $this->replace(KunenaTopicHelper::class, '_instances', []);
            $this->replace(KunenaMessageHelper::class, '_instances', []);
            $this->replace(KunenaTopicUserHelper::class, '_instances', []);
            $this->replace(KunenaTopicUserHelper::class, '_topics', []);
        }

        if ($this->userLanguage) {
            $this->getDBDriver()->setQuery('ALTER TABLE #__kunena_users DROP language')->execute();
        }

        foreach ($this->userColumns as $column) {
            $this->getDBDriver()->setQuery("ALTER TABLE #__users DROP $column")->execute();
        }

        parent::tearDown();
    }

    /**
     * Called by the mailer of the test for each e-mail.
     */
    public function sent(array $to, string $subject, string $body): void
    {
        $this->mails[] = [implode(',', array_column($to, 0)), $subject, $body];
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    private function option(string $name, mixed $value): void
    {
        $property = new ReflectionProperty(KunenaConfig::class, 'config');
        $values   = $property->getValue($this->options['config']);
        $values[$name] = $value;
        $property->setValue($this->options['config'], $values);
    }

    /**
     * The topic of the author with its first post, and his reply with the given text.
     */
    private function seed(string $replyText, int $replyHold = KunenaForum::PUBLISHED, int $scheduledTime = 0): void
    {
        $this->insertRow('#__kunena_users', ['userid' => self::AUTHOR, 'posts' => 1]);
        $this->insertRow('#__kunena_users', ['userid' => self::MENTIONED, 'posts' => 0]);
        $this->insertRow('#__kunena_categories', ['id' => 1, 'parentid' => 0, 'name' => 'Section', 'alias' => '1-section', 'published' => 1]);
        $this->insertRow('#__kunena_categories', ['id' => self::CATEGORY, 'parentid' => 1, 'name' => 'Category', 'alias' => '2-category', 'published' => 1, 'numTopics' => 1, 'numPosts' => 1]);
        $this->insertRow('#__kunena_aliases', ['alias' => '2-category', 'type' => 'catid', 'item' => self::CATEGORY]);
        $this->insertRow('#__kunena_topics', [
            'id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1,
            'first_post_id' => self::FIRST, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id' => self::FIRST, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::AUTHOR, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'posts' => 1, 'last_post_id' => self::FIRST, 'owner' => 1]);

        foreach ([[self::FIRST, 0, KunenaForum::PUBLISHED, 1000, 0, 'First'], [self::REPLY, self::FIRST, $replyHold, 1100, $scheduledTime, $replyText]] as [$id, $parent, $hold, $time, $scheduled, $text]) {
            $this->insertRow('#__kunena_messages', [
                'id' => $id, 'parent' => $parent, 'thread' => self::TOPIC, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR,
                'name' => 'Author', 'subject' => 'Topic', 'time' => $time, 'hold' => $hold, 'scheduled_time' => $scheduled,
            ]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => $text]);
        }
    }

    private function mention(): string
    {
        return '[mention userid=' . self::MENTIONED . ']anna[/mention]';
    }

    /**
     * A notification of the queue (it is sent later than the post) goes only to the accounts which still exist and are not
     * blocked: the address was taken when it was queued, so a user whose account was deleted, or removed by the privacy tools of
     * Joomla (which block it and replace its address), got the e-mail at his old address all the same.
     */
    public function testAQueuedNotificationGoesOnlyToTheAccountsWhichAreLeft(): void
    {
        $this->seed('A reply');
        $this->option('emailVisibleAddress', '');
        $this->insertRow('#__users', ['id' => 50, 'name' => 'Blocked', 'username' => 'blocked', 'email' => 'blocked@forum.example', 'params' => '', 'block' => 1, 'registerDate' => '2020-01-01 00:00:00']);
        $this->insertRow('#__users', ['id' => 52, 'name' => 'No profile', 'username' => 'noprofile', 'email' => 'noprofile@forum.example', 'params' => '', 'registerDate' => '2020-01-01 00:00:00']);

        $to = static fn (int $id, string $email): object => (object) ['id' => $id, 'email' => $email, 'subscription' => 1, 'moderator' => 0];

        // The message gives the addresses which it would mail (the body of the e-mail needs the template of a site).
        $message = new class () extends KunenaMessage {
            public array $mailed = [];

            protected function deliverNotification(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId, bool $follower, string $email, string $language, bool $approvedAuthor = false): bool
            {
                $this->mailed[] = $email;

                return true;
            }
        };
        $message->load(self::REPLY);

        // Anna, the blocked user 50, the user 51 whose account is gone, and the user 52 who never opened the forum (no profile).
        $message->sendNotificationNow(
            [$to(self::MENTIONED, 'anna@forum.example'), $to(50, 'blocked@forum.example'), $to(51, 'gone@forum.example'), $to(52, 'noprofile@forum.example')],
            'Topic',
            'http://forum.example/topic',
            0,
            [],
        );

        $this->assertSame(['anna@forum.example', 'noprofile@forum.example'], $message->mailed);
    }

    /**
     * The name of the category in an e-mail is in the language of its reader (on a multilingual site): it was the one of the page of the
     * author. The header for the filters of the mail program is the same for everybody.
     */
    public function testTheCategoryIsInTheLanguageOfTheReader(): void
    {
        $this->seed('A reply');
        $this->option('emailVisibleAddress', '');
        $this->option('emailForumHeaders', 1);
        $this->insertRow('#__kunena_categories_translations', ['category_id' => self::CATEGORY, 'language' => 'nl-NL', 'name' => 'Nieuws']);
        $this->insertRow('#__users', ['id' => 52, 'name' => 'Tom', 'username' => 'tom', 'email' => 'tom@forum.example', 'params' => '', 'registerDate' => '2020-01-01 00:00:00']);
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users SET language = 'nl-NL' WHERE userid = " . self::MENTIONED)->execute();

        $message = new class () extends KunenaMessage {
            public array $subjects = [];

            protected function deliverNotification(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId, bool $follower, string $email, string $language, bool $approvedAuthor = false): bool
            {
                $this->addForumHeaders($mail);
                $this->subjects[$email] = [$subject, array_column($mail->getCustomHeaders(), 1, 0)['X-Forum-Category']];

                return true;
            }
        };
        $message->load(self::REPLY);
        $multilingual           = Multilanguage::$enabled;
        Multilanguage::$enabled = true;

        try {
            $message->sendNotificationNow(
                [
                    (object) ['id' => self::MENTIONED, 'email' => 'anna@forum.example', 'subscription' => 1, 'moderator' => 0],
                    (object) ['id' => 52, 'email' => 'tom@forum.example', 'subscription' => 1, 'moderator' => 0],
                ],
                'Topic',
                'http://forum.example/topic',
                false,
                [],
            );
        } finally {
            Multilanguage::$enabled = $multilingual;
        }

        $this->assertSame(['anna@forum.example' => ['Topic (Nieuws)', 'Category'], 'tom@forum.example' => ['Topic (Category)', 'Category']], $message->subjects);
        $this->assertSame('Category', $message->getCategory()->name);
    }

    /**
     * "You will not receive any further e-mail of this topic until you read it" is for the subscribers who get the first new post only: a
     * moderator gets every post, and his e-mail said so too.
     */
    public function testOnlyTheSubscribersAreToldThatNoMoreEmailComes(): void
    {
        $this->seed('A reply');
        $this->option('emailVisibleAddress', '');
        $this->insertRow('#__users', ['id' => 52, 'name' => 'Moderator', 'username' => 'moderator', 'email' => 'moderator@forum.example', 'params' => '', 'registerDate' => '2020-01-01 00:00:00']);

        $message = new class () extends KunenaMessage {
            public array $told = [];

            protected function deliverNotification(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId, bool $follower, string $email, string $language, bool $approvedAuthor = false): bool
            {
                $this->told[$email] = $once;

                return true;
            }
        };
        $message->load(self::REPLY);
        $message->sendNotificationNow(
            [
                (object) ['id' => self::MENTIONED, 'email' => 'anna@forum.example', 'subscription' => 1, 'moderator' => 0],
                (object) ['id' => 52, 'email' => 'moderator@forum.example', 'subscription' => 0, 'moderator' => 1],
            ],
            'Topic',
            'http://forum.example/topic',
            true,
            [],
        );

        $this->assertSame(['anna@forum.example' => true, 'moderator@forum.example' => false], $message->told);
    }

    /**
     * A user who is banned from the forum (not blocked in Joomla) gets no e-mail of new posts, but he got the one of a mention.
     */
    public function testABannedUserGetsNoEmail(): void
    {
        $this->seed('Hello ' . $this->mention());
        $message = KunenaMessageHelper::get(self::REPLY);
        $user    = KunenaUserHelper::get(self::MENTIONED);
        $this->assertTrue($message->mayGetNotification($user, false));

        $user->banned = '9999-12-31 23:59:59';

        $message->sendMentionNotifications('', false);
        $this->assertSame([], array_column($this->mails, 0));
        $this->assertFalse($message->mayGetNotification($user, false));
    }

    public function testAMentionedUserGetsAnEmail(): void
    {
        $this->seed('Hello ' . $this->mention());

        KunenaMessageHelper::get(self::REPLY)->sendMentionNotifications('', false);

        $this->assertSame(['anna@forum.example'], array_column($this->mails, 0));
    }

    /**
     * A message which was published before and which an edit sent back to review: its approval tells the users whom the edit added,
     * not again those whom the version before the edit mentioned (they got the e-mail at the first publication, and again at each
     * approval).
     */
    public function testTheApprovalOfAnEditedMessageTellsOnlyTheNewMentions(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET notified = 1 WHERE id = ' . self::REPLY)->execute();
        $this->insertRow('#__kunena_messages_history', ['message_id' => self::REPLY, 'edited_by' => self::AUTHOR, 'edited_time' => 1200, 'subject' => 'Topic', 'message' => 'Hello ' . $this->mention()]);

        KunenaMessageHelper::get(self::REPLY, true)->sendApprovalMentionNotifications(true);

        $this->assertSame([], $this->mails);
    }

    /**
     * The first approval tells every mentioned user, also when the approval has marked the message notified already (the state from
     * before the approval decides, not the flag of the message at that time).
     */
    public function testTheFirstApprovalTellsTheMentionedUsers(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET notified = 1 WHERE id = ' . self::REPLY)->execute();

        KunenaMessageHelper::get(self::REPLY, true)->sendApprovalMentionNotifications(false);

        $this->assertSame(['anna@forum.example'], array_column($this->mails, 0));
    }

    public function testTheApprovalOfAnEditedMessageTellsTheUserWhomTheEditAdded(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->getDBDriver()->setQuery('UPDATE #__kunena_messages SET notified = 1 WHERE id = ' . self::REPLY)->execute();
        $this->insertRow('#__kunena_messages_history', ['message_id' => self::REPLY, 'edited_by' => self::AUTHOR, 'edited_time' => 1200, 'subject' => 'Topic', 'message' => 'Hello']);

        KunenaMessageHelper::get(self::REPLY, true)->sendApprovalMentionNotifications(true);

        $this->assertSame(['anna@forum.example'], array_column($this->mails, 0));
    }

    /**
     * A user who ignores the author is not told that the author mentioned him.
     */
    public function testAUserWhoIgnoresTheAuthorGetsNoMentionEmail(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->insertRow('#__kunena_user_ignore', ['user_id' => self::MENTIONED, 'ignored_id' => self::AUTHOR, 'created_time' => 1000]);

        KunenaMessageHelper::get(self::REPLY)->sendMentionNotifications('', false);

        $this->assertSame([], $this->mails);
    }

    /**
     * Neither when the author posts anonymously: the message has no user then (makeAnonymous()), and the ignore list of nobody was
     * read, so an anonymous post reached the user who ignores its author.
     */
    public function testAnAnonymousPostOfAnIgnoredAuthorGivesNoMentionEmail(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->insertRow('#__kunena_user_ignore', ['user_id' => self::MENTIONED, 'ignored_id' => self::AUTHOR, 'created_time' => 1000]);

        // The message as makeAnonymous() leaves it, in the request of the post.
        $message         = KunenaMessageHelper::get(self::REPLY);
        $message->userid = 0;
        (new ReflectionProperty($message, '_anonymousAuthor'))->setValue($message, self::AUTHOR);

        $message->sendMentionNotifications('', false);

        $this->assertSame([], $this->mails);
    }

    /**
     * A reply which quotes a post quotes its mentions: the user who was mentioned in the quoted post got the e-mail of each such reply.
     */
    public function testAMentionInAQuoteSendsNoEmail(): void
    {
        $this->seed('[quote="Author" post=10]Hello ' . $this->mention() . '[/quote] Me too.');

        KunenaMessageHelper::get(self::REPLY)->sendMentionNotifications('', false);

        $this->assertSame([], $this->mails);
    }

    /**
     * "Treat as System Email": the e-mails of the forum go only to the users who receive the system e-mails of Joomla, as the
     * e-mails of the subscriptions do.
     */
    public function testAUserWithoutSystemEmailsGetsNoMentionEmailWhenTheForumSaysSo(): void
    {
        $this->option('useSystemEmails', 1);
        $this->seed('Hello ' . $this->mention());
        Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(self::MENTIONED)->sendEmail = 0;

        KunenaMessageHelper::get(self::REPLY)->sendMentionNotifications('', false);

        $this->assertSame([], $this->mails);
    }

    /**
     * The e-mail is in the language of the user who gets it, as the e-mails of the subscriptions, not in that of the poster.
     */
    public function testTheMentionEmailIsInTheLanguageOfTheMentionedUser(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->getDBDriver()->setQuery('UPDATE #__kunena_users SET language = ' . $this->getDBDriver()->quote('nl-NL') . ' WHERE userid = ' . self::MENTIONED)->execute();

        KunenaMessageHelper::get(self::REPLY)->sendMentionNotifications('', false);

        $this->assertContains(['com_kunena', 'nl-NL'], $this->loaded);
    }

    /**
     * The scheduled task runs outside of the site (the command line, the administrator): the link of the e-mail is the one on the
     * site, as for the e-mails of the subscriptions.
     */
    public function testTheMentionEmailOfAScheduledReplyLinksToTheSite(): void
    {
        $this->seed('Hello ' . $this->mention(), KunenaForum::UNAPPROVED, self::NOW - 60);

        KunenaMessageSchedule::publishDue(self::NOW);

        $this->assertCount(1, $this->mails);
        $this->assertMatchesRegularExpression('#href="https://forum\.example/[^"]*index\.php\?option=com_kunena#', $this->mails[0][2]);
    }

    /**
     * The headers which the notification of the reply gives to the e-mail of the mentioned user (as a subscriber).
     */
    private function notificationHeaders(): array
    {
        $mail = new Mail();
        (new ReflectionMethod(KunenaMessageHelper::get(self::REPLY), 'addNotificationHeaders'))->invoke(KunenaMessageHelper::get(self::REPLY), $mail, 1, self::MENTIONED, false);

        return array_column($mail->getCustomHeaders(), 1, 0);
    }

    /**
     * A reply goes to the subscribers of the category too (categorySubscriptions "post"): the link to unsubscribe of the e-mail of
     * such a subscriber was the one of the topic, to which he did not subscribe. It unsubscribed nothing, the e-mails kept coming.
     */
    public function testTheReplyToASubscriberOfTheCategoryUnsubscribesFromTheCategory(): void
    {
        $this->seed('A reply');
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MENTIONED, 'category_id' => self::CATEGORY, 'subscribed' => 1]);

        $this->assertSame(
            '<' . KunenaEmailUnsubscribe::getPostUrl(KunenaEmailUnsubscribe::CATEGORY, self::CATEGORY, self::MENTIONED) . '>',
            $this->notificationHeaders()['List-Unsubscribe'] ?? null,
        );
    }

    public function testTheReplyToASubscriberOfTheTopicUnsubscribesFromTheTopic(): void
    {
        $this->seed('A reply');
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::MENTIONED, 'category_id' => self::CATEGORY, 'subscribed' => 1]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::MENTIONED, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subscribed' => 1]);

        $this->assertSame(
            '<' . KunenaEmailUnsubscribe::getPostUrl(KunenaEmailUnsubscribe::TOPIC, self::TOPIC, self::MENTIONED) . '>',
            $this->notificationHeaders()['List-Unsubscribe'] ?? null,
        );
    }

    /**
     * The link of an e-mail about a topic which was merged into another one since: the subscription went with the topic (the merge
     * moves the rows of the users), the old topic is a shadow. The link said "done" and stored an unsubscription of the shadow, the
     * subscription of the topic where the posts are kept sending e-mails.
     */
    public function testTheLinkOfAMergedTopicUnsubscribesFromTheTopicWhereItWent(): void
    {
        $this->seed('A reply');
        $this->insertRow('#__kunena_topics', ['id' => 7, 'category_id' => self::CATEGORY, 'subject' => 'Merged', 'hold' => 0, 'moved_id' => self::TOPIC]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => self::MENTIONED, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subscribed' => 1]);

        $this->assertTrue(KunenaEmailUnsubscribe::unsubscribe(KunenaEmailUnsubscribe::TOPIC, 7, self::MENTIONED));

        $this->assertSame(
            [['topic_id' => self::TOPIC, 'subscribed' => 0]],
            $this->fetchAll('SELECT topic_id, subscribed FROM #__kunena_user_topics WHERE user_id = ' . self::MENTIONED . ' ORDER BY topic_id'),
        );
    }

    /**
     * The link used twice (the mail program and the reader): the second time said that the link is not valid.
     */
    public function testTheLinkToUnfollowCanBeUsedTwice(): void
    {
        $this->seed('A reply');
        $this->insertRow('#__kunena_user_follow', ['user_id' => self::MENTIONED, 'followed_id' => 99]);

        for ($i = 0; $i < 2; $i++) {
            $this->assertTrue(KunenaEmailUnsubscribe::unsubscribe(KunenaEmailUnsubscribe::FOLLOW, 99, self::MENTIONED));
            $this->assertSame(0, $this->countRows('#__kunena_user_follow'));
        }
    }

    /**
     * A header is text: the name of the author was escaped for HTML ("Tom &amp; Jerry").
     */
    public function testTheAuthorHeaderIsTheNameAsText(): void
    {
        $this->seed('A reply');
        $this->getDBDriver()->setQuery("UPDATE #__users SET name = 'Tom & Jerry', username = 'Tom & Jerry' WHERE id = " . self::AUTHOR)->execute();
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET name = 'Tom & Jerry' WHERE id = " . self::REPLY)->execute();
        $this->option('emailForumHeaders', 1);

        $this->assertSame('Tom & Jerry', $this->notificationHeaders()['X-Forum-Who'] ?? null);
    }

    /**
     * And the subject is whole: it was cut at a "<".
     */
    public function testTheTopicHeaderIsTheWholeSubject(): void
    {
        $this->seed('A reply');
        $this->getDBDriver()->setQuery("UPDATE #__kunena_topics SET subject = 'I <3 this forum' WHERE id = " . self::TOPIC)->execute();
        $this->option('emailForumHeaders', 1);

        $this->assertSame('I <3 this forum', $this->notificationHeaders()['X-Forum-Topic'] ?? null);
    }

    /**
     * Category subscribers get every post, topic subscribers the first new post only (a note: "category subscription can override
     * topic"): the e-mail of a subscriber of the category said that it was the last one until he read the topic, and his topic
     * subscription was marked as sent. Only the topic subscribers get that now.
     */
    public function testOnlyTheFirstPostIsForTheTopicSubscribersOnly(): void
    {
        $this->seed('A reply');
        $this->option('allowSubscriptions', 1);
        $this->option('categorySubscriptions', 'post');
        $this->option('topicSubscriptions', 'first');
        $this->option('mailModerators', -1);
        $this->option('mailAdministrators', -1);
        $this->option('emailVisibleAddress', 'forum@forum.example');

        // 43 subscribed to the category (and to the topic), 44 to the topic only.
        $recipient = static fn (int $id): stdClass => (object) ['id' => $id, 'email' => "user$id@forum.example", 'subscription' => 1, 'moderator' => 0, 'admin' => 0];
        $access    = $this->createStub(KunenaAccess::class);
        $access->method('getSubscribers')->willReturn([$recipient(self::MENTIONED), $recipient(44)]);
        $access->method('loadSubscribers')->willReturn([(string) self::MENTIONED]);
        $this->replace(KunenaAccess::class, 'instance', $access);

        [$list, $once, $sent] = (new ReflectionMethod(KunenaMessageHelper::get(self::REPLY), 'gatherNotificationData'))->invoke(KunenaMessageHelper::get(self::REPLY));

        $marks = [];

        foreach ($list as $emailTo) {
            $marks[(int) $emailTo->id] = !empty($emailTo->categorySubscriber);
        }

        $this->assertTrue($once);
        $this->assertSame([self::MENTIONED => true, 44 => false], $marks);
        $this->assertSame([44], array_map(intval(...), $sent), 'Only the topic subscription of the topic subscriber is marked as sent.');
    }

    /**
     * A topic subscriber who gets the first new post only is told once also when the e-mails go through the queue (as they do after
     * a post): his subscription was marked as sent only when the task sent the e-mail, so each reply before the task ran was queued
     * for him again, and he got one e-mail for each, every one saying that no more would follow.
     */
    public function testTheQueueMarksTheSubscriptionOfTheFirstPostAsSent(): void
    {
        $this->seed('A reply');
        $this->option('allowSubscriptions', 1);
        $this->option('sendEmails', 1);
        $this->option('digestEmails', 0);
        $this->option('categorySubscriptions', 'topic');
        $this->option('topicSubscriptions', 'first');
        $this->option('mailModerators', -1);
        $this->option('mailAdministrators', -1);
        $this->option('emailVisibleAddress', 'forum@forum.example');
        DBTestHelper::markDirty('#__kunena_notifications_mailsqueue');
        $this->insertRow('#__kunena_user_topics', ['user_id' => 44, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subscribed' => 1]);

        $access = $this->createStub(KunenaAccess::class);
        $access->method('getSubscribers')->willReturn([(object) ['id' => 44, 'email' => 'user44@forum.example', 'subscription' => 1, 'moderator' => 0, 'admin' => 0]]);
        $access->method('loadSubscribers')->willReturn([]);
        $this->replace(KunenaAccess::class, 'instance', $access);

        $this->assertTrue(KunenaMessageHelper::get(self::REPLY)->processNotification());

        $this->assertSame(1, (int) $this->fetchAll('SELECT COUNT(*) AS n FROM #__kunena_notifications_mailsqueue')[0]['n']);
        $this->assertSame([['subscribed' => 2]], $this->fetchAll('SELECT subscribed FROM #__kunena_user_topics WHERE user_id = 44'));
    }

    /**
     * With "E-mail First Update", the digest of a subscriber had only the first new post when somebody else got an e-mail of it.
     */
    public function testASubscriberWithADigestIsNotMarkedAsTold(): void
    {
        $this->seed('A reply');
        $this->subscribers([44, self::MENTIONED]);
        $this->option('digestEmails', 1);
        $this->getDBDriver()->setQuery('UPDATE #__users SET params = ' . $this->getDBDriver()->quote(json_encode([KunenaDigest::PARAM => KunenaDigest::WEEKLY])) . ' WHERE id = ' . self::MENTIONED)->execute();
        $available = $this->replace(KunenaDigest::class, 'available', true);

        foreach ([44, self::MENTIONED] as $userid) {
            $this->insertRow('#__kunena_user_topics', ['user_id' => $userid, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subscribed' => 1]);
        }

        try {
            KunenaMessageHelper::get(self::REPLY)->processNotification();
        } finally {
            $this->replace(KunenaDigest::class, 'available', $available);
        }

        $rows = array_column($this->fetchAll('SELECT user_id, subscribed FROM #__kunena_user_topics WHERE topic_id = ' . self::TOPIC), 'subscribed', 'user_id');
        $this->assertSame([2, 1], [(int) $rows[44], (int) $rows[self::MENTIONED]]);
    }

    /**
     * The subscriber read the topic after the post, before the task sent the e-mail of it: he waits for the next reply again. The task
     * marked him as told once more, and he got no e-mail of the next replies. An e-mail which is sent at once marks him.
     */
    public function testTheTaskLeavesASubscriberWhoHasReadTheTopic(): void
    {
        $this->seed('A reply');
        $this->subscribers([44]);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 44, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subscribed' => 1]);
        $state = fn (): int => (int) $this->fetchAll('SELECT subscribed FROM #__kunena_user_topics WHERE user_id = 44')[0]['subscribed'];

        $this->assertTrue(KunenaMessageHelper::get(self::REPLY)->sendNotificationNow([], 'Reply', 'http://localhost/', true, [44]));
        $this->assertSame(1, $state());

        $this->assertTrue(KunenaMessageHelper::get(self::REPLY)->processNotification(null, false, true));
        $this->assertSame(2, $state());
    }

    /**
     * An edited message has its title as it was typed: one of more than 255 bytes (128 letters of Cyrillic) was refused by the column
     * of the queue, and nobody was told of the post.
     */
    public function testTheQueueTakesALongTitleOfAnEditedMessage(): void
    {
        $this->seed('A reply');
        $this->option('allowSubscriptions', 1);
        $this->option('sendEmails', 1);
        $this->option('digestEmails', 0);
        $this->option('categorySubscriptions', 'topic');
        $this->option('topicSubscriptions', 'first');
        $this->option('mailModerators', -1);
        $this->option('mailAdministrators', -1);
        $this->option('emailVisibleAddress', 'forum@forum.example');
        DBTestHelper::markDirty('#__kunena_notifications_mailsqueue');
        $this->insertRow('#__kunena_user_topics', ['user_id' => 44, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subscribed' => 1]);

        $access = $this->createStub(KunenaAccess::class);
        $access->method('getSubscribers')->willReturn([(object) ['id' => 44, 'email' => 'user44@forum.example', 'subscription' => 1, 'moderator' => 0, 'admin' => 0]]);
        $access->method('loadSubscribers')->willReturn([]);
        $this->replace(KunenaAccess::class, 'instance', $access);

        $message          = KunenaMessageHelper::get(self::REPLY);
        $message->subject = str_repeat('Ж', 200);

        // The strict mode of the database of a site: the tests run without it, and the database cuts the title by itself.
        $driver = $this->getDBDriver();
        $mode   = (string) $driver->setQuery('SELECT @@SESSION.sql_mode')->loadResult();
        $driver->setQuery("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'")->execute();

        try {
            $this->assertTrue($message->processNotification());
        } finally {
            $driver->setQuery('SET SESSION sql_mode = ' . $driver->quote($mode))->execute();
        }

        $this->assertSame([['subject' => str_repeat('Ж', 127)]], $this->fetchAll('SELECT subject FROM #__kunena_notifications_mailsqueue'));
    }

    /**
     * The settings of the subscriptions, with these subscribers (a list for each call).
     */
    private function subscribers(array ...$ids): void
    {
        $this->option('allowSubscriptions', 1);
        $this->option('sendEmails', 1);
        $this->option('digestEmails', 0);
        $this->option('categorySubscriptions', 'topic');
        $this->option('topicSubscriptions', 'first');
        $this->option('mailModerators', -1);
        $this->option('mailAdministrators', -1);
        $this->option('emailVisibleAddress', 'forum@forum.example');
        DBTestHelper::markDirty('#__kunena_notifications_mailsqueue');

        $lists = array_map(static fn (array $list): array => array_map(static fn (int $id): stdClass => (object) [
            'id' => $id, 'email' => $id === self::MENTIONED ? 'anna@forum.example' : "user$id@forum.example", 'subscription' => 1, 'moderator' => 0, 'admin' => 0,
        ], $list), $ids);
        $access = $this->createStub(KunenaAccess::class);
        $access->method('getAllowedCategories')->willReturn([self::CATEGORY => self::CATEGORY]);
        $access->method('getAllowedHold')->willReturn([0]);
        $access->method('hasAccessType')->willReturn(true);
        $access->method('getSubscribers')->willReturnCallback(static function () use (&$lists): array {
            return \count($lists) > 1 ? array_shift($lists) : $lists[0];
        });
        $access->method('loadSubscribers')->willReturn([]);
        $this->replace(KunenaAccess::class, 'instance', $access);
    }

    /**
     * "Treat as System Email": the author of an approved message got the e-mail of the approval without the system e-mails of Joomla.
     */
    public function testTheApprovalEmailFollowsTheSystemEmails(): void
    {
        $this->seed('A reply');
        $this->subscribers([]);
        $this->option('useSystemEmails', 1);

        foreach ([0, 1] as $sendEmail) {
            Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(self::AUTHOR)->sendEmail = $sendEmail;
            KunenaMessageHelper::get(self::REPLY, true)->processNotification(null, true);

            $this->assertSame($sendEmail, (int) $this->fetchAll('SELECT COUNT(*) AS n FROM #__kunena_notifications_mailsqueue')[0]['n']);
        }
    }

    /**
     * And the subscribers without the system e-mails: the inbox tells them (it did not, the option is about the e-mails), and their subscription
     * is not marked as told by an e-mail.
     */
    public function testASubscriberWithoutSystemEmailsIsToldInTheInboxOnly(): void
    {
        $this->seed('A reply');
        $this->subscribers([44]);
        $this->option('useSystemEmails', 1);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 44, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subscribed' => 1]);
        $access = $this->createStub(KunenaAccess::class);
        $access->method('loadSubscribers')->willReturn([]);
        $access->method('getSubscribers')->willReturnCallback(static fn ($catid, $topic, $type = false, $moderators = false, $admins = false, $exclude = null, bool $forInbox = false): array => $forInbox
            ? [(object) ['id' => 44, 'email' => 'user44@forum.example', 'subscription' => 1, 'moderator' => 0, 'admin' => 0, 'sendEmail' => 0]] : []);
        $this->replace(KunenaAccess::class, 'instance', $access);

        $told  = [];
        $inbox = $this->createStub(KunenaPrivate::class);
        $inbox->method('notify')->willReturnCallback(static function (KunenaMessage $message, string $type, array $userids) use (&$told): array {
            $told = [...$told, ...$userids];

            return [];
        });
        $private = $this->replace(KunenaPrivate::class, 'instance', $inbox);

        try {
            KunenaMessageHelper::get(self::REPLY)->processNotification();
        } finally {
            $this->replace(KunenaPrivate::class, 'instance', $private);
        }

        $this->assertSame([44], $told);
        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_notifications_mailsqueue'));
        $this->assertEquals([['subscribed' => 1]], $this->fetchAll('SELECT subscribed FROM #__kunena_user_topics WHERE user_id = 44'));
    }

    /**
     * A subscriber who gets the first new post only, and who is mentioned in it: he is off the list of the subscribers once he was told,
     * and got a second e-mail about the same post, for the mention.
     */
    public function testASubscriberOfTheFirstPostGetsOneEmailWhenItMentionsHim(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->subscribers([self::MENTIONED], []);

        $this->assertTrue(KunenaMessageHelper::get(self::REPLY)->processNotification());
        KunenaMessageHelper::get(self::REPLY, true)->sendMentionNotifications();

        $this->assertSame(1, (int) $this->fetchAll('SELECT COUNT(*) AS n FROM #__kunena_notifications_mailsqueue')[0]['n']);
        $this->assertSame([], $this->mails);
    }

    /**
     * The approval of an edited message sends no notification of the message: a subscriber whom the edit mentions was left out all the same,
     * for the e-mail which did not come.
     */
    public function testTheApprovalOfAnEditedMessageTellsASubscriberWhomTheEditAdded(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->subscribers([self::MENTIONED]);
        $this->insertRow('#__kunena_messages_history', ['message_id' => self::REPLY, 'edited_by' => self::AUTHOR, 'edited_time' => 1200, 'subject' => 'Topic', 'message' => 'Hello']);

        KunenaMessageHelper::get(self::REPLY, true)->sendApprovalMentionNotifications(true);

        $this->assertSame(['anna@forum.example'], array_column($this->mails, 0));
    }

    /**
     * A subscriber who chose a weekly digest and is mentioned gets the e-mail of the mention: he was left out as a user who gets the e-mail
     * of the post, which waits for his digest.
     */
    public function testAMentionedSubscriberWithADigestGetsTheEmailOfTheMention(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->subscribers([self::MENTIONED]);
        $this->option('digestEmails', 1);
        $available = $this->replace(KunenaDigest::class, 'available', true);

        try {
            foreach ([KunenaDigest::WEEKLY => ['anna@forum.example'], KunenaDigest::EACH => []] as $frequency => $expected) {
                $this->mails = [];
                $this->getDBDriver()->setQuery('UPDATE #__users SET params = ' . $this->getDBDriver()->quote(json_encode([KunenaDigest::PARAM => $frequency])) . ' WHERE id = ' . self::MENTIONED)->execute();

                KunenaMessageHelper::get(self::REPLY, true)->sendMentionNotifications();

                $this->assertSame($expected, array_column($this->mails, 0));
            }
        } finally {
            $this->replace(KunenaDigest::class, 'available', $available);
        }
    }

    /**
     * The same subscriber wants no e-mail of the messages of his inbox (or blocked the author): the inbox was not asked about him, and he
     * got the e-mail of the mention.
     */
    public function testAMentionedSubscriberWithADigestWhoWantsNoEmailGetsNone(): void
    {
        $this->seed('Hello ' . $this->mention());
        $this->subscribers([self::MENTIONED]);
        $this->option('digestEmails', 1);
        $this->getDBDriver()->setQuery('UPDATE #__users SET params = ' . $this->getDBDriver()->quote(json_encode([KunenaDigest::PARAM => KunenaDigest::WEEKLY])) . ' WHERE id = ' . self::MENTIONED)->execute();
        $available = $this->replace(KunenaDigest::class, 'available', true);
        $inbox     = $this->createStub(KunenaPrivate::class);
        $inbox->method('notify')->willReturnCallback(static fn (KunenaMessage $message, string $type, array $userids): array => array_values(array_intersect($userids, [self::MENTIONED])));
        $private = $this->replace(KunenaPrivate::class, 'instance', $inbox);

        try {
            KunenaMessageHelper::get(self::REPLY, true)->sendMentionNotifications();

            $this->assertSame([], array_column($this->mails, 0));
        } finally {
            $this->replace(KunenaDigest::class, 'available', $available);
            $this->replace(KunenaPrivate::class, 'instance', $private);
        }
    }

    /**
     * A user without a language of the forum (he did not log in since the update) gets the e-mail in the language of his Joomla account, or
     * in the default language of the site: it was in the language of the member who posted.
     */
    public function testAUserWithoutAStoredLanguageGetsTheLanguageOfHisAccountOrOfTheSite(): void
    {
        $this->seed('Hello ' . $this->mention());
        $component = new ComponentRecord(['id' => 1, 'option' => 'com_languages', 'enabled' => 1, 'params' => '{"site":"de-DE"}']);
        $old       = $this->replace(ComponentHelper::class, 'components', ['com_languages' => $component]);

        try {
            foreach (['{}' => 'de-DE', '{"language":"fr-FR"}' => 'fr-FR'] as $params => $expected) {
                $this->loaded = [];
                $this->replace(KunenaUserHelper::class, 'joomlaParams', []);
                $this->getDBDriver()->setQuery('UPDATE #__users SET params = ' . $this->getDBDriver()->quote($params) . ' WHERE id = ' . self::MENTIONED)->execute();

                KunenaMessageHelper::get(self::REPLY)->sendMentionNotifications('', false);

                $this->assertContains(['com_kunena', $expected], $this->loaded);
            }
        } finally {
            $this->replace(ComponentHelper::class, 'components', $old);
        }
    }

    /**
     * The member whose address is the "Visible E-mail Recipient" gets his e-mails too. He was left out (that address was the "To" of the e-mail
     * with all the others in the BCC, which is no more), and got nothing as soon as another member got an e-mail of the same post.
     */
    public function testTheMemberWithTheVisibleAddressGetsHisMailToo(): void
    {
        $this->seed('A reply');
        $this->option('allowSubscriptions', 1);
        $this->option('categorySubscriptions', 'topic');
        $this->option('topicSubscriptions', 'first');
        $this->option('mailModerators', -1);
        $this->option('mailAdministrators', -1);
        $this->option('emailVisibleAddress', 'user44@forum.example');

        $recipient = static fn (int $id): stdClass => (object) ['id' => $id, 'email' => "user$id@forum.example", 'subscription' => 1, 'moderator' => 0, 'admin' => 0];
        $access    = $this->createStub(KunenaAccess::class);
        $access->method('getSubscribers')->willReturn([$recipient(self::MENTIONED), $recipient(44)]);
        $access->method('loadSubscribers')->willReturn([]);
        $this->replace(KunenaAccess::class, 'instance', $access);

        [, , $sent] = (new ReflectionMethod(KunenaMessageHelper::get(self::REPLY), 'gatherNotificationData'))->invoke(KunenaMessageHelper::get(self::REPLY));

        $this->assertEqualsCanonicalizing([self::MENTIONED, 44], array_map(intval(...), $sent));
        $this->assertStringNotContainsString('emailVisibleAddress', Files::read('src/libraries/kunena/src/Forum/Message/Message/MessageNotificationTrait.php'));
    }

    /**
     * The post was deleted before the task sent its e-mail: the subscriber got none, but stayed marked as told, and was not told of any later
     * post until he opened the topic by himself.
     */
    public function testWhoDoesNotGetTheQueuedMailOfADeletedPostIsToldOfTheNext(): void
    {
        $this->seed('A reply');
        $this->option('allowSubscriptions', 1);
        $this->option('sendEmails', 1);
        $this->option('digestEmails', 0);
        $this->option('categorySubscriptions', 'topic');
        $this->option('topicSubscriptions', 'first');
        $this->option('mailModerators', -1);
        $this->option('mailAdministrators', -1);
        DBTestHelper::markDirty('#__kunena_notifications_mailsqueue');
        $this->insertRow('#__kunena_user_topics', ['user_id' => 44, 'topic_id' => self::TOPIC, 'category_id' => self::CATEGORY, 'subscribed' => 1]);

        $access = $this->createStub(KunenaAccess::class);
        $access->method('getSubscribers')->willReturn([(object) ['id' => 44, 'email' => 'user44@forum.example', 'subscription' => 1, 'moderator' => 0, 'admin' => 0]]);
        $access->method('loadSubscribers')->willReturn([]);
        $this->replace(KunenaAccess::class, 'instance', $access);

        $reply = KunenaMessageHelper::get(self::REPLY);
        $this->assertTrue($reply->processNotification());
        $this->assertSame([['subscribed' => 2]], $this->fetchAll('SELECT subscribed FROM #__kunena_user_topics WHERE user_id = 44'));

        $mail        = $this->fetchAll('SELECT * FROM #__kunena_notifications_mailsqueue')[0];
        $reply->hold = 2;
        $reply->sendNotificationNow(json_decode($mail['emailListJson']), $mail['subject'], $mail['url'], $mail['once'], json_decode($mail['sentusers']));

        $this->assertSame([['subscribed' => 1]], $this->fetchAll('SELECT subscribed FROM #__kunena_user_topics WHERE user_id = 44'));
    }
    /**
     * A longer title in another alphabet (and any long title with the mail function of PHP) stopped the mails to all subscribers: the header
     * was encoded over several lines, which the mailer refuses. The mail has the title, encoded once.
     */
    public function testALongTitleInAnotherAlphabetIsSent(): void
    {
        $this->option('emailForumHeaders', 1);
        $this->seed('A reply');

        foreach ([str_repeat('Καλημέρα κόσμε ', 5) . 'τέλος', str_repeat('论坛的问题', 8), str_repeat('A long title of a topic ', 6) . 'end'] as $subject) {
            $this->getDBDriver()->setQuery('UPDATE #__kunena_topics SET subject = ' . $this->getDBDriver()->quote($subject) . ' WHERE id = ' . self::TOPIC)->execute();
            KunenaTopicHelper::get(self::TOPIC, true);

            foreach (['smtp', 'mail'] as $mailer) {
                $mail          = new Mail();
                $mail->CharSet = 'utf-8';
                $mail->Mailer  = $mailer;
                (new ReflectionMethod(KunenaMessage::class, 'addForumHeaders'))->invoke(KunenaMessageHelper::get(self::REPLY, true), $mail);

                $this->assertSame($subject, array_column($mail->getCustomHeaders(), 1, 0)['X-Forum-Topic'] ?? null);
                $this->assertSame(1, preg_match('/^X-Forum-Topic: (.*(?:\R[ \t].*)*)/m', $mail->createHeader(), $header));
                $this->assertSame($subject, iconv_mime_decode(trim($header[1]), 0, 'UTF-8'));
            }
        }
    }
    /**
     * The e-mails which the queue gives now: [address, subject].
     */
    private function runQueue(): array
    {
        $sent = [];

        foreach ($this->fetchAll('SELECT * FROM #__kunena_notifications_mailsqueue ORDER BY id') as $mail) {
            $message = new class () extends KunenaMessage {
                public array $mailed = [];

                protected function deliverNotification(Mail $mail, int $subscription, string $subject, string $url, bool $once, int $recipientId, bool $follower, string $email, string $language, bool $approvedAuthor = false): bool
                {
                    $this->mailed[] = [$email, $subject];

                    return true;
                }
            };
            $message->load((int) $mail['messageId']);
            $message->sendNotificationNow(json_decode((string) $mail['emailListJson']), $mail['subject'], $mail['url'], $mail['once'], json_decode((string) $mail['sentusers']));
            $sent = [...$sent, ...$message->mailed];
        }

        return $sent;
    }

    public function testAFollowerIsNotMailedOfATopicWhichItsAuthorMadeAnonymous(): void
    {
        $this->seed('A reply');
        $this->subscribers([]);
        $this->option('enableFollow', 1);
        $this->insertRow('#__kunena_user_follow', ['user_id' => self::MENTIONED, 'followed_id' => self::AUTHOR]);
        $first = KunenaMessageHelper::get(self::FIRST);
        $first->processNotification();
        $this->assertSame([['anna@forum.example', 'Topic (Category)']], $this->runQueue());

        $this->replace(KunenaUserHelper::class, '_me', KunenaUserHelper::get(self::AUTHOR));
        $first->makeAnonymous();
        $this->assertTrue($first->save());
        $this->assertSame([], $this->runQueue());
    }
    public function testTheQueueUsesTheAddressOfNow(): void
    {
        $this->seed('A reply');
        $this->subscribers([self::MENTIONED]);
        KunenaMessageHelper::get(self::REPLY)->processNotification();
        $this->getDBDriver()->setQuery("UPDATE #__users SET email = 'new@forum.example' WHERE id = " . self::MENTIONED)->execute();
        $this->replace(KunenaUserHelper::class, '_instances', []);

        $this->assertSame(['new@forum.example'], array_column($this->runQueue(), 0));
    }
    public function testTheQueueUsesTheTitleOfNow(): void
    {
        $this->seed('A reply');
        $this->subscribers([self::MENTIONED]);
        KunenaMessageHelper::get(self::REPLY)->processNotification();
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET subject = 'Cleaned' WHERE id = " . self::REPLY)->execute();

        $this->assertSame(['Cleaned (Category)'], array_column($this->runQueue(), 1));
    }
    /**
     * A collected post which waits for approval when the digest is sent is in the next one; a deleted one is not.
     */
    public function testTheDigestKeepsAPostWhichWaitsForApproval(): void
    {
        $this->seed('A reply');
        $this->subscribers([self::MENTIONED]);
        DBTestHelper::markDirty('#__kunena_digest');
        $factory = $this->createStub(LanguageFactoryInterface::class);
        $factory->method('createLanguage')->willReturn(Factory::$language);
        Factory::$container->share(LanguageFactoryInterface::class, static fn (): Stub => $factory);
        KunenaDigest::collect(self::REPLY, [self::MENTIONED], 1100);
        $left = [];

        foreach ([KunenaForum::UNAPPROVED, KunenaForum::DELETED] as $hold) {
            $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET hold = $hold WHERE id = " . self::REPLY)->execute();
            $this->replace(KunenaMessageHelper::class, '_instances', []);
            KunenaDigest::sendDue(1100 + 90000 * ($hold + 1));
            $left[] = \count($this->fetchAll('SELECT message_id FROM #__kunena_digest'));
        }

        $this->assertSame([], $this->mails);
        $this->assertSame([1, 0], $left);
    }
}
