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

namespace Kunena\Tests\Unit\Libraries\Kunena\Config;

use FilesystemIterator;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionProperty;

/**
 * The file with the settings in the cache is cut off (a full disk): the settings are read from the database again.
 */
final class KunenaConfigBrokenCacheTest extends UnitTestCase
{
    private array $saved = [];

    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
        $this->saved  = [Factory::$application, Factory::$container];
        $this->folder = str_replace('\\', '/', sys_get_temp_dir()) . '/kunena-cache-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        [Factory::$application, Factory::$container] = $this->saved;
        Folder::delete($this->folder);

        parent::tearDown();
    }

    /**
     * What a full disk leaves of the files of the cache: Joomla writes the first part, and does not remove it.
     */
    private function cutFiles(): int
    {
        $files = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $text = (string) file_get_contents($file->getPathname());

            if (str_starts_with($text, '<?php die(')) {
                file_put_contents($file->getPathname(), substr($text, 0, -20));
                $files++;
            }
        }

        return $files;
    }

    public function testTheSettingsAreMadeAgain(): void
    {
        $app = $this->createStub(CMSApplication::class);
        $app->method('get')->willReturnCallback(fn ($name, $default = null) => ['cache_handler' => 'file', 'cachetime' => 15, 'caching' => 1, 'secret' => 'test', 'cache_path' => $this->folder][$name] ?? $default);
        $app->method('getConfig')->willReturn(new Registry(['secret' => 'test']));
        Factory::$application = $app;

        $components = new ReflectionProperty(ComponentHelper::class, 'components');
        $before     = (array) ($components->getValue() ?: []);
        $record     = new ComponentRecord(['option' => 'com_kunena', 'enabled' => 1]);
        $record->setParams(new Registry(['boardTitle' => 'Mine']));
        $components->setValue(null, ['com_kunena' => $record] + $before);
        $path = $this->folder . '/config.xml';
        file_put_contents($path, '<config><fieldset name="a"><field name="boardTitle" type="text" default="Forum"/></fieldset></config>');

        // Each request has its own controller.
        $settings = fn () => @self::invoke(KunenaConfig::class, 'getCachedConfig', $path, new CallbackController(
            ['storage' => 'file', 'cachebase' => $this->folder, 'defaultgroup' => 'com_kunena_configuration', 'caching' => true, 'lifetime' => 5259600],
        ));

        try {
            $this->assertSame(['boardTitle' => 'Mine'], $settings());
            $this->assertSame(1, $this->cutFiles());
            $this->assertSame(['boardTitle' => 'Mine'], $settings());
            // The next request finds a good one.
            $this->assertSame(['boardTitle' => 'Mine'], $settings());
        } finally {
            $components->setValue(null, $before);
        }
    }
}
