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

namespace Kunena\Tests\Unit\Component\Site\Service;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Site\Service\Router;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\LoadsRoute;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * A category named "Help" had the path /forum/help, which is the menu item Help of the forum menu: Joomla opened that page, and the
 * number of a topic of the category was read as the number of a category.
 */
final class RouterMenuAliasTest extends UnitTestCase
{
    use LoadsRoute;

    private ?Container $savedContainer = null;

    private array $saved = [];

    private ?AbstractMenu $menu = null;

    protected function setUp(): void
    {
        $this->requireJoomla();
        \defined('KUNENA_PROFILER') or \define('KUNENA_PROFILER', 0);

        $this->savedContainer = EmptyDatabase::install();
        $this->loadRoute();
        $config               = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->saved          = [Factory::$application, KunenaCategoryHelper::$_instances, $config->getValue()];
        $config->setValue(null, $this->bare(KunenaConfig::class, ['config' => ['regOnly' => 0]]));

        $items = [];

        // 7020 is the home page of the site: its address is empty.
        foreach ([[7020, 1, 'board', ['view' => 'home']], [7021, 7020, 'news', []], [7001, 1, 'forum', ['view' => 'home']], [7002, 7001, 'help', ['view' => 'misc']], [7003, 1, 'help', []], [7004, 7001, 'section', ['view' => 'category', 'catid' => 9]], [7005, 7004, 'help', []]] as [$id, $parent, $alias, $query]) {
            $item     = new MenuItem();
            $item->id = $id;
            [$item->parent_id, $item->alias, $item->query] = [$parent, $alias, $query];
            $item->home = $id === 7020 ? 1 : 0;
            $items[$id] = $item;
        }

        $menu = $this->createStub(AbstractMenu::class);
        $menu->method('getMenu')->willReturn($items);
        $menu->method('getItem')->willReturnCallback(static fn ($id): ?MenuItem => $items[(int) $id] ?? null);
        $this->menu  = $menu;
        $application = $this->createStub(CMSApplication::class);
        $application->method('getMenu')->willReturn($menu);
        Factory::$application = $application;

        foreach ([7010 => 'help', 7011 => 'news', 7012 => 'secret'] as $id => $alias) {
            $category = $this->createStub(KunenaCategory::class);
            $category->method('isAuthorised')->willReturn($id !== 7012);
            [$category->id, $category->alias]      = [$id, $alias];
            KunenaCategoryHelper::$_instances[$id] = $category;
        }
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            [Factory::$application, KunenaCategoryHelper::$_instances, $config] = $this->saved;
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);
        }

        Factory::$container = $this->savedContainer;
    }

    private function segments(int $catid, int $itemId): array
    {
        $router = new class () extends Router {
            public function __construct()
            {
            }

            protected function isEnabled(): bool
            {
                return true;
            }
        };
        // Joomla gives the router the menu of the site.
        $router->menu = $this->menu;
        $query        = ['option' => 'com_kunena', 'view' => 'category', 'catid' => $catid, 'Itemid' => $itemId];

        return $router->build($query);
    }

    public function testACategoryWithTheAliasOfAMenuItemOfTheForumHasItsIdInTheAddress(): void
    {
        $this->assertSame(['7010-help'], $this->segments(7010, 7001));
    }

    public function testTheOtherAddressesStay(): void
    {
        // "news" is a menu item too, but not below this forum; below the item of a category the first number is a topic.
        $this->assertSame(['news'], $this->segments(7011, 7001));
        $this->assertSame(['help'], $this->segments(7010, 7004));
    }

    /**
     * The forum is the home page of the site: the items of the top level have the same paths as its categories, its own children do not.
     */
    public function testBelowTheHomePageOfTheSite(): void
    {
        $this->assertSame(['7010-help'], $this->segments(7010, 7020));
        $this->assertSame(['news'], $this->segments(7011, 7020));
    }

    /**
     * A link which the administrator makes: its own menu has no items, and the address was the one of the menu item Help.
     */
    public function testALinkFromTheAdministratorIsTheSame(): void
    {
        $empty = $this->createStub(AbstractMenu::class);
        $empty->method('getMenu')->willReturn([]);
        $administrator = $this->createStub(CMSApplication::class);
        $administrator->method('getMenu')->willReturn($empty);
        Factory::$application = $administrator;

        // Other numbers than in the other tests: the router keeps what it read of a menu item.
        $item         = new MenuItem();
        $item->id     = 7031;
        [$item->parent_id, $item->alias, $item->query] = [1, 'forum', ['view' => 'home']];
        $item->home   = 0;
        $child        = new MenuItem();
        $child->id    = 7032;
        [$child->parent_id, $child->alias, $child->query] = [7031, 'news', []];
        $this->menu   = $this->createStub(AbstractMenu::class);
        $this->menu->method('getMenu')->willReturn([7031 => $item, 7032 => $child]);
        $this->menu->method('getItem')->willReturnCallback(static fn ($id): ?MenuItem => (int) $id === 7031 ? $item : null);

        $this->assertSame(['7011-news'], $this->segments(7011, 7031));
    }

    /**
     * A category which the visitor may not read has its id in the address. Below the menu item of another category that number is a topic.
     */
    public function testTheIdOfACategoryIsNoTopicBelowTheItemOfACategory(): void
    {
        $this->assertSame([7012], $this->segments(7012, 7001));
        $this->assertSame(['catid-7012'], $this->segments(7012, 7004));
    }
}
