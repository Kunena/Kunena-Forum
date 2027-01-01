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

namespace Kunena\Tests\Integration\Component\Administrator;

use Com_KunenaInstallerScript;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\DI\Container;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * An update which stopped during the steps of the database: the version in the manifest is the new one, the last row of Kunena the old one.
 */
final class InstallerUnfinishedUpdateTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private ?Container $saved = null;

    private ?DatabaseDriver $savedDatabase = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        require_once Files::path('src/admin/script.php');

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);

        // The table of the extensions of Joomla is not in the schema of the tests: it is there for this test only.
        $driver->setQuery('DROP TABLE IF EXISTS #__extensions')->execute();
        $driver->setQuery('CREATE TABLE #__extensions (name varchar(100) NOT NULL, params text NOT NULL, manifest_cache text NOT NULL)')->execute();

        $this->saved        = Factory::$container;
        Factory::$container = $container;

        // The install script of Joomla asks the factory for its database.
        $this->savedDatabase = Factory::$database;
        Factory::$database   = $driver;
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__extensions')->execute();
            Factory::$container = $this->saved;
            Factory::$database  = $this->savedDatabase;
        }

        parent::tearDown();
    }

    private function script(string $manifest, string $recorded, array $params = []): Com_KunenaInstallerScript
    {
        $this->insertRow('#__kunena_version', ['version' => $recorded, 'state' => '']);
        $db = $this->getDBDriver();
        $db->setQuery('INSERT INTO #__extensions (name, params, manifest_cache) VALUES (' . implode(', ', $db->quote([
            'com_kunena', json_encode((object) $params), json_encode(['name' => 'com_kunena', 'version' => $manifest]),
        ])) . ')')->execute();
        $script = (new ReflectionClass(Com_KunenaInstallerScript::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($script, 'installedVersion'))->setValue($script, (new ReflectionMethod($script, 'readInstalledVersion'))->invoke($script));

        return $script;
    }

    #[TestWith(['8.0.0', '7.1.3', '7.1.3'])]
    #[TestWith(['8.0.0', '6.4.21', '6.4.21'])]
    #[TestWith(['8.0.0', '8.0.0', '8.0.0'])]
    #[TestWith(['8.0.0-RC2-DEV', '8.0.0-RC2-DEV', '8.0.0-RC2-DEV'])]
    #[TestWith(['7.1.3', '6.4.21', '7.1.3'])]
    #[TestWith(['8.0.0', '@kunenaversion@', '8.0.0'])]
    public function testTheStepsOfAnUpdateWhichStoppedRunAgain(string $manifest, string $recorded, string $from): void
    {
        $script = $this->script($manifest, $recorded);

        $this->assertSame($from, (new ReflectionProperty($script, 'installedVersion'))->getValue($script));
    }

    #[TestWith(['8.0.0', '6.4.21', ['boardTitle' => 'Mine'], false])]
    #[TestWith(['8.0.0', '6.4.21', [], true])]
    #[TestWith(['6.4.21', '6.4.21', ['boardTitle' => 'Mine'], true])]
    #[TestWith(['7.1.3', '7.1.3', ['boardTitle' => 'Mine'], false])]
    public function testTheConfigurationIsConvertedOnce(string $manifest, string $recorded, array $params, bool $converts): void
    {
        $script = $this->script($manifest, $recorded, $params);

        $this->assertSame($converts, (new ReflectionMethod($script, 'convertsConfiguration'))->invoke($script));
    }
}
