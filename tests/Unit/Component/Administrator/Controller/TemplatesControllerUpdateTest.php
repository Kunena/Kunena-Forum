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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use FilesystemIterator;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\DI\Container;
use Kunena\Forum\Administrator\Controller\TemplatesController;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use ZipArchive;

/**
 * The update of an installed template with a package which has no folder "assets" (any more): the images, custom.scss and custom.css
 * of the site go into the new files. Without their folder the images were lost without a word (the move failed, and the old template
 * was deleted), and custom.scss or custom.css stopped the update on an error page.
 */
final class TemplatesControllerUpdateTest extends UnitTestCase
{
    /**
     * The files of the site in the installed template.
     */
    private const array KEPT = [
        'config/params.ini'       => 'setting="mine"',
        'assets/images/logo.txt'  => 'logo',
        'assets/scss/custom.scss' => '$mine: red;',
        'assets/css/custom.css'   => '.mine {}',
    ];

    private string $folder = '';

    protected function tearDown(): void
    {
        if ($this->folder !== '' && is_dir($this->folder)) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }

            rmdir($this->folder);
        }

        parent::tearDown();
    }

    // A process of its own: the folder of the templates is a constant.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheFilesOfTheSiteAreKeptWhenThePackageHasNoFolderForThem(): void
    {
        $this->update();
        $this->assertUpdated();
    }

    /**
     * The package comes with an image which the site does not have, and with another logo: the site keeps its logo and gets the new image.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testANewImageOfThePackageComesBesideThoseOfTheSite(): void
    {
        $this->update(['assets/images/logo.txt' => 'logo of the package', 'assets/images/new.txt' => 'new image']);
        $this->assertUpdated();
        $this->assertStringEqualsFile(KPATH_SITE . '/template/mytemplate/assets/images/new.txt', 'new image');
    }

    /**
     * With the temporary files on another disk PHP moves no folder: the installed template was deleted, and the new one did not come.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testATemplateIsUpdatedFromAnotherDisk(): void
    {
        eval('namespace Joomla\Filesystem; function rename($from, $to) { return (!is_dir($from) || str_contains(strtr($from, "\\\\", "/"), "/tmp/kinstall-") '
            . '=== str_contains(strtr($to, "\\\\", "/"), "/tmp/kinstall-")) && \rename($from, $to); }');

        $this->update();
        $this->assertUpdated();
    }

    /**
     * A new template which cannot be written (a full disk) leaves the installed one as it was.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheInstalledTemplateStaysWhenTheNewOneCannotBeWritten(): void
    {
        eval('namespace Joomla\Filesystem; function copy($from, $to) { return basename($from) !== "new.php" && \copy($from, $to); }');

        $this->update();

        $installed = KPATH_SITE . '/template/mytemplate';
        $this->assertFileDoesNotExist("$installed/new.php");

        foreach (self::KEPT + ['old.php' => 'old'] as $name => $content) {
            $this->assertStringEqualsFile("$installed/$name", $content);
        }

        $this->assertSame([$installed], glob(KPATH_SITE . '/template/*'));
    }

    /**
     * Update an installed template, which has files of the site, with a new version.
     *
     * @param   string[]  $files  More files of the new version: name => content.
     */
    private function update(array $files = []): void
    {
        if (!\defined('JVERSION') || !class_exists(ZipArchive::class)) {
            $this->markTestSkipped('The framework of Joomla and the extension zip are needed.');
        }

        $this->assertFalse(\defined('KPATH_SITE'), 'The test may only write in its own folder.');

        $this->folder = str_replace('\\', '/', sys_get_temp_dir()) . '/kunena-template-' . bin2hex(random_bytes(6));
        \define('KPATH_SITE', $this->folder . '/site');

        // The installed template, with files of the site.
        $installed = KPATH_SITE . '/template/mytemplate';

        foreach (self::KEPT + ['old.php' => 'old'] as $name => $content) {
            is_dir(\dirname("$installed/$name")) || mkdir(\dirname("$installed/$name"), 0777, true);
            file_put_contents("$installed/$name", $content);
        }

        // The new version: only its description and a file.
        mkdir($this->folder . '/tmp');
        $package = $this->folder . '/tmp/package.zip';
        $zip     = new ZipArchive();
        $zip->open($package, ZipArchive::CREATE);
        $zip->addFromString(
            'mytemplate/config/template.xml',
            '<?xml version="1.0"?><kinstall type="kunena-template" version="8.0"><name>mytemplate</name><creationDate>2026</creationDate>'
            . '<author>A</author><version>2.0</version><targetversion version="." /></kinstall>',
        );
        $zip->addFromString('mytemplate/new.php', 'new');

        foreach ($files as $name => $content) {
            $zip->addFromString("mytemplate/$name", $content);
        }

        $zip->close();
        (new ReflectionProperty(KunenaPath::class, 'tmpdir'))->setValue(null, $this->folder . '/tmp');
        (new ReflectionProperty(KunenaForum::class, 'version'))->setValue(null, '8.0.0');

        // The update ends with the caches of the whole site: the test stops there.
        $done      = new RuntimeException('The files are done');
        $container = new Container();
        $container->share(CacheControllerFactoryInterface::class, static fn (): never => throw $done);
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $app = $this->createStub(CMSApplication::class);
        $app->method('getLanguage')->willReturn($language);
        Factory::$container   = $container;
        Factory::$application = $app;
        Factory::$language    = $language;

        $controller = (new ReflectionClass(TemplatesController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($controller, 'app'))->setValue($controller, $app);

        try {
            (new ReflectionMethod($controller, 'installPackage'))->invoke($controller, $package, 'package.zip');
            $this->fail('The caches were not reached.');
        } catch (RuntimeException $e) {
            $this->assertSame($done->getMessage(), $e->getMessage());
        }
    }

    private function assertUpdated(): void
    {
        $installed = KPATH_SITE . '/template/mytemplate';

        $this->assertSame([$installed], glob(KPATH_SITE . '/template/*'), 'Nothing is left beside it.');
        $this->assertFileExists("$installed/new.php");
        $this->assertFileDoesNotExist("$installed/old.php");

        foreach (self::KEPT as $name => $content) {
            $this->assertFileExists("$installed/$name");
            $this->assertStringEqualsFile("$installed/$name", $content);
        }
    }
}
