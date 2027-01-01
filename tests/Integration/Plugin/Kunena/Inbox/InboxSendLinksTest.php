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
use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Helper\InboxHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

/**
 * A new member who may not post links (the option "Prevent new users from posting URLs and images", with its minimum of posts)
 * may not send them by private message either: the posts and the signature lose them, but the inbox sent them, and its page makes
 * every address a link, so a new account could send links to every member.
 */
final class InboxSendLinksTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    private ?KunenaConfig $config = null;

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

        // New members (fewer than 5 posts) may not post links; no flood protection.
        $this->config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($this->config, [
            'newUsersPreventPostUrlImages' => 1, 'minimalUserPostsAddUrlImage' => 5, 'floodProtection' => 0, 'readOnly' => 0,
        ]);

        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');

        $this->saved = [
            'container'   => Factory::$container,
            'language'    => Factory::$language,
            'application' => Factory::$application,
            'plugins'     => $this->replace(PluginHelper::class, 'plugins', []),
            'config'      => $this->replace(KunenaConfig::class, 'instance', $this->config),
            // Nobody of the test is a moderator or an administrator.
            'access'      => $this->replace(KunenaAccess::class, 'instance', $this->createStub(KunenaAccess::class)),
        ];

        Factory::$container   = $container;
        Factory::$language    = $language;
        Factory::$application = $application;

        // The member 10 (no post), and the member 11 who gets the messages.
        $this->saved['users'] = $this->replace(KunenaUserHelper::class, '_instances', [10 => $this->user(10, 0), 11 => $this->user(11, 50)]);

        foreach (explode(';', (string) file_get_contents($root . '/src/plugins/plg_kunena_inbox/sql/install.mysql.utf8.sql')) as $sql) {
            if (trim($sql) !== '') {
                $driver->setQuery($sql)->execute();
            }
        }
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
            $this->replace(KunenaAccess::class, 'instance', $this->saved['access']);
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

    private function user(int $id, int $posts): KunenaUser
    {
        $user = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();

        foreach (['userid' => $id, 'username' => 'member' . $id, 'name' => 'Member ' . $id, 'posts' => $posts, 'blocked' => 0, '_exists' => true, '_config' => $this->config] as $name => $value) {
            (new ReflectionProperty(KunenaUser::class, $name))->setValue($user, $value);
        }

        return $user;
    }

    public function testANewMemberCannotSendAnAddress(): void
    {
        try {
            InboxHelper::send(10, 11, 'Hello', 'Look at https://spam.example/offer');
            $this->fail('The address is refused.');
        } catch (RuntimeException $e) {
            $this->assertSame('PLG_KUNENA_INBOX_ERROR_LINKS', $e->getMessage());
        }

        $this->assertSame(0, (int) $this->getDBDriver()->setQuery('SELECT COUNT(*) FROM #__kunena_inbox')->loadResult());
    }

    public function testANewMemberSendsAText(): void
    {
        $this->assertGreaterThan(0, InboxHelper::send(10, 11, 'Hello', 'A message without an address'));
    }

    public function testAMemberWithEnoughPostsSendsAnAddress(): void
    {
        $this->assertGreaterThan(0, InboxHelper::send(11, 10, 'Hello', 'Look at https://www.kunena.org'));
    }

    /**
     * The form allows 10000 characters, a line break counted as one; the browser sends each line break as two (CRLF, as every form
     * does). A text of the length which the form allows, with line breaks, was refused as too long.
     */
    public function testALineBreakCountsAsOneCharacter(): void
    {
        $body = str_repeat(str_repeat('a', 99) . "\r\n", 100);

        $id = InboxHelper::send(10, 11, 'Hello', $body);

        $this->assertGreaterThan(0, $id);
    }

    /**
     * A moderator of one category is staff too: a member blocked him and refused his private messages (and his mentions), the check
     * asked only for a moderator of the whole forum. The ignore list asks for a moderator of any category.
     */
    public function testAModeratorOfOneCategoryIsNotBlocked(): void
    {
        $access = $this->createStub(KunenaAccess::class);
        $access->method('isModerator')->willReturn(false);
        $access->method('getModeratorStatus')->willReturnCallback(static fn ($user): array => (int) $user->userid === 11 ? [5 => 1] : []);
        $access->method('getAdminStatus')->willReturn([]);
        $this->replace(KunenaAccess::class, 'instance', $access);

        $refused = '';

        try {
            InboxHelper::block(10, 11);
        } catch (RuntimeException $e) {
            $refused = $e->getMessage();
        }

        $this->assertSame('PLG_KUNENA_INBOX_ERROR_BLOCK_STAFF', $refused, 'The moderator of a category is not blocked.');

        // A block of before he was a moderator is not applied.
        $this->getDBDriver()->setQuery('INSERT INTO #__kunena_inbox_blocks (user_id, blocked_id, created_time) VALUES (10, 11, 1)')->execute();
        $this->assertFalse(InboxHelper::isBlocked(10, 11));
    }
    /**
     * A user who was on the site before Kunena and did not log in since has no profile: he was offered as a recipient, and then "does not exist".
     */
    public function testAUserWithoutAProfileGetsAMessageAndCanBeBlocked(): void
    {
        $this->getDBDriver()->setQuery("INSERT INTO #__users (id, name, username, email, registerDate, params) VALUES (12, 'Old Member', 'old', 'old@example.com', '2020-01-01 00:00:00', '{}'), (13, 'Other', 'other', 'other@example.com', '2020-01-01 00:00:00', '{}')")->execute();

        $this->assertGreaterThan(0, InboxHelper::send(11, 12, 'Hello', 'A text'));
        InboxHelper::block(11, 13);
        $this->assertTrue(InboxHelper::isBlocked(11, 13));

        // Nobody of the site.
        $this->expectExceptionMessage('PLG_KUNENA_INBOX_ERROR_RECIPIENT');
        InboxHelper::send(11, 99999999, 'Hello', 'A text');
    }
}
