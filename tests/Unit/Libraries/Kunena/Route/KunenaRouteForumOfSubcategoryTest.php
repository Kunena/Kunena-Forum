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

namespace Kunena\Tests\Unit\Libraries\Kunena\Route;

use Joomla\CMS\Factory;
use Joomla\CMS\Menu\MenuItem;
use Joomla\DI\Container;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\LoadsRoute;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * "Categories of this forum" of a menu item Forum Home: these categories and their subcategories. The links of a subcategory did not
 * get the menu item of its forum.
 */
class KunenaRouteForumOfSubcategoryTest extends UnitTestCase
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
}
