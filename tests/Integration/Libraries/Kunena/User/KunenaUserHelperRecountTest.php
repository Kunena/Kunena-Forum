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

namespace Kunena\Tests\Integration\Libraries\Kunena\User;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

/**
 * The posts of the users counted again from their topics (#__kunena_user_topics): of all the users, or of the users given only. A
 * topic counted again (KunenaTopic::update() after a post of a guest, a move of several posts...) counted the posts of every user of
 * the forum again; it counts those of its own users now.
 */
final class KunenaUserHelperRecountTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    /**
     * The objects of Joomla which the test replaces, put back after the test.
     */
    private array $saved = [];

    /**
     * The tables of Kunena, and the users of Joomla (the recount makes a profile only for them).
     */
    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The helper needs the framework of Joomla.
        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        // The helper reads the database of the container of Joomla: that is the database of the tests here. When the query
        // fails, the helper gives the error to the application, an administrator one, which throws it: the test fails with the
        // error of the database. Loading the helper makes the current user, a guest here: his table needs the dispatcher, and
        // he reads the configuration and the avatars, a bare configuration and the avatars of Kunena itself (no plugin).
        $driver     = $this->getDBDriver();
        $dispatcher = new Dispatcher();
        $container  = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'administrator');
        $application->method('enqueueMessage')->willReturnCallback(static function ($message): never {
            throw new RuntimeException($message);
        });

        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();

        $this->saved = [
            'container'   => Factory::$container,
            'application' => Factory::$application,
            'config'      => $this->replace(KunenaConfig::class, 'instance', $config),
            'avatars'     => $this->replace(KunenaAvatar::class, 'instance', new KunenaAvatar()),
        ];

        Factory::$container   = $container;
        Factory::$application = $application;

        $this->insertRows('#__kunena_users', [
            ['userid' => 101, 'posts' => 0],
            ['userid' => 102, 'posts' => 0],
            ['userid' => 103, 'posts' => 9],
        ]);

        foreach ([101, 102, 103, 104] as $id) {
            $this->insertRow('#__users', ['id' => $id, 'name' => "User $id", 'username' => "user$id", 'email' => "user$id@example.test", 'params' => '{}']);
        }

        // 101 has posts in two topics, 102 in one, 103 none any more.
        $this->insertRows('#__kunena_user_topics', [
            ['user_id' => 101, 'topic_id' => 1, 'category_id' => 2, 'posts' => 2],
            ['user_id' => 101, 'topic_id' => 2, 'category_id' => 2, 'posts' => 3],
            ['user_id' => 102, 'topic_id' => 1, 'category_id' => 2, 'posts' => 4],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            $this->replace(KunenaConfig::class, 'instance', $this->saved['config']);
            $this->replace(KunenaAvatar::class, 'instance', $this->saved['avatars']);
        }

        parent::tearDown();
    }

    /**
     * The posts of the users: user => posts.
     */
    private function posts(): array
    {
        $posts = [];

        foreach ($this->fetchAll('SELECT userid, posts FROM #__kunena_users ORDER BY userid') as $row) {
            $posts[(int) $row['userid']] = (int) $row['posts'];
        }

        return $posts;
    }

    public function testTheRecountOfAllTheUsers(): void
    {
        KunenaUserHelper::recount();

        $this->assertSame([101 => 5, 102 => 4, 103 => 0], $this->posts());
    }

    public function testTheRecountOfSomeUsersLeavesTheOthers(): void
    {
        KunenaUserHelper::recount([101, 103]);

        $this->assertSame([101 => 5, 102 => 0, 103 => 0], $this->posts());
    }

    public function testNoIdIsNoUser(): void
    {
        // Ids which are no ids (0, text) are left out: with nothing left, all the users are counted.
        KunenaUserHelper::recount([0, 'x']);

        $this->assertSame([101 => 5, 102 => 4, 103 => 0], $this->posts());
    }

    /**
     * A user which the request has loaded gets the counted number: a later save of him (the clean-up of a user empties his
     * profile and bans him after his posts were deleted for good) wrote the old number back.
     */
    public function testALoadedUserGetsTheCountedPosts(): void
    {
        $user         = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();
        $user->userid = 101;
        $user->posts  = 9;
        $other        = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();
        $other->userid = 102;
        $other->posts  = 7;
        $saved        = $this->replace(KunenaUserHelper::class, '_instances', [101 => $user, 102 => $other]);

        try {
            KunenaUserHelper::recount([101]);
        } finally {
            $this->replace(KunenaUserHelper::class, '_instances', $saved);
        }

        // The other user is not counted: he keeps his number.
        $this->assertSame(5, $user->posts);
        $this->assertSame(7, $other->posts);
    }

    /**
     * The recount makes the profile of a user who has none: with the choice of the configuration for the birthdate. A profile keeps
     * its own.
     */
    public function testAProfileMadeByTheRecountHasTheBirthdateChoiceOfTheConfiguration(): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['defaultDisplayAgeBirthdate' => '3']);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 104, 'topic_id' => 1, 'category_id' => 2, 'posts' => 1]);

        KunenaUserHelper::recount();

        $this->assertSame([101 => 5, 102 => 4, 103 => 0, 104 => 1], $this->posts());
        $this->assertEquals(
            [101 => 1, 102 => 1, 103 => 1, 104 => 3],
            array_column($this->fetchAll('SELECT userid, displayAgeBirthdate FROM #__kunena_users'), 'displayAgeBirthdate', 'userid'),
        );
    }

    /**
     * Put a value in a static property of a class, and give back the value it had.
     */
    /**
     * A deleted user keeps his posts and so his rows of the topics until they are recounted: the recount of the users made
     * his profile again.
     */
    public function testTheRecountMakesNoProfileForADeletedUser(): void
    {
        $this->insertRow('#__kunena_user_topics', ['user_id' => 105, 'topic_id' => 1, 'category_id' => 2, 'posts' => 1]);

        KunenaUserHelper::recount();

        $this->assertSame([101 => 5, 102 => 4, 103 => 0], $this->posts());
    }

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $old      = $property->getValue();
        $property->setValue(null, $value);

        return $old;
    }
}
