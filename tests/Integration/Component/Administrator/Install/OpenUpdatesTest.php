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

namespace Kunena\Tests\Integration\Component\Administrator\Install;

use Com_KunenaInstallerScript;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Kunena 6 ran the steps of the upgrade when its dashboard was opened, and kept the version before the update in the column
 * "state" until then. The installer reads those open updates, and closes them once their steps have run. The package refuses the
 * update when Kunena 6 has steps left which need its own code.
 */
final class OpenUpdatesTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private ?Container $savedContainer = null;

    private mixed $savedApplication = null;

    private ?Language $savedLanguage = null;

    private bool $containerChanged = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);

        $this->savedContainer   = Factory::$container;
        $this->savedApplication = Factory::$application;
        $this->savedLanguage    = Factory::$language;
        $this->containerChanged = true;
        Factory::$container     = $container;

        require_once Files::path('src/admin/script.php');
    }

    protected function tearDown(): void
    {
        if ($this->containerChanged) {
            Factory::$container   = $this->savedContainer;
            Factory::$application = $this->savedApplication;
            Factory::$language    = $this->savedLanguage;

            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__extensions')->execute();
        }

        parent::tearDown();
    }

    /**
     * The rows of kunena_version of a forum.
     *
     * @param   array<array{0:string,1:string}>  $updates  The version and the state of each row.
     */
    private function versions(array $updates): void
    {
        $rows = [];

        foreach ($updates as [$version, $state]) {
            $rows[] = ['version' => $version, 'versiondate' => '2026-01-01', 'installdate' => '2026-01-01', 'build' => $version, 'versionname' => 'Test', 'sampleData' => 1, 'state' => $state];
        }

        $this->insertRows('#__kunena_version', $rows);
    }

    private function read(): array
    {
        return new ReflectionMethod(Com_KunenaInstallerScript::class, 'readOpenUpdates')
            ->invoke(new ReflectionClass(Com_KunenaInstallerScript::class)->newInstanceWithoutConstructor());
    }

    public function testTheUpdatesWhichWereNeverFinishedAreRead(): void
    {
        $this->versions([['6.4.2', ''], ['6.4.5', '6.4.2'], ['6.4.19', '6.4.5'], ['7.0.11', '']]);

        $this->assertSame([['from' => '6.4.2', 'to' => '6.4.5'], ['from' => '6.4.5', 'to' => '6.4.19']], $this->read());
    }

    public function testAForumWhoseUpdatesWereFinishedHasNone(): void
    {
        $this->versions([['6.4.2', ''], ['6.4.19', ''], ['7.0.11', '0']]);

        $this->assertSame([], $this->read());
    }

    public function testTheUpdatesAreClosedOnceTheirStepsHaveRun(): void
    {
        $this->versions([['6.4.2', ''], ['6.4.19', '6.4.2']]);

        $script = new ReflectionClass(Com_KunenaInstallerScript::class)->newInstanceWithoutConstructor();
        new ReflectionProperty($script, 'openUpdates')->setValue($script, $this->read());
        new ReflectionMethod($script, 'closeOpenUpdates')->invoke($script);

        $this->assertSame([], $this->read());
        $this->assertSame([['version' => '6.4.2'], ['version' => '6.4.19']], $this->fetchAll('SELECT version FROM #__kunena_version ORDER BY id'));
    }

    /**
     * @return  array<string,array{0:array<array{0:string,1:string}>,1:bool,2:string}>
     */
    public static function packageUpdates(): array
    {
        return [
            'the steps of 6.4.3 are left'                 => [[['6.4.2', ''], ['6.4.19', '6.4.2']], false, 'Open the dashboard of Kunena'],
            'much older steps are left'                   => [[['6.3.9', ''], ['6.4.19', '6.3.9']], false, 'Open the dashboard of Kunena'],
            'they are left by the update before the last' => [[['6.4.5', '6.4.2'], ['6.4.19', '6.4.5']], false, 'Open the dashboard of Kunena'],
            'only plain queries are left'                 => [[['6.4.5', ''], ['6.4.19', '6.4.5']], true, ''],
            'the dashboard was opened'                    => [[['6.4.2', ''], ['6.4.19', '']], true, ''],
            'Kunena 7 is installed since'                 => [[['6.4.19', '6.4.2'], ['7.0.11', '']], true, ''],
            'the version is too old'                      => [[['6.4.2', '']], false, 'You cannot upgrade from Kunena 6.4.2 to this version: that is possible from version 6.4.5 or later.'],
        ];
    }

    /**
     * @param   array<array{0:string,1:string}>  $versions  The version and the state of each row.
     */
    #[DataProvider('packageUpdates')]
    public function testThePackageRefusesAnUpdateWhichKunenaSixMustFinishFirst(array $versions, bool $allowed, string $message): void
    {
        $this->versions($versions);

        $app = new class () extends AdministratorApplication {
            public string $messages = '';

            public function __construct()
            {
            }

            public function enqueueMessage($msg, $type = self::MSG_INFO): void
            {
                $this->messages .= $msg;
            }
        };

        // The script reads the installed version of the package when it is made. The table of Joomla is not in the schema of the tests.
        $driver = $this->getDBDriver();
        $driver->setQuery('CREATE TABLE IF NOT EXISTS #__extensions (type varchar(20) NOT NULL, element varchar(100) NOT NULL, manifest_cache text NOT NULL)')->execute();

        $container = new Container();
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(AdministratorApplication::class, static fn (): object => $app);
        Factory::$application = $app;

        // Joomla loads the texts of the script from the folder of the unpacked package, before the script runs.
        Factory::$language = new Language('en-GB');
        $this->assertTrue(Factory::$language->load('pkg_kunena.sys', Files::path('src')));

        $provider = require Files::path('src/script.php');
        $provider->register($container);
        $script = $container->get(InstallerScriptInterface::class);

        $this->assertSame($allowed, new ReflectionMethod($script, 'checkKunena')->invoke($script, '8.0.0'));

        if ($message === '') {
            $this->assertSame('', $app->messages);
        } else {
            $this->assertStringContainsString($message, $app->messages);
        }
    }
}
