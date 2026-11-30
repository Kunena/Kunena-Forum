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

namespace Kunena\Tests\Unit\Plugin\Kunena;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Mysqli\MysqliQuery;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Plugin\Kunena\Community\Helper\KunenaProfileCommunity;
use Kunena\Forum\Plugin\Kunena\Comprofiler\Helper\KunenaProfileComprofiler;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;

/**
 * "Hide Super Users in user list" also leaves them out of the top profiles of the statistics with the profiles of Community
 * Builder and of JomSocial, as with the profiles of the forum (and in the other top lists): their queries had no such condition.
 */
class TopProfilesSuperUsersTest extends UnitTestCase
{
    private array $saved = [];

    /**
     * @var  string[]  The queries given to the database.
     */
    private array $queries = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        require_once Files::path('src/plugins/plg_kunena_comprofiler/src/Helper/KunenaProfileComprofiler.php');
        require_once Files::path('src/plugins/plg_kunena_community/src/Helper/KunenaProfileCommunity.php');

        $driver = $this->createStub(DatabaseDriver::class);
        $driver->method('quoteName')->willReturnCallback(static fn ($name, $as = null) => '`' . $name . '`' . ($as ? ' AS `' . $as . '`' : ''));
        $driver->method('quote')->willReturnCallback(static fn ($text) => "'" . $text . "'");
        $driver->method('createQuery')->willReturnCallback(static fn () => new MysqliQuery($driver));
        $driver->method('getQuery')->willReturnCallback(static fn () => new MysqliQuery($driver));
        $driver->method('setQuery')->willReturnCallback(function ($query) use ($driver) {
            $this->queries[] = (string) $query;

            return $driver;
        });
        // The Super Users of the site are the users 42 and 43.
        $driver->method('loadColumn')->willReturn([42, 43]);
        $driver->method('loadObjectList')->willReturn([]);

        $container = new Container();
        $container->share('DatabaseDriver', static fn () => $driver);
        $container->share(DatabaseInterface::class, static fn () => $driver);

        $this->saved = [
            'container' => Factory::$container,
            'database'  => Factory::$database,
            'config'    => (new ReflectionProperty(KunenaConfig::class, 'instance'))->getValue(),
        ];

        Factory::$container = $container;
        Factory::$database  = $driver;
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => ['superAdminUserlist' => 1]]));
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container = $this->saved['container'];
            Factory::$database  = $this->saved['database'];
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        }

        parent::tearDown();
    }

    public static function profiles(): array
    {
        return [
            'Community Builder' => [KunenaProfileComprofiler::class],
            'JomSocial'         => [KunenaProfileCommunity::class],
        ];
    }

    #[DataProvider('profiles')]
    public function testTheSuperUsersAreNotInTheTopProfiles(string $class): void
    {
        $profile = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $profile->getTopHits(5);

        $top = array_values(array_filter($this->queries, static fn ($query) => str_contains($query, 'DESC')));
        $this->assertCount(1, $top, 'The query of the top profiles.');
        $this->assertStringContainsString('u.id NOT IN (42,43)', $top[0]);
    }
}
