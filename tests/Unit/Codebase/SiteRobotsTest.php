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

namespace Kunena\Tests\Unit\Codebase;

use FilesystemIterator;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\Registry\Registry;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;

/**
 * The option "Robots" of the site is in the global configuration, which the application gives. The component com_config has no such
 * parameter: a site with "noindex" had "index, follow" on the statistics, the recent posts and the misc pages.
 */
final class SiteRobotsTest extends UnitTestCase
{
    public function testTheRobotsAreNotReadFromTheParametersOfAComponent(): void
    {
        $wrong = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "getParams('com_config')")) {
                $wrong[] = $file->getPathname();
            }
        }

        $this->assertSame([], $wrong);
    }

    /**
     * And a page which says "index, follow" asks the site first: the profiles did not.
     */
    public function testAPageWithRobotsReadsThoseOfTheSite(): void
    {
        $wrong = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/site/src/Controller'), FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = (string) file_get_contents($file->getPathname());

            if (str_contains($source, "'index, follow'") && !str_contains($source, "app->get('robots')")) {
                $wrong[] = $file->getFilename();
            }
        }

        $this->assertSame([], $wrong);
    }

    /**
     * The list of the members, the announcements and the credits had no robots at all: with "noindex" on the site or on their menu item
     * the search engines kept them.
     */
    #[TestWith(['User/Listing/UserListingDisplay', 'Kunena\\Forum\\Site\\Controller\\User\\Listing\\UserListingDisplay'])]
    #[TestWith(['Announcement/Item/AnnouncementItemDisplay', 'Kunena\\Forum\\Site\\Controller\\Announcement\\Item\\AnnouncementItemDisplay'])]
    #[TestWith(['Announcement/Listing/AnnouncementListingDisplay', 'Kunena\\Forum\\Site\\Controller\\Announcement\\Listing\\AnnouncementListingDisplay'])]
    #[TestWith(['Credits/Display/CreditsDisplay', 'Kunena\\Forum\\Site\\Controller\\Credits\\Display\\CreditsDisplay'])]
    public function testThePagesWithoutRobotsOfTheirOwnHaveThoseOfTheSiteOrOfTheMenuItem(string $file, string $class): void
    {
        $this->requireJoomla();
        $this->assertMatchesRegularExpression('/function prepareDocument\(\): void\s*\{\s*\$this->setRobots\(\);/', Files::read('src/site/src/Controller/' . $file . '.php'));

        foreach ([['', '', 'index, follow'], ['noindex, nofollow', '', 'noindex, nofollow'], ['', 'noindex, follow', 'noindex, follow'], ['noindex, nofollow', 'index, follow', 'index, follow']] as [$site, $menu, $expected]) {
            $item = $this->createStub(MenuItem::class);
            $item->component = 'com_kunena';
            $item->method('getParams')->willReturn(new Registry(['robots' => $menu]));
            $items = $this->createStub(AbstractMenu::class);
            $items->method('getActive')->willReturn($item);
            $app = $this->createStub(CMSApplication::class);
            $app->method('getMenu')->willReturn($items);
            $app->method('get')->willReturn($site);
            $document = new HtmlDocument();
            $page     = self::bare($class, ['app' => $app, 'document' => $document]);
            (new ReflectionMethod($class, 'setRobots'))->invoke($page);

            $this->assertSame($expected, $document->getMetaData('robots'));

            // The home page of the site is the active item of a forum without a menu item: its choice is not for the forum.
            $item->component = 'com_content';
            (new ReflectionMethod($class, 'setRobots'))->invoke($page);
            $this->assertSame($site ?: 'index, follow', $document->getMetaData('robots'));
        }
    }

    /**
     * The topics follow the menu item as the categories and the lists do: with "noindex" on the menu item of the forum they had "index, follow".
     */
    public function testATopicHasTheRobotsOfTheMenuItem(): void
    {
        $this->assertStringContainsString('$this->setRobots();', Files::read('src/site/src/Controller/Topic/Item/TopicItemDisplay.php'));
    }
}
