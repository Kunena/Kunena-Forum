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

namespace Kunena\Tests\Unit\Libraries\Kunena\Layout;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Layout\KunenaPage;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\Support\LoadsRoute;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The breadcrumb below the menu item of a category: the page of a subcategory did not have its own name, and a topic had the category
 * of the menu item twice.
 */
final class KunenaPageBreadcrumbTest extends UnitTestCase
{
    use LoadsRoute;

    private ?Container $savedContainer = null;

    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();
        \defined('KUNENA_PROFILER') or \define('KUNENA_PROFILER', 0);
        $this->savedContainer = EmptyDatabase::install();
        $this->loadRoute();
        $this->saved = [KunenaCategoryHelper::$_instances, KunenaRoute::$active, KunenaRoute::$adminApp];

        // In the administrator the address stays as it is: this test is about the entries.
        KunenaRoute::$adminApp            = true;
        KunenaCategoryHelper::$_instances = [];

        foreach ([1 => 0, 2 => 1, 3 => 2] as $id => $parent) {
            KunenaCategoryHelper::$_instances[$id] = $this->bare(KunenaCategory::class, ['id' => $id, 'parentid' => $parent]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            [KunenaCategoryHelper::$_instances, KunenaRoute::$active, KunenaRoute::$adminApp] = $this->saved;
        }

        Factory::$container = $this->savedContainer;
    }

    /**
     * The entries of a page of the category 3 (1 > 2 > 3), with the topic 9 when it is the page of a topic.
     */
    private function entries(string $page, array $menuQuery): array
    {
        KunenaRoute::$active = (object) ['component' => 'com_kunena', 'query' => $menuQuery];
        $breadcrumb          = new class () {
            public array $names = [];

            public function addItem($name, $link): void
            {
                $this->names[] = $name;
            }
        };
        $layout = $this->bare(KunenaPage::class, ['_name' => $page, 'breadcrumb' => $breadcrumb]);

        foreach ([1, 2, 3] as $catid) {
            $layout->addBreadcrumb('Category ' . $catid, new Uri('index.php?option=com_kunena&view=category&catid=' . $catid));
        }

        if ($page === 'Topic/Default') {
            $layout->addBreadcrumb('Topic', new Uri('index.php?option=com_kunena&view=topic&catid=3&id=9'));
        }

        return $breadcrumb->names;
    }

    public function testBelowTheMenuItemOfACategory(): void
    {
        $item = ['view' => 'category', 'catid' => '2'];

        $this->assertSame(['Category 3'], $this->entries('Category/Default', $item));
        $this->assertSame(['Category 3', 'Topic'], $this->entries('Topic/Default', $item));
    }

    public function testThePageOfTheMenuItemAddsNothing(): void
    {
        $this->assertSame([], $this->entries('Category/Default', ['view' => 'category', 'catid' => '3']));
    }

    public function testBelowAnotherMenuItemThePathIsWhole(): void
    {
        $this->assertSame(['Category 1', 'Category 2', 'Category 3'], $this->entries('Category/Default', ['view' => 'home']));
        $this->assertSame(['Category 1', 'Category 2', 'Category 3', 'Topic'], $this->entries('Topic/Default', ['view' => 'category', 'layout' => 'list', 'catid' => '0']));
    }

    /**
     * The form of a category has its own entry below the menu item of that category: with the address of the category it was left out.
     */
    public function testTheFormOfTheCategoryKeepsItsEntry(): void
    {
        $source = Files::read('src/site/template/aurelia/pages/category/manage/default.php');
        $this->assertSame(1, preg_match("/Text::_\\('COM_KUNENA_EDIT'\\),\\s*'([^']+)'/", $source, $match));

        KunenaRoute::$active = (object) ['component' => 'com_kunena', 'query' => ['view' => 'category', 'catid' => '3']];
        $breadcrumb          = new class () {
            public array $names = [];

            public function addItem($name, $link): void
            {
                $this->names[] = $name;
            }
        };
        $this->bare(KunenaPage::class, ['_name' => 'Category/Manage', 'breadcrumb' => $breadcrumb])->addBreadcrumb('Edit', new Uri($match[1] . '3'));

        $this->assertSame(['Edit'], $breadcrumb->names);
    }
}
