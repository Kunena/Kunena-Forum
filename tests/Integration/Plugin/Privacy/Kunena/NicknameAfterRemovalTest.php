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

namespace Kunena\Tests\Integration\Plugin\Privacy\Kunena;

use Joomla\CMS\Cache\CacheController;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Event\Privacy\RemoveDataEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserName;
use Kunena\Forum\Plugin\Privacy\Kunena\Extension\Kunena;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/** The nickname (custom field of the display name) is still shown after the privacy tools removed the data of the member. */
/**
 * A forum which shows nicknames (a custom field): the posts of a removed member do not have it any more.
 */
final class NicknameAfterRemovalTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    private function replace(string $class, string $name, mixed $value): mixed
    {
        $property = new ReflectionProperty($class, $name);
        $before   = $property->getValue();
        $property->setValue(null, $value);

        return $before;
    }

    public function getSchemasToLoad(): array
    {
        return ['kunena', 'fields', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Helper/KunenaHelper', 'Extension/Kunena'] as $f) {
            require_once \dirname(__DIR__, 5) . "/src/plugins/plg_privacy_kunena/src/$f.php";
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['username' => KunenaUserName::DISPLAYNAME, 'displayNameField' => 7]);
        $this->saved = [Factory::$container, $this->replace(KunenaConfig::class, 'instance', $config),
            $this->replace(KunenaUserName::class, 'displayNameField', null), $this->replace(KunenaUserName::class, 'displayNames', [])];
        Factory::$container = $container;
        $this->insertRow('#__users', ['id' => 50, 'name' => 'Joe Real', 'username' => 'loginjoe', 'email' => 'joe@example.com', 'params' => '{}']);
        $this->insertRow('#__fields', ['id' => 7, 'context' => 'com_users.user', 'state' => 1]);
        $this->insertRow('#__fields_values', ['field_id' => 7, 'item_id' => '50', 'value' => 'Joey from Utrecht']);
    }

    protected function tearDown(): void
    {
        Factory::$container = $this->saved[0];
        $this->replace(KunenaConfig::class, 'instance', $this->saved[1]);
        $this->replace(KunenaUserName::class, 'displayNameField', $this->saved[2]);
        $this->replace(KunenaUserName::class, 'displayNames', $this->saved[3]);
        parent::tearDown();
    }

    public function testTheNicknameIsNotShownAfterTheRemoval(): void
    {
        // What the plugin Privacy - User Accounts of Joomla does with the account.
        $this->getDBDriver()->setQuery("UPDATE #__users SET name = 'User ID 50', username = 'f00d', email = 'x@email.invalid', block = 1 WHERE id = 50")->execute();
        $user     = new User();
        $user->id = 50;
        $event    = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($user);
        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        // The next page: a reader looks at a post of him.
        $this->replace(KunenaUserName::class, 'displayNames', []);
        $member = (new ReflectionClass(KunenaUser::class))->newInstanceWithoutConstructor();
        [$member->userid, $member->name, $member->username] = [50, 'User ID 50', 'f00d'];
        $this->assertSame('User ID 50', KunenaUserName::get($member));
        $this->assertSame([], $this->fetchAll("SELECT value FROM #__fields_values WHERE item_id = '50'"));
    }
    /**
     * The cache of Joomla keeps the social accounts (KunenaUserSocials): the data of Kunena in it goes with the removal.
     */
    public function testTheCacheOfTheForumIsCleared(): void
    {
        $cache = new class () extends CacheController {
            public array $cleaned = [];

            public function __construct()
            {
            }

            public function __call($name, $arguments)
            {
                if ($name === 'clean') {
                    $this->cleaned[] = $arguments[0] ?? '';
                }

                return true;
            }
        };
        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($cache);
        Factory::$container->share(CacheControllerFactoryInterface::class, static fn (): CacheControllerFactoryInterface => $factory);
        $user     = new User();
        $user->id = 50;
        $event    = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($user);
        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        $this->assertContains('com_kunena', $cache->cleaned);
    }
}
