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

namespace Kunena\Tests\Integration\Libraries\Kunena\Install;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuFactoryInterface;
use Joomla\Event\Dispatcher;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Install\KunenaModelInstall;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tools > Restore Kunena Menu on a site with an own menu item "search" at the top level: the item "search" of the forum is below the forum
 * item, where the alias is free. It ended the tool half way, after the old menu was deleted.
 */
final class KunenaModelInstallMenuAliasTest extends LibraryTestCase
{
    protected array $settings = ['defaultPage' => 'recent'];

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__menu, #__menu_types, #__extensions')->execute();

        parent::tearDown();
    }

    public function testTheItemsOfTheForumMayHaveTheAliasOfAnItemOfTheSite(): void
    {
        $db = $this->getDBDriver();
        $db->setQuery('DROP TABLE IF EXISTS #__menu, #__menu_types, #__extensions')->execute();
        // Joomla asks whether the site has several languages.
        $db->setQuery('CREATE TABLE #__extensions (type varchar(20), folder varchar(100), element varchar(100), enabled tinyint)')->execute();
        $db->setQuery("CREATE TABLE #__menu_types (id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, asset_id int unsigned NOT NULL DEFAULT 0, menutype varchar(24) NOT NULL,
            title varchar(48) NOT NULL, description varchar(255) NOT NULL DEFAULT '', client_id int NOT NULL DEFAULT 0, ordering int NOT NULL DEFAULT 0)")->execute();
        $db->setQuery("CREATE TABLE #__menu (id int NOT NULL AUTO_INCREMENT PRIMARY KEY, menutype varchar(24) NOT NULL, title varchar(255) NOT NULL, alias varchar(400) NOT NULL,
            note varchar(255) NOT NULL DEFAULT '', path varchar(1024) NOT NULL DEFAULT '', link varchar(1024) NOT NULL DEFAULT '', type varchar(16) NOT NULL DEFAULT '', published tinyint NOT NULL DEFAULT 0,
            parent_id int unsigned NOT NULL DEFAULT 1, level int unsigned NOT NULL DEFAULT 0, component_id int unsigned NOT NULL DEFAULT 0, checked_out int unsigned, checked_out_time datetime,
            browserNav tinyint NOT NULL DEFAULT 0, access int unsigned NOT NULL DEFAULT 0, img varchar(255) NOT NULL DEFAULT '', template_style_id int unsigned NOT NULL DEFAULT 0, params text,
            lft int NOT NULL DEFAULT 0, rgt int NOT NULL DEFAULT 0, home tinyint NOT NULL DEFAULT 0, language char(7) NOT NULL DEFAULT '', client_id tinyint NOT NULL DEFAULT 0, publish_up datetime, publish_down datetime,
            UNIQUE KEY alias (client_id, parent_id, alias(100), language))")->execute();
        $db->setQuery("INSERT INTO #__menu_types (menutype, title) VALUES ('mainmenu', 'Main'), ('kunenamenu', 'Kunena')")->execute();
        $db->setQuery("INSERT INTO #__menu (id, menutype, title, alias, type, parent_id, level, lft, rgt, language) VALUES
            (1, '', 'Menu_Item_Root', 'root', '', 0, 0, 0, 3, '*'), (2, 'mainmenu', 'Search', 'search', 'component', 1, 1, 1, 2, '*')")->execute();

        // The English aliases: search, profile...
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(static fn ($key) => preg_match('/^COM_KUNENA_MENU_(\w+)_ALIAS$/', $key, $match) ? strtolower($match[1]) : $key);
        $language->method('transliterate')->willReturnArgument(0);
        $application = $this->createStub(AdministratorApplication::class);
        $application->method('getLanguage')->willReturn($language);
        // As in the other tests: the router keeps it.
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        Factory::$language    = $language;
        Factory::$application = $application;

        $this->replace(ComponentHelper::class, 'components', ['com_languages' => new ComponentRecord(['enabled' => 1, 'params' => new Registry()])]);

        $menus = $this->createStub(MenuFactoryInterface::class);
        $menus->method('createMenu')->willReturn($this->createStub(AbstractMenu::class));
        Factory::getContainer()->share(MenuFactoryInterface::class, static fn (): Stub => $menus);

        $install = (new ReflectionClass(KunenaModelInstall::class))->newInstanceWithoutConstructor();
        $forum   = ['name' => 'Forum', 'alias' => 'forum', 'link' => 'index.php?option=com_kunena&view=home', 'access' => 1, 'params' => []];

        try {
            (new ReflectionMethod($install, 'buildMenuForLanguage'))->invoke($install, $forum, 10, 'en-GB', '*', false);
        } catch (KunenaException $e) {
            $this->fail('An item is refused: ' . $e->getMessage());
        }

        $items = $this->fetchAll("SELECT id, alias, parent_id, link FROM #__menu WHERE menutype = 'kunenamenu' ORDER BY lft");

        $this->assertCount(10, $items);
        $this->assertSame([1, ...array_fill(0, 9, (int) $items[0]['id'])], array_map(intval(...), array_column($items, 'parent_id')));
        $this->assertStringContainsString('&defaultmenu=', $items[0]['link']);
        $this->assertSame('search', $items[9]['alias']);
    }
}
