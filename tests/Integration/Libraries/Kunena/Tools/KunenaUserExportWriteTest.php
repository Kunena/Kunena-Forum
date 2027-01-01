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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Tools\KunenaUserExport;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\MockObject\Stub;
use RuntimeException;

/**
 * The tool "User data export" writes its ZIP when it closes it: with a full disk (here a folder which is gone by then) the result was not
 * looked at, and an empty or broken file was sent as the data of the user.
 */
final class KunenaUserExportWriteTest extends LibraryTestCase
{
    public function testAZipWhichCannotBeWrittenIsTold(): void
    {
        $savedContainer   = Factory::$container;
        $savedApplication = Factory::$application;
        $driver           = $this->getDBDriver();
        $user             = new User();
        $user->id         = 10;
        $user->username   = 'member';
        $user->email      = 'member@example.org';
        $users            = $this->createStub(UserFactoryInterface::class);
        $users->method('loadUserById')->willReturn($user);
        $app = $this->createStub(CMSApplication::class);
        $app->method('getDispatcher')->willReturn(new Dispatcher());
        // The privacy plugin, with no data.
        $app->method('bootPlugin')->willReturn(new class () implements PluginInterface {
            public function registerListeners(): void
            {
            }

            public function setDispatcher(DispatcherInterface $dispatcher): self
            {
                return $this;
            }

            public function onPrivacyExportRequest($event): void
            {
            }
        });

        $container = new Container();
        $folder = sys_get_temp_dir() . '/kunena-export-' . bin2hex(random_bytes(4));
        $asked  = 0;
        mkdir($folder);

        // The tool asks for the database for the data of the user, then for the attachments, with the ZIP open: the folder goes away there.
        $container->set('DatabaseDriver', static function () use ($driver, $folder, &$asked): DatabaseDriver {
            if (++$asked === 2) {
                rmdir($folder);
            }

            return $driver;
        });
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(UserFactoryInterface::class, static fn (): Stub => $users);
        Factory::$container   = $container;
        Factory::$application = $app;

        // The table of the requests of Joomla, whose columns the request of the export reads.
        $driver->setQuery('CREATE TABLE IF NOT EXISTS #__privacy_requests (id int NOT NULL PRIMARY KEY, email varchar(100) NULL)')->execute();

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('COM_KUNENA_TOOLS_EXPORT_ERROR_ZIP');

            @KunenaUserExport::writeOnSite(10, $folder . '/export.zip');
        } finally {
            $this->assertSame(2, $asked);
            $driver->setQuery('DROP TABLE IF EXISTS #__privacy_requests')->execute();
            Factory::$container   = $savedContainer;
            Factory::$application = $savedApplication;
        }
    }
}
