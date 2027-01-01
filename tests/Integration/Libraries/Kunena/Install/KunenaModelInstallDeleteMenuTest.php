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

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Install\KunenaModelInstall;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;

/**
 * Tools > Restore Kunena Menu: Joomla keeps the menu when an item of it is the home page of the site, and tells it by false. Nothing was
 * restored, and the page said that the menu was created.
 */
final class KunenaModelInstallDeleteMenuTest extends LibraryTestCase
{
    public function testAMenuWhichJoomlaKeepsIsTold(): void
    {
        $db = $this->getDBDriver();
        $db->setQuery('CREATE TEMPORARY TABLE #__menu_types (id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, asset_id int unsigned NOT NULL DEFAULT 0, menutype varchar(24) NOT NULL,'
            . " title varchar(48) NOT NULL, description varchar(255) NOT NULL DEFAULT '', client_id int NOT NULL DEFAULT 0, ordering int NOT NULL DEFAULT 0)")->execute();
        $db->setQuery('CREATE TEMPORARY TABLE #__menu (id int unsigned NOT NULL, menutype varchar(24) NOT NULL, checked_out int unsigned, home tinyint NOT NULL, language char(7) NOT NULL)')->execute();

        try {
            $db->setQuery("INSERT INTO #__menu_types (menutype, title) VALUES ('kunenamenu', 'Kunena')")->execute();
            $db->setQuery("INSERT INTO #__menu VALUES (7, 'kunenamenu', NULL, 1, '*')")->execute();

            $messages    = [];
            $language    = Factory::$language;
            $application = $this->createStub(CMSApplicationInterface::class);
            $application->method('getIdentity')->willReturn((new ReflectionClass(User::class))->newInstanceWithoutConstructor());
            $application->method('getLanguage')->willReturn($language);
            $application->method('getDispatcher')->willReturn(new Dispatcher());
            $application->method('enqueueMessage')->willReturnCallback(static function ($text, $type) use (&$messages): void {
                $messages[] = $type;
            });
            Factory::$application = $application;
            Factory::getContainer()->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));

            $deleted = (new ReflectionClass(KunenaModelInstall::class))->newInstanceWithoutConstructor()->deleteMenu();

            $this->assertSame(['error'], $messages);
            $this->assertFalse($deleted);
        } finally {
            $db->setQuery('DROP TEMPORARY TABLE #__menu_types, #__menu')->execute();
        }
    }
}
