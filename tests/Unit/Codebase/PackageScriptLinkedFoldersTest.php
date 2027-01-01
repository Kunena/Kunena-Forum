<?php

/**
 * Kunena Component
 *
 * @package        Kunena.UnitTest
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Codebase;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionMethod;
use SimpleXMLElement;

/**
 * On a development site the folders of Kunena are links to a Git repository: an installation overwrites the files of the repository, and
 * an uninstallation deletes them. The installer script looked at the version of the installed Kunena instead, and called a class by a name
 * which does not exist: it never refused. The folders of these tests are links (junctions on Windows) in a temporary folder.
 */
final class PackageScriptLinkedFoldersTest extends UnitTestCase
{
    private string $root = '';

    private mixed $savedContainer = null;

    private mixed $savedApplication = null;

    private mixed $savedLanguage = null;

    private object $app;

    private InstallerScriptInterface $script;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        $this->savedContainer   = Factory::$container;
        $this->savedApplication = Factory::$application;
        $this->savedLanguage    = Factory::$language;
        $this->root             = sys_get_temp_dir() . '/kunena-linked-' . bin2hex(random_bytes(4));

        foreach (['/site', '/repository/src/kunena', '/repository/.git', '/disk/kunena'] as $folder) {
            mkdir($this->root . $folder, 0777, true);
        }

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

        $container = new Container();
        $container->share(DatabaseInterface::class, new EmptyDatabase());
        $container->share(AdministratorApplication::class, $this->app);
        Factory::$container   = $container;
        Factory::$application = $this->app;
        Factory::$language    = $language;

        $provider = require Files::path('src/script.php');
        $provider->register($container);
        $this->script = $container->get(InstallerScriptInterface::class);
    }

    protected function tearDown(): void
    {
        // A link is removed as a link: rmdir() of a junction and unlink() of a symbolic link leave the folder behind it alone.
        foreach (['/site/kunena', '/site/plain', '/site', '/repository/src/kunena', '/repository/src', '/repository/.git', '/repository', '/disk/kunena', '/disk', ''] as $folder) {
            $path = $this->root . $folder;

            if (PHP_OS_FAMILY !== 'Windows' && is_link($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                rmdir($path);
            } elseif (is_file($path)) {
                unlink($path);
            }
        }

        Factory::$container   = $this->savedContainer;
        Factory::$application = $this->savedApplication;
        Factory::$language    = $this->savedLanguage;

        parent::tearDown();
    }

    public function testAnInstallationOverALinkToARepositoryIsRefused(): void
    {
        $folder = $this->link('/repository/src/kunena');

        foreach (['install', 'update', 'discover_install'] as $type) {
            $this->app->messages = [];

            $this->assertFalse($this->check($type, [$this->root . '/site', $folder]), $type);
            $this->assertSame([['PKG_KUNENA_CHECK_GIT', 'error']], $this->app->messages);
        }
    }

    public function testAWorktreeIsARepositoryToo(): void
    {
        rmdir($this->root . '/repository/.git');
        file_put_contents($this->root . '/repository/.git', 'gitdir: elsewhere');

        $this->assertFalse($this->check('update', [$this->link('/repository/src/kunena')]));
    }

    public function testTheUninstallationIsRefusedWithATextOfTheComponent(): void
    {
        $this->assertFalse($this->check('uninstall', [$this->link('/repository/src/kunena')]));
        $this->assertSame([['COM_KUNENA_INSTALL_UNINSTALL_GIT', 'error']], $this->app->messages);
        $this->assertArrayHasKey('COM_KUNENA_INSTALL_UNINSTALL_GIT', Files::language('src/admin/language/en-GB/com_kunena.install.ini'));
    }

    public function testOtherFoldersAreInstalledOver(): void
    {
        mkdir($this->root . '/site/plain');

        $this->assertTrue($this->check('update', [$this->root . '/site/plain', $this->root . '/site/missing']), 'a plain and a missing folder');
        $this->assertTrue($this->check('update', [$this->link('/disk/kunena')]), 'a link to a folder which is no repository');
        $this->assertTrue($this->check('update', [$this->root . '/repository/src/kunena']), 'a whole site which is itself in a repository');
        $this->assertSame([], $this->app->messages);
    }

    public function testEveryExtensionOfThePackageIsLookedAt(): void
    {
        $manifest = new SimpleXMLElement(Files::read('src/pkg_kunena.xml'));
        $method   = new ReflectionMethod($this->script, 'packageFolders');
        $folders  = $method->invoke($this->script, $manifest);

        $this->assertCount(4 + \count($manifest->xpath('files/file[@type="plugin"]')), $folders);
        $this->assertContains(JPATH_PLUGINS . '/system/kunena', $folders);
        $this->assertContains(JPATH_SITE . '/media/kunena', $folders);
        $this->assertCount(4, $method->invoke($this->script, null));
    }

    public function testTheFoldersAreCheckedBeforeAnythingElse(): void
    {
        $this->assertMatchesRegularExpression(
            '/function preflight\([^{]*\{\s*if \(!\$this->checkLinkedFolders\(\$type, \$this->packageFolders\(\$parent->manifest\)\)\) \{\s*return false;/',
            Files::read('src/script.php'),
        );
    }

    private function check(string $type, array $folders): bool
    {
        return (new ReflectionMethod($this->script, 'checkLinkedFolders'))->invoke($this->script, $type, $folders);
    }

    private function link(string $target): string
    {
        $link = $this->root . '/site/kunena';

        if (PHP_OS_FAMILY === 'Windows') {
            // A junction needs no rights of an administrator.
            exec('cmd /c mklink /J ' . escapeshellarg(str_replace('/', '\\', $link)) . ' ' . escapeshellarg(str_replace('/', '\\', $this->root . $target)));
        } else {
            symlink($this->root . $target, $link);
        }

        $this->assertDirectoryExists($link);

        return $link;
    }
}
