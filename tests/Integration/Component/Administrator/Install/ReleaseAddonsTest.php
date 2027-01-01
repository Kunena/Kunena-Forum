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

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Install\KunenaObsoleteFiles;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use Kunena\Tests\Unit\Support\Files;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The plugins for Community Builder, JomSocial, EasyBlog, EasySocial and UddeIM are no longer in the package. Joomla keeps the one of an
 * earlier Kunena as a part of the package, which nobody can uninstall: after an update it is an extension of its own.
 */
final class ReleaseAddonsTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    private object $app;

    private InstallerScriptInterface $script;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $this->saved = [Factory::$container, Factory::$application, Factory::$language];

        // A language without texts: Text::sprintf() gives back the key.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $this->app = new class ($language) extends AdministratorApplication {
            /** @var array<int,array{string,string}> */
            public array $messages = [];

            public function __construct(private readonly Language $texts)
            {
            }

            public function getLanguage()
            {
                return $this->texts;
            }

            public function enqueueMessage($msg, $type = self::MSG_INFO): void
            {
                $this->messages[] = [$msg, $type];
            }
        };

        $driver = $this->getDBDriver();
        $driver->setQuery('DROP TABLE IF EXISTS #__extensions')->execute();
        $driver->setQuery(
            'CREATE TABLE #__extensions (extension_id int NOT NULL PRIMARY KEY, package_id int NOT NULL DEFAULT 0, name varchar(100) NOT NULL,
            type varchar(20) NOT NULL, element varchar(100) NOT NULL, folder varchar(100) NOT NULL, enabled tinyint NOT NULL DEFAULT 0, manifest_cache text NULL)',
        )->execute();

        $container = new Container();
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(AdministratorApplication::class, $this->app);
        Factory::$container   = $container;
        Factory::$application = $this->app;
        Factory::$language    = $language;

        (require Files::path('src/script.php'))->register($container);
        $this->script = $container->get(InstallerScriptInterface::class);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            [Factory::$container, Factory::$application, Factory::$language] = $this->saved;
            $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__extensions')->execute();
        }

        parent::tearDown();
    }

    public function testThePluginOfTheOldPackageIsAnExtensionOfItsOwnAfterTheUpdate(): void
    {
        $this->extension(1, 'package', 'pkg_kunena');
        $this->extension(2, 'plugin', 'comprofiler', 1, 1);
        $this->extension(3, 'plugin', 'gravatar', 1, 1);
        // Installed on its own, and one of the package of somebody else.
        $this->extension(4, 'plugin', 'easyblog');
        $this->extension(5, 'plugin', 'easysocial', 9);
        // It stays too, but there is no new version of it: no notice.
        $this->extension(6, 'plugin', 'uddeim', 1, 1);

        // A component which every Joomla has, as the one of the plugin.
        new ReflectionProperty($this->script, 'addons')->setValue(
            $this->script,
            ['comprofiler' => 'com_content', 'uddeim' => 'com_content', 'easyblog' => 'com_content', 'easysocial' => 'com_content'],
        );
        new ReflectionProperty($this->script, 'installedVersion')->setValue($this->script, '7.1.3');
        new ReflectionMethod($this->script, 'releaseAddons')->invoke($this->script);

        $this->assertSame(
            ['1' => ['0', '0'], '2' => ['0', '1'], '3' => ['1', '1'], '4' => ['0', '0'], '5' => ['9', '0'], '6' => ['0', '1']],
            array_map(
                static fn (array $row): array => [(string) $row['package_id'], (string) $row['enabled']],
                array_column($this->fetchAll('SELECT * FROM #__extensions ORDER BY extension_id'), null, 'extension_id'),
            ),
        );
        $this->assertSame([['PKG_KUNENA_ADDON', 'notice']], $this->app->messages);
    }

    public function testAFirstInstallationHasNothingToDo(): void
    {
        $this->extension(1, 'package', 'pkg_kunena');

        new ReflectionMethod($this->script, 'releaseAddons')->invoke($this->script);

        $this->assertSame([], $this->app->messages);
    }

    /** A plugin which comes with the package is never taken out of it. */
    public function testTheAddonsAreNotInThePackage(): void
    {
        $addons = new ReflectionProperty($this->script, 'addons')->getValue($this->script);

        // The tool "Prune old files" goes by the same plugins and components.
        $this->assertSame(KunenaObsoleteFiles::ADDONS, $addons);

        foreach (array_keys($addons) as $element) {
            $this->assertStringNotContainsString('plg_kunena_' . $element, Files::read('src/pkg_kunena.xml'));
            $this->assertStringNotContainsString('plg_kunena_' . $element, Files::read('build.xml'));
            $this->assertDirectoryDoesNotExist(Files::path('src/plugins/plg_kunena_' . $element));
        }
    }

    private function extension(int $id, string $type, string $element, int $package = 0, int $enabled = 0): void
    {
        // Not with insertRow(): the table is of this test only.
        $row = (object) [
            'extension_id' => $id, 'package_id' => $package, 'name' => $element, 'type' => $type, 'element' => $element,
            'folder'       => $type === 'plugin' ? 'kunena' : '', 'enabled' => $enabled,
        ];
        $this->getDBDriver()->insertObject('#__extensions', $row);
    }

    /**
     * The plugins of Kunena 6 do not fit the library of Kunena 8: a fatal error of PHP on every page with an avatar.
     */
    public function testAPluginOfKunena6IsSwitchedOff(): void
    {
        $this->extension(1, 'package', 'pkg_kunena');
        $this->extension(2, 'plugin', 'comprofiler', 1, 1);
        $this->extension(3, 'plugin', 'uddeim', 1, 1);
        // Off already: nothing to tell. And one which stays in the package.
        $this->extension(4, 'plugin', 'community', 1);
        $this->extension(5, 'plugin', 'gravatar', 1, 1);

        new ReflectionProperty($this->script, 'addons')->setValue($this->script, ['comprofiler' => 'com_content', 'uddeim' => 'com_content', 'community' => 'com_content']);
        new ReflectionProperty($this->script, 'installedVersion')->setValue($this->script, '6.4.21');
        new ReflectionMethod($this->script, 'releaseAddons')->invoke($this->script);

        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 1], array_map(intval(...), array_column($this->fetchAll('SELECT extension_id, enabled FROM #__extensions'), 'enabled', 'extension_id')));
        $this->assertSame(
            [
                ['PLG_KUNENA_COMPROFILER: COM_PLUGINS_N_ITEMS_UNPUBLISHED_1', 'warning'], ['PKG_KUNENA_ADDON', 'notice'],
                ['PLG_KUNENA_UDDEIM: COM_PLUGINS_N_ITEMS_UNPUBLISHED_1', 'warning'], ['PKG_KUNENA_ADDON', 'notice'],
            ],
            $this->app->messages,
        );
    }

    /**
     * Those which were installed on their own too: EasyBlog and EasyProfile were no part of the package of Kunena 6.
     */
    public function testAPluginOfKunena6WhichWasInstalledOnItsOwnIsSwitchedOff(): void
    {
        $this->extension(1, 'package', 'pkg_kunena');
        $this->extension(2, 'plugin', 'easyblog', 0, 1);
        $this->extension(3, 'plugin', 'easyprofile', 0, 1);
        // One which nobody of us knows, and one which is off.
        $this->extension(4, 'plugin', 'mine', 0, 1);
        $this->extension(5, 'plugin', 'easysocial', 9);

        new ReflectionProperty($this->script, 'installedVersion')->setValue($this->script, '6.4.21');
        new ReflectionMethod($this->script, 'releaseAddons')->invoke($this->script);

        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 1, 5 => 0], array_map(intval(...), array_column($this->fetchAll('SELECT extension_id, enabled FROM #__extensions'), 'enabled', 'extension_id')));
        $this->assertSame(
            [['PLG_KUNENA_EASYBLOG: COM_PLUGINS_N_ITEMS_UNPUBLISHED_1', 'warning'], ['PLG_KUNENA_EASYPROFILE: COM_PLUGINS_N_ITEMS_UNPUBLISHED_1', 'warning']],
            $this->app->messages,
        );
    }
}
