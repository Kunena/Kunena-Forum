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

namespace Kunena\Tests\Integration\Plugin\Kunena\Inbox;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Integration\KunenaProfile;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\KunenaPrivateInbox;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * The names in the inbox: the page puts every value of the JSON into the page escaped (esc() of its script), so the names come as
 * text. They came HTML-escaped already (getName()), and "Tom & Jerry" read "Tom &amp; Jerry" in the list, the conversation and the
 * list of the blocked users.
 */
final class InboxHelperNamesTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $root = \dirname(__DIR__, 5);
        require_once $root . '/src/plugins/plg_kunena_inbox/src/Helper/InboxAttachments.php';
        require_once $root . '/src/plugins/plg_kunena_inbox/src/Helper/InboxHelper.php';

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');

        // The forum shows the usernames, a user can not choose; no profile integration.
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['username' => 1, 'userCanChooseName' => 0, 'displayNameField' => 0]);
        $profile          = new KunenaProfile();
        $profile->enabled = false;

        // The user 11 is "Tom & Jerry".
        $tom = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();
        foreach (['userid' => 11, 'username' => 'Tom & Jerry', 'name' => 'Tom & Jerry'] as $name => $value) {
            (new ReflectionProperty(KunenaUser::class, $name))->setValue($tom, $value);
        }

        // A command line application without plugins: the helper of the users finds the current user (a guest) with it.
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $application->method('getLanguage')->willReturn($language);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');

        $this->saved = [
            'container'   => Factory::$container,
            'language'    => Factory::$language,
            'application' => Factory::$application,
            'plugins'     => $this->replace(PluginHelper::class, 'plugins', []),
            'config'    => $this->replace(KunenaConfig::class, 'instance', $config),
            'profile'   => $this->replace(KunenaProfile::class, 'instance', $profile),
        ];

        Factory::$container   = $container;
        Factory::$language    = $language;
        Factory::$application = $application;

        $this->saved['users'] = $this->replace(KunenaUserHelper::class, '_instances', [11 => $tom]);

        foreach (explode(';', (string) file_get_contents($root . '/src/plugins/plg_kunena_inbox/sql/install.mysql.utf8.sql')) as $sql) {
            if (trim($sql) !== '') {
                $driver->setQuery($sql)->execute();
            }
        }

        // The tables of the plugin are dropped after the test: their rows are not ones which the helper of the tests empties.
        $driver->setQuery('INSERT INTO #__kunena_inbox_blocks (user_id, blocked_id, created_time) VALUES (10, 11, 1)')->execute();
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            foreach (['#__kunena_inbox', '#__kunena_inbox_attachments', '#__kunena_inbox_blocks'] as $table) {
                $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS ' . $table)->execute();
            }

            Factory::$container = $this->saved['container'];
            Factory::$language  = $this->saved['language'];
            Factory::$application = $this->saved['application'];
            $this->replace(PluginHelper::class, 'plugins', $this->saved['plugins']);
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(KunenaProfile::class, 'instance', $this->saved['profile']);
            $this->replace(KunenaUserHelper::class, '_instances', $this->saved['users']);
        }

        parent::tearDown();
    }

    public function testTheListOfTheBlockedUsersHasTheNamesAsText(): void
    {
        $this->assertSame([['id' => 11, 'name' => 'Tom & Jerry']], InboxHelper::getBlocked(10));
    }

    /**
     * A user who blocked another one gets no e-mail of his mentions (nor of his thanks): the inbox left the notification out, the
     * e-mail was sent all the same. (User 10 blocked user 11.)
     */
    public function testNoMailOfTheMentionOfABlockedUser(): void
    {
        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_kunena_inbox/src/Helper/KunenaPrivateInbox.php';

        $message = (new ReflectionClass(KunenaMessage::class))->newInstanceWithoutConstructor();
        foreach (['id' => 61, 'thread' => 60, 'catid' => 2, 'userid' => 11, 'subject' => 'Hello'] as $name => $value) {
            $message->{$name} = $value;
        }

        // The e-mail is on by default: only the user who blocked the author is left out of it.
        $inbox = new KunenaPrivateInbox(new Registry(['notifications' => 1, 'emailDefault' => 1]));

        $this->assertSame([10], $inbox->notify($message, 'mention', [10, 12]));
    }

    /**
     * The notification of a post of a visitor (or of an anonymous post) names him as the topic does: the sender has no account, so the
     * list read " wrote in the topic ...".
     */
    public function testANotificationNamesTheVisitorWhoWrote(): void
    {
        $visitor = $this->createStub(KunenaUser::class);
        $visitor->method('getName')->willReturn('Tom & Visitor');
        $message = $this->createStub(KunenaMessage::class);
        $message->method('exists')->willReturn(true);
        $message->method('isAuthorised')->willReturn(true);
        $message->method('getAuthor')->willReturn($visitor);
        $message->method('getPermaUrl')->willReturn('/topic');
        $message->userid = 0;
        $message->name   = 'Tom & Visitor';
        $old             = $this->replace(KunenaMessageHelper::class, '_instances', [61 => $message]);

        try {
            $row = (object) ['id' => 1, 'type' => 'reply', 'sender_id' => 0, 'user_id' => 11, 'message_id' => 61, 'subject' => 'Hello', 'body' => '', 'created_time' => 1000, 'read_time' => 0];
            $this->assertSame('Tom & Visitor', (new ReflectionMethod(InboxHelper::class, 'toArray'))->invoke(null, $row, 11, false)['from']);
        } finally {
            $this->replace(KunenaMessageHelper::class, '_instances', $old);
        }
    }

    /**
     * A text longer than 10000 characters is refused: it was cut, and "The message has been sent" said nothing of it. A message
     * without a subject gets a message which names it.
     */
    public function testATooLongTextOrNoSubjectIsRefusedWithItsMessage(): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['username' => 1, 'userCanChooseName' => 0, 'displayNameField' => 0, 'readOnly' => 0, 'floodProtection' => 0]);
        // The recipient exists (and is not blocked in Joomla).
        (new ReflectionProperty(KunenaUser::class, '_exists'))->setValue(KunenaUserHelper::get(11), true);

        foreach ([['Subject', str_repeat('a', 10001), 'PLG_KUNENA_INBOX_ERROR_TOO_LONG'], ['', 'Text', 'PLG_KUNENA_INBOX_ERROR_NO_SUBJECT']] as [$subject, $body, $error]) {
            try {
                InboxHelper::send(10, 11, $subject, $body);
                $this->fail('The message was sent.');
            } catch (RuntimeException $e) {
                $this->assertSame($error, $e->getMessage());
            }
        }

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_inbox'));
        $this->assertStringContainsString('id="kinbox-body" rows="6" maxlength="10000"', (string) file_get_contents(\dirname(__DIR__, 5) . '/src/plugins/plg_kunena_inbox/tmpl/inbox.php'));
    }

    /**
     * In the read only mode of the forum no private message is sent (nobody can post in it, but a message still went out).
     */
    public function testNoMessageIsSentInReadOnlyMode(): void
    {
        $config = KunenaConfig::getInstance();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['username' => 1, 'userCanChooseName' => 0, 'displayNameField' => 0, 'readOnly' => 1]);

        try {
            InboxHelper::send(10, 11, 'Subject', 'Text');
            $this->fail('The message was sent.');
        } catch (RuntimeException $e) {
            $this->assertSame('PLG_KUNENA_INBOX_ERROR_READONLY', $e->getMessage());
        }

        $this->assertSame([], $this->fetchAll('SELECT id FROM #__kunena_inbox'));
    }

    /**
     * Set a static property of a class and give back the value it had.
     */
    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    /**
     * A message which the user deleted and the sender still has: opened by its number (the link of a live notice, a second tab) it marked
     * the whole inbox as read.
     */
    public function testADeletedMessageDoesNotMarkTheInboxAsRead(): void
    {
        foreach ([[1, 'message', 1], [2, 'message', 0], [3, 'reply', 0]] as [$id, $type, $deleted]) {
            $row = (object) ['id' => $id, 'user_id' => 10, 'sender_id' => 12, 'type' => $type, 'subject' => 'Hello', 'body' => '', 'read_time' => 0, 'deleted_recipient' => $deleted];
            $this->getDBDriver()->insertObject('#__kunena_inbox', $row);
        }

        try {
            InboxHelper::getThread(10, 1);
            $this->fail('A deleted message is not shown.');
        } catch (RuntimeException $e) {
            $this->assertSame('PLG_KUNENA_INBOX_ERROR', $e->getMessage());
        }

        $this->assertSame([['id' => 2], ['id' => 3]], $this->fetchAll('SELECT id FROM #__kunena_inbox WHERE read_time = 0 AND id > 1 ORDER BY id'));
    }

    /**
     * A message of a user whose account was deleted stays for the other one: it had no name ("To "), and offered to answer or block nobody.
     */
    public function testAMessageOfADeletedUserHasANameAndNobodyToAnswer(): void
    {
        (new ReflectionProperty(KunenaUser::class, '_exists'))->setValue(KunenaUserHelper::get(11), true);

        // For the language file of the forum, which has the name.
        \defined('KPATH_SITE') || \define('KPATH_SITE', \dirname(__DIR__, 5) . '/src/site');
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['username' => 1, 'userCanChooseName' => 0, 'displayNameField' => 0, 'fallbackEnglish' => 0]);

        $row   = (object) ['id' => 1, 'type' => 'message', 'sender_id' => 99, 'user_id' => 11, 'message_id' => 0, 'subject' => 'Hello', 'body' => 'Text', 'created_time' => 1000, 'read_time' => 0];
        $entry = (new ReflectionMethod(InboxHelper::class, 'toArray'))->invoke(null, $row, 11, false);

        $this->assertSame(['COM_KUNENA_USERNAME_ANONYMOUS', 0, 'Tom & Jerry', 11], [$entry['from'], $entry['from_id'], $entry['to'], $entry['to_id']]);
    }
}
