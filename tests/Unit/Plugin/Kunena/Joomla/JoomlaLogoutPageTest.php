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

namespace Kunena\Tests\Unit\Plugin\Kunena\Joomla;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Kunena\Forum\Plugin\Kunena\Joomla\Helper\KunenaLoginJoomla;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The option "Page after logout" of the plugin Kunena - Joomla: the address of its menu item, or nothing (the user stays on the page).
 */
final class JoomlaLogoutPageTest extends UnitTestCase
{
    private mixed $application = null;

    private mixed $router = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_kunena_joomla/src/Helper/KunenaLoginJoomla.php';

        $menu = $this->createStub(AbstractMenu::class);
        $menu->method('getItem')->willReturnCallback(static fn ($id): ?MenuItem => $id === 101 ? new MenuItem(['id' => 101, 'language' => '*']) : null);
        $app = $this->createStub(CMSApplication::class);
        $app->method('getMenu')->willReturn($menu);
        $app->method('getName')->willReturn('site');
        $router = $this->createStub(Router::class);
        $router->method('build')->willReturnCallback(static fn ($url): Uri => new Uri($url));

        $property             = new ReflectionProperty(Route::class, '_router');
        $this->application    = Factory::$application;
        $this->router         = $property->getValue();
        Factory::$application = $app;
        $property->setValue(null, ['site' => $router]);
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            Factory::$application = $this->application;
            (new ReflectionProperty(Route::class, '_router'))->setValue(null, $this->router);
        }

        parent::tearDown();
    }

    public function testTheMenuItemOfTheOption(): void
    {
        $this->assertSame('index.php?Itemid=101', (new KunenaLoginJoomla(new Registry(['logout' => '101'])))->getLogoutReturnURL());
    }

    public function testNoPageWithoutAMenuItem(): void
    {
        // Not saved yet, nothing chosen, and a menu item which was deleted.
        foreach ([[], ['logout' => ''], ['logout' => '999']] as $params) {
            $this->assertSame('', (new KunenaLoginJoomla(new Registry($params)))->getLogoutReturnURL());
        }
    }
}
