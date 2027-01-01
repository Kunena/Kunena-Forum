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

namespace Kunena\Tests\Unit\Libraries\Kunena\Module;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Module\KunenaModule;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionProperty;

/**
 * The head of the page when a module of Kunena is made for its own cache: the og: tags of the page became name="og:title", and the
 * social sites found no title and no image any more.
 */
final class KunenaModuleHeadTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
        $this->saved = [
            Factory::$application,
            Factory::$container,
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->getValue(),
            (new ReflectionProperty(PluginHelper::class, 'plugins'))->getValue(),
        ];
    }

    protected function tearDown(): void
    {
        [Factory::$application, Factory::$container, $config, $plugins] = $this->saved;
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);
        (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, $plugins);

        parent::tearDown();
    }

    public function testTheMetaTagsOfThePageKeepTheirAttribute(): void
    {
        $document = new HtmlDocument();
        $document->setMetaData('og:title', 'My topic', 'property');

        $session = $this->createStub(Session::class);
        $session->method('getToken')->willReturn('token');
        $session->method('get')->willReturn(new User());
        $language = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('en-GB');
        $app = $this->createStub(CMSApplication::class);
        $app->method('getDocument')->willReturn($document);
        $app->method('getSession')->willReturn($session);
        $app->method('getInput')->willReturn(new Input([]));
        $app->method('getLanguage')->willReturn($language);
        $app->method('getDispatcher')->willReturn(new Dispatcher());
        // The addresses of the forum read the menus of the site: not here.
        $app->method('isClient')->willReturnCallback(static fn ($name): bool => $name === 'administrator');
        Factory::$application = $app;

        // A cache which has no copy of the module yet.
        $cache = $this->createStub(OutputController::class);
        $cache->method('get')->willReturn(false);
        $cache->method('__call')->willReturnCallback(static fn ($name): ?bool => $name === 'getCaching' ? true : null);
        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($cache);
        $container = new Container(Factory::getContainer());
        $container->share(CacheControllerFactoryInterface::class, static fn (): Stub => $factory);
        $container->share('DatabaseDriver', static fn (): EmptyDatabase => new EmptyDatabase());
        Factory::$container = $container;
        (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, []);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class, ['config' => ['cache' => 1]]));

        $module = new class ((object) ['id' => 5], new Registry(['owncache' => 1, 'cache_time' => 180])) extends KunenaModule {
            protected function _display(): void
            {
            }

            public function renderModule(): void
            {
                $this->document->setMetaData('og:site_name', 'Forum', 'property');

                echo '<p>latest</p>';
            }
        };

        $this->expectOutputString('<p>latest</p>');
        $module->display();

        $this->assertSame(['My topic', ''], [$document->getMetaData('og:title', 'property'), $document->getMetaData('og:title')]);
        $this->assertSame('Forum', $document->getMetaData('og:site_name', 'property'), 'the tag of the module');
    }
}
