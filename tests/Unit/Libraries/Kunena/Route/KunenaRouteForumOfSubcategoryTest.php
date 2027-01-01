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

namespace Kunena\Tests\Unit\Libraries\Kunena\Route;

use Joomla\CMS\Factory;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\Uri\Uri;
use Joomla\DI\Container;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\LoadsRoute;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * "Categories of this forum" of a menu item Forum Home: these categories and their subcategories. The links of a subcategory did not
 * get the menu item of its forum.
 */
final class KunenaRouteForumOfSubcategoryTest extends UnitTestCase
{
    use LoadsRoute;

    private ?Container $savedContainer = null;

    private ?array $savedCategories = null;

    protected function setUp(): void
    {
        $this->requireJoomla();
        \defined('KUNENA_PROFILER') or \define('KUNENA_PROFILER', 0);
        $this->savedContainer  = EmptyDatabase::install();
        $this->savedCategories = KunenaCategoryHelper::$_instances;

        $this->loadRoute();

        // Section 1 > 3 > 4, section 2 > 5.
        KunenaCategoryHelper::$_instances = [];

        foreach ([1 => 0, 2 => 0, 3 => 1, 4 => 3, 5 => 2] as $id => $parent) {
            KunenaCategoryHelper::$_instances[$id] = $this->bare(KunenaCategory::class, ['id' => $id, 'parentid' => $parent]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->savedCategories !== null) {
            KunenaCategoryHelper::$_instances = $this->savedCategories;
        }

        Factory::$container = $this->savedContainer;
    }

    private function categoriesOf(int $itemId, mixed $catids): array
    {
        $item     = new MenuItem();
        $item->id = $itemId;
        $item->query = ['option' => 'com_kunena', 'view' => 'home'];
        $item->setParams(new Registry(['catids' => $catids]));

        return array_values(array_filter([1, 2, 3, 4, 5], fn (int $catid): bool => (bool) $this->invoke(KunenaRoute::class, 'checkHome', $item, $catid)));
    }

    public function testTheSubcategoriesAreOfTheForumToo(): void
    {
        $this->assertSame([1, 3, 4], $this->categoriesOf(7101, ['1']));
        $this->assertSame([2, 4, 5], $this->categoriesOf(7102, '2,4'));
    }

    public function testAForumWithoutAChoiceHasAllCategories(): void
    {
        $this->assertSame([1, 2, 3, 4, 5], $this->categoriesOf(7103, []));
        $this->assertSame([1, 2, 3, 4, 5], $this->categoriesOf(7104, ['0']));
    }

    /**
     * A link from a page outside of the forums, with a forum of the section 1 and one of its subcategory 3.
     */
    public function testTheForumOfTheCategoryItselfComesFirst(): void
    {
        $items = [];

        foreach ([7111 => ['1'], 7112 => ['3']] as $id => $catids) {
            $item     = new MenuItem();
            $item->id = $id;
            [$item->component, $item->language, $item->query] = ['com_kunena', '*', ['option' => 'com_kunena', 'view' => 'home']];
            $item->setParams(new Registry(['catids' => $catids]));
            $items[$id] = $item;
        }

        $menu = $this->createStub(AbstractMenu::class);
        $menu->method('authorise')->willReturn(true);
        $names = ['menus', 'menu', 'home', 'search'];
        $saved = array_map(static fn (string $name) => (new ReflectionProperty(KunenaRoute::class, $name))->getValue(), $names);

        try {
            foreach (array_combine($names, [$menu, $items, false, ['home' => [7111 => [7111 => 7111], 7112 => [7112 => 7112]]]]) as $name => $value) {
                (new ReflectionProperty(KunenaRoute::class, $name))->setValue(null, $value);
            }

            $found = [];

            foreach ([3, 4] as $catid) {
                $found[$catid] = $this->invoke(KunenaRoute::class, 'setItemID', new Uri('index.php?option=com_kunena&view=category&catid=' . $catid));
            }
        } finally {
            foreach (array_combine($names, $saved) as $name => $value) {
                (new ReflectionProperty(KunenaRoute::class, $name))->setValue(null, $value);
            }
        }

        $this->assertSame(7112, $found[3]);
        $this->assertContains($found[4], [7111, 7112]);
    }
}
