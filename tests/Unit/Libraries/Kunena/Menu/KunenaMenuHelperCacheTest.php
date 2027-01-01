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

namespace Kunena\Tests\Unit\Libraries\Kunena\Menu;

use FilesystemIterator;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\User\User;
use Joomla\DI\Container;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Menu\KunenaMenuHelper;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\Stub;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The menu of the forum in the cache of Joomla.
 */
final class KunenaMenuHelperCacheTest extends UnitTestCase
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

    /**
     * The titles of the menu in a request: "Forum" is for all languages, the other item for the language of the page.
     */
    private function titles(string $language, string $title): array
    {
        $item = ['menutype' => 'kunenamenu', 'type' => 'separator', 'level' => 1, 'parent_id' => 1, 'link' => ''];
        $home = new MenuItem(['id' => 1, 'title' => 'Forum', 'tree' => [1], 'language' => '*'] + $item);
        $menu = $this->createStub(AbstractMenu::class);
        $menu->method('getItems')->willReturn([$home, new MenuItem(['id' => 2, 'title' => $title, 'tree' => [2], 'language' => $language] + $item)]);
        $menu->method('getActive')->willReturn($home);
        $identity = $this->createStub(User::class);
        $identity->method('getAuthorisedViewLevels')->willReturn([1]);
        $tag = $this->createStub(Language::class);
        $tag->method('getTag')->willReturn($language);

        $app = $this->createStub(CMSApplication::class);
        $app->method('get')->willReturnCallback(fn ($name, $default = null) => ['cache_handler' => 'file', 'cachetime' => 15, 'caching' => 1, 'secret' => 'test', 'cache_path' => $this->folder][$name] ?? $default);
        $app->method('getConfig')->willReturn(new Registry(['secret' => 'test']));
        $app->method('getMenu')->willReturn($menu);
        $app->method('getIdentity')->willReturn($identity);
        $app->method('getLanguage')->willReturn($tag);
        Factory::$application = $app;

        $cache   = new OutputController(['storage' => 'file', 'cachebase' => $this->folder, 'defaultgroup' => 'mod_menu', 'caching' => true, 'lifetime' => 15]);
        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($cache);
        $container = new Container();
        $container->share(CacheControllerFactoryInterface::class, static fn (): Stub => $factory);
        Factory::$container = $container;

        return array_column(@KunenaMenuHelper::getList(new Registry(['menutype' => 'kunenamenu'])), 'title');
    }

    public function testAFileWhichWasCutOffIsMadeAgain(): void
    {
        $this->assertSame(['Forum', 'Rules'], $this->titles('en-GB', 'Rules'));
        $this->assertSame(1, $this->cutFiles());
        $this->assertSame(['Forum', 'Rules'], $this->titles('en-GB', 'Rules'));
    }
    public function testAnotherLanguageHasItsOwnMenu(): void
    {
        $this->assertSame(['Forum', 'Rules'], $this->titles('en-GB', 'Rules'));
        $this->assertSame(['Forum', 'Regeln'], $this->titles('de-DE', 'Regeln'));
    }
}
