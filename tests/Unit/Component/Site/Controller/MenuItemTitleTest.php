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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Forum\Site\Controller\Announcement\Item\AnnouncementItemDisplay;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The "Browser Page Title" of a menu item is the title of the page of that item: the title of the item Forum was the title of every
 * category, profile and announcement.
 */
final class MenuItemTitleTest extends UnitTestCase
{
    /**
     * @param   array<string, string>  $menuQuery
     */
    private function titleOfTheAnnouncement(array $menuQuery): string
    {
        $this->requireJoomla();
        $item        = new MenuItem();
        $item->query = ['option' => 'com_kunena'] + $menuQuery;
        $item->setParams(new Registry(['page_title' => 'Our forum']));

        $menu = $this->createStub(AbstractMenu::class);
        $menu->method('getActive')->willReturn($item);
        $application = $this->createStub(CMSApplication::class);
        $application->method('getMenu')->willReturn($menu);

        $display = new class () extends AnnouncementItemDisplay {
            public string $title = '';

            public function __construct()
            {
            }

            protected function setTitle($title, $replace = false): void
            {
                $this->title = $title;
            }

            protected function setDescription(string $description): void
            {
            }

            protected function setRobots(): void
            {
            }

            public function prepareTitle(): string
            {
                $this->prepareDocument();

                return $this->title;
            }
        };
        (new ReflectionProperty($display, 'app'))->setValue($display, $application);
        $display->announcement = $this->bare(KunenaAnnouncement::class, ['id' => 5, 'title' => 'Maintenance on Sunday']);

        $language = Factory::$language;
        $texts    = $this->createStub(Language::class);
        $texts->method('_')->willReturnArgument(0);
        Factory::$language = $texts;

        try {
            return $display->prepareTitle();
        } finally {
            Factory::$language = $language;
        }
    }

    public function testAnAnnouncementHasItsOwnTitle(): void
    {
        $this->assertSame('Maintenance on Sunday', $this->titleOfTheAnnouncement(['view' => 'home']));
        $this->assertSame('Maintenance on Sunday', $this->titleOfTheAnnouncement(['view' => 'announcement', 'layout' => 'listing']));
        $this->assertSame('Maintenance on Sunday', $this->titleOfTheAnnouncement(['view' => 'announcement', 'layout' => 'default', 'id' => '6']));
    }

    public function testTheItemOfTheAnnouncementGivesTheTitle(): void
    {
        $this->assertSame('Our forum', $this->titleOfTheAnnouncement(['view' => 'announcement', 'layout' => 'default', 'id' => '5']));
    }

    public static function pages(): array
    {
        return [
            ['Category/Topics/CategoryTopicsDisplay'], ['User/Item/UserItemDisplay'], ['User/Listing/UserListingDisplay'],
            ['Announcement/Listing/AnnouncementListingDisplay'],
            ['Statistics/General/StatisticsGeneralDisplay'],
            ['Credits/Display/CreditsDisplay'],
            ['Search/Form/SearchFormDisplay'],
            ['Search/Results/SearchResultsDisplay'],
        ];
    }

    /**
     * These pages need a whole site: their code is read.
     */
    #[DataProvider('pages')]
    public function testTheOtherPagesAskForTheirOwnItem(string $page): void
    {
        $source = Files::read('src/site/src/Controller/' . $page . '.php');

        $this->assertStringContainsString('static::getMenuItemTitle($menu_item, [', $source);
        $this->assertStringNotContainsString("get('page_title')", $source);
    }
}
