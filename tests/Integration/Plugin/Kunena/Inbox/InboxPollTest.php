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
use Kunena\Forum\Libraries\Integration\KunenaProfile;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Extension\Inbox;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxToast;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The live notices of the inbox (task poll): a page asks for the unread entries after the newest one which it knows. It gets only
 * its own entries which are new, unread and not deleted, the oldest first; the newest id of the inbox starts the next question.
 */
final class InboxPollTest extends IntegrationTestCase implements DBTestInterface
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
        require_once $root . '/src/plugins/plg_kunena_inbox/src/Helper/InboxToast.php';
        require_once $root . '/src/plugins/plg_kunena_inbox/src/Extension/Inbox.php';

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['username' => 1, 'userCanChooseName' => 0, 'displayNameField' => 0]);
        $profile          = new KunenaProfile();
        $profile->enabled = false;

        // A command line application: no page of the site.
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');

        // The dates of the entries are shown in the time zone of the site.
        $application->method('get')->willReturnCallback(static fn ($name, $default = null) => $name === 'offset' ? 'UTC' : $default);

        $this->saved = [
            'container'   => Factory::$container,
            'language'    => Factory::$language,
            'application' => Factory::$application,
            'plugins'     => $this->replace(PluginHelper::class, 'plugins', []),
            'config'      => $this->replace(KunenaConfig::class, 'instance', $config),
            'profile'     => $this->replace(KunenaProfile::class, 'instance', $profile),
        ];

        Factory::$container   = $container;
        Factory::$language    = $language;
        Factory::$application = $application;

        $this->saved['users'] = $this->replace(KunenaUserHelper::class, '_instances', [10 => $this->user(10), 11 => $this->user(11), 12 => $this->user(12)]);

        foreach (explode(';', (string) file_get_contents($root . '/src/plugins/plg_kunena_inbox/sql/install.mysql.utf8.sql')) as $sql) {
            if (trim($sql) !== '') {
                $driver->setQuery($sql)->execute();
            }
        }

        // The inbox of the user 10: two old entries (one read), then from 11 a new unread one, a read one and a deleted one; one entry
        // of another user.
        $rows = [
            [1, 10, 11, 'Old', 1],
            [2, 10, 12, 'Old unread', 0],
            [3, 12, 11, 'For someone else', 0],
            [4, 10, 11, 'New', 0],
            [5, 10, 11, 'New but read', 1],
            [6, 10, 12, 'Newest', 0],
        ];

        foreach ($rows as [$id, $user, $sender, $subject, $read]) {
            $driver->setQuery('INSERT INTO #__kunena_inbox (id, user_id, sender_id, type, conversation_id, subject, body, created_time, read_time) VALUES ('
                . $id . ', ' . $user . ', ' . $sender . ', ' . $driver->quote('message') . ', 0, ' . $driver->quote($subject) . ', '
                . $driver->quote('Text of ' . $subject) . ', 1700000000, ' . $read . ')')->execute();
        }

        $driver->setQuery('INSERT INTO #__kunena_inbox (id, user_id, sender_id, type, subject, body, created_time, deleted_recipient) VALUES (7, 10, 11, '
            . $driver->quote('message') . ', ' . $driver->quote('Deleted') . ', ' . $driver->quote('') . ', 1700000000, 1)')->execute();
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            foreach (['#__kunena_inbox', '#__kunena_inbox_attachments', '#__kunena_inbox_blocks'] as $table) {
                $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS ' . $table)->execute();
            }

            Factory::$container   = $this->saved['container'];
            Factory::$language    = $this->saved['language'];
            Factory::$application = $this->saved['application'];
            $this->replace(PluginHelper::class, 'plugins', $this->saved['plugins']);
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(KunenaProfile::class, 'instance', $this->saved['profile']);
            $this->replace(KunenaUserHelper::class, '_instances', $this->saved['users']);
        }

        parent::tearDown();
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }

    private function user(int $id): KunenaUser
    {
        $user = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();

        foreach (['userid' => $id, 'username' => 'member' . $id, 'name' => 'Member ' . $id] as $name => $value) {
            (new ReflectionProperty(KunenaUser::class, $name))->setValue($user, $value);
        }

        return $user;
    }

    /**
     * A name which two members have is nobody's, but not when the other account is blocked: the field suggested the member, and the answer was
     * that he does not exist.
     */
    public function testABlockedAccountWithTheSameNameDoesNotHideTheMember(): void
    {
        foreach ([[70, 'Twin', 1], [71, 'Twin', 0], [72, 'Pair', 0], [73, 'Pair', 0]] as [$id, $name, $block]) {
            $this->insertRow('#__users', ['id' => $id, 'name' => $name . $id, 'username' => $name, 'email' => "u$id@example.org", 'block' => $block, 'params' => '{}']);
        }

        $inbox = (new ReflectionClass(Inbox::class))->newInstanceWithoutConstructor();
        $find  = new ReflectionMethod(Inbox::class, 'findByShownName');

        $this->assertSame(71, $find->invoke($inbox, 'Twin'));
        $this->assertSame(0, $find->invoke($inbox, 'Pair'));
    }

    public function testTheNewestEntryIsTheOneOfTheUserReadOrNotDeletedOrNot(): void
    {
        $this->assertSame(7, InboxHelper::latestId(10));
        $this->assertSame(3, InboxHelper::latestId(12));
        $this->assertSame(0, InboxHelper::latestId(11));
        $this->assertSame(0, InboxHelper::latestId(0));
    }

    public function testOnlyTheNewUnreadEntriesOfTheUserComeTheOldestFirst(): void
    {
        $items = InboxHelper::newSince(10, 2);

        $this->assertSame([4, 6], array_column($items, 'id'));
        $this->assertSame(['New', 'Newest'], array_column($items, 'subject'));
        $this->assertSame('member11', $items[0]['from']);
        $this->assertFalse($items[0]['read']);
    }

    public function testNothingIsNewAfterTheNewestEntry(): void
    {
        $this->assertSame([], InboxHelper::newSince(10, InboxHelper::latestId(10)));
    }

    public function testTheNumberOfEntriesIsLimited(): void
    {
        // The newest ones, the oldest of them first.
        $this->assertSame([6], array_column(InboxHelper::newSince(10, 0, 1), 'id'));
        $this->assertSame([4, 6], array_column(InboxHelper::newSince(10, 0, 2), 'id'));
    }

    public function testNoUserOrANegativeStartGivesNothing(): void
    {
        $this->assertSame([], InboxHelper::newSince(0, 0));
        $this->assertSame([], InboxHelper::newSince(10, -1));
    }

    public function testThePageOfTheCommandLineGetsNoLiveNotices(): void
    {
        $this->assertFalse(InboxToast::attach(10, new Registry(['toast' => 1])));
        $this->assertFalse(InboxToast::attach(10, new Registry(['toast' => 0])));
    }

    /**
     * The newest id is asked before the entries: an entry which arrived between the two questions was not in the answer, but the page went on
     * from its id, so its notice never came. (The task ends the request: its code is read.)
     */
    public function testTheNewestIdIsReadBeforeTheEntries(): void
    {
        $code = (string) file_get_contents(\dirname(__DIR__, 5) . '/src/plugins/plg_kunena_inbox/src/Extension/Inbox.php');
        $poll = substr($code, (int) strpos($code, "case 'poll':"), 2000);

        $this->assertLessThan(strpos($poll, 'InboxHelper::newSince('), strpos($poll, 'InboxHelper::latestId('));
    }
}
