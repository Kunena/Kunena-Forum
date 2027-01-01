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

namespace Kunena\Tests\Integration\Libraries\Kunena\Attachment;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionProperty;

/**
 * A private file which is deleted (from the edit of its message, from the list of the files of the profile) leaves the private
 * part of the message: the row of the map stayed, with the number of the files of the private part, so a private part whose text
 * was emptied later was not deleted (it still "had" its file).
 */
final class KunenaAttachmentDeletePrivateTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        foreach (['_instances', '_messages', '_messagesLoaded'] as $cache) {
            (new ReflectionProperty(KunenaAttachmentHelper::class, $cache))->setValue(null, []);
        }

        $driver     = $this->getDBDriver();
        $dispatcher = new Dispatcher();
        $container  = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $container->share(CacheControllerFactoryInterface::class, fn (): Stub => $this->createStub(CacheControllerFactoryInterface::class));

        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');

        $plugins     = new ReflectionProperty(PluginHelper::class, 'plugins');
        $this->saved = ['container' => Factory::$container, 'application' => Factory::$application, 'plugins' => $plugins->getValue()];
        $plugins->setValue(null, []);
        Factory::$container   = $container;
        Factory::$application = $application;

        // Two private files of one private part, which has a text too; no file is on the disk.
        foreach ([1, 2] as $id) {
            $this->insertRow('#__kunena_attachments', [
                'id' => $id, 'mesid' => 5, 'userid' => 42, 'hash' => '', 'size' => 1, 'folder' => 'media/kunena/attachments/none', 'protected' => 32,
                'filetype' => 'image/png', 'filename' => "file$id.png", 'filename_real' => "file$id.png", 'caption' => '',
            ]);
            $this->insertRow('#__kunena_private_attachment_map', ['private_id' => 7, 'attachment_id' => $id]);
        }

        $this->insertRow('#__kunena_private', ['id' => 7, 'parent_id' => 0, 'author_id' => 42, 'subject' => 'Secret', 'body' => 'Text', 'attachments' => 2, 'params' => '{}']);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, $this->saved['plugins']);

            foreach (['_instances', '_messages', '_messagesLoaded'] as $cache) {
                (new ReflectionProperty(KunenaAttachmentHelper::class, $cache))->setValue(null, []);
            }
        }

        parent::tearDown();
    }

    public function testADeletedFileLeavesThePrivatePart(): void
    {
        $this->assertTrue(KunenaAttachmentHelper::get(1)->delete());

        $this->assertSame([2], array_map(intval(...), array_column($this->fetchAll('SELECT attachment_id FROM #__kunena_private_attachment_map ORDER BY attachment_id'), 'attachment_id')));
        $this->assertSame(1, (int) $this->fetchAll('SELECT attachments FROM #__kunena_private WHERE id = 7')[0]['attachments']);
    }
}
