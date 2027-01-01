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

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Menu\KunenaMenuFix;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;

/**
 * Tools > Menu manager: which menu items are of the forum, and which aliases point to one which is gone.
 */
final class KunenaMenuFixTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        // The class reads the menu when it is loaded.
        $container = EmptyDatabase::install();

        try {
            $this->saved = (new ReflectionClass(KunenaMenuFix::class))->getStaticProperties();
        } finally {
            Factory::$container = $container;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            KunenaMenuFix::${$name} = $value;
        }

        parent::tearDown();
    }

    private function menu(array $rows): void
    {
        $items = [];

        foreach ($rows as $id => $row) {
            $items[$id] = (object) ($row + ['id' => $id, 'type' => 'component', 'component' => 'com_kunena', 'parent_id' => 1, 'route' => 'item-' . $id, 'language' => '*', 'query' => []]);
        }

        foreach (['filtered', 'aliases', 'invalid', 'legacy', 'same'] as $name) {
            KunenaMenuFix::${$name} = [];
        }

        KunenaMenuFix::$items     = $items;
        KunenaMenuFix::$structure = null;
        KunenaMenuFix::$parent    = null;

        self::invoke(KunenaMenuFix::class, 'build');
    }

    public function testOnlyTheItemsOfTheForumAreListed(): void
    {
        $this->menu([
            10 => ['query' => ['view' => 'home']],
            11 => ['query' => ['view' => 'category'], 'parent_id' => 10, 'language' => 'nl-NL'],
            12 => ['component' => 'com_content', 'query' => ['view' => 'article']],
            13 => ['type' => 'url', 'component' => null],
            14 => ['type' => 'alias', 'component' => null, 'query' => ['Itemid' => 11]],
            15 => ['type' => 'alias', 'component' => null, 'query' => ['Itemid' => 12]],
            16 => ['type' => 'alias', 'component' => null, 'query' => ['Itemid' => 99]],
        ]);

        $this->assertSame([10, 11, 14], array_keys(KunenaMenuFix::getAll()));
        $this->assertSame([14], array_keys(KunenaMenuFix::getAliases()));
        $this->assertSame([16], array_keys(KunenaMenuFix::getInvalid()), 'the item of the alias is gone');
        $this->assertSame([11 => 11], KunenaMenuFix::$structure['nl-nl'][10]['category'], 'under the menu item Home of the forum');
        $this->assertSame([10 => 10], KunenaMenuFix::$structure['*'][10]['home']);
    }

    public function testAnItemWhichIsNotInTheMenuIsNotDeleted(): void
    {
        $this->menu([]);

        $this->assertFalse(KunenaMenuFix::delete(99));
    }
}
