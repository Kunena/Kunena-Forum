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

namespace Kunena\Tests\Integration\Libraries\Kunena\Menu;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Menu\KunenaMenuFix;
use Kunena\Tests\Integration\LibraryTestCase;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;

/**
 * Uninstalling Kunena deletes its menu items: an item of another extension below one of them (an article "Rules") was deleted with it.
 */
final class KunenaMenuFixDeleteTest extends LibraryTestCase
{
    public function testTheItemsOfOtherExtensionsStay(): void
    {
        // The class reads the menu when it is loaded.
        $container = EmptyDatabase::install();
        class_exists(KunenaMenuFix::class);
        Factory::$container = $container;

        $db = $this->getDBDriver();
        $db->setQuery('DROP TABLE IF EXISTS #__menu')->execute();
        $db->setQuery('CREATE TABLE #__menu (id int unsigned NOT NULL PRIMARY KEY, alias varchar(400) NOT NULL, parent_id int unsigned NOT NULL, level int unsigned NOT NULL,'
            . " lft int NOT NULL, rgt int NOT NULL, client_id tinyint NOT NULL DEFAULT 0, language char(7) NOT NULL DEFAULT '*', UNIQUE KEY one (client_id, parent_id, alias(100), language))")->execute();

        $items = KunenaMenuFix::$items;

        try {
            // Forum (its own item Recent, and the articles Rules and Contact), and another Contact beside it.
            $db->setQuery("INSERT INTO #__menu (id, alias, parent_id, level, lft, rgt) VALUES (1, 'root', 0, 0, 0, 11), (10, 'forum', 1, 1, 1, 8),"
                . " (11, 'recent', 10, 2, 2, 3), (12, 'rules', 10, 2, 4, 5), (13, 'contact', 10, 2, 6, 7), (14, 'contact', 1, 1, 9, 10)")->execute();
            KunenaMenuFix::$items = [10 => (object) ['id' => 10, 'home' => 0], 11 => (object) ['id' => 11, 'home' => 0], 14 => (object) ['id' => 14, 'home' => 1]];

            $application = $this->createStub(CMSApplicationInterface::class);
            $application->method('getIdentity')->willReturn((new ReflectionClass(User::class))->newInstanceWithoutConstructor());
            $application->method('getDispatcher')->willReturn(new Dispatcher());
            Factory::$application = $application;
            Factory::getContainer()->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));

            $this->assertTrue(KunenaMenuFix::delete(10));
            $this->assertTrue(KunenaMenuFix::delete(11));
            // The home page of the site: without one every page with a menu is an error.
            $this->assertFalse(KunenaMenuFix::delete(14));

            $rows = $db->setQuery('SELECT id, alias, parent_id, level FROM #__menu WHERE id > 1 ORDER BY id')->loadAssocList();
        } finally {
            KunenaMenuFix::$items = $items;
            $db->setQuery('DROP TABLE IF EXISTS #__menu')->execute();
        }

        $this->assertEquals([
            ['id' => 12, 'alias' => 'rules', 'parent_id' => 1, 'level' => 1],
            ['id' => 13, 'alias' => 'contact-13', 'parent_id' => 1, 'level' => 1],
            ['id' => 14, 'alias' => 'contact', 'parent_id' => 1, 'level' => 1],
        ], $rows);
    }
}
