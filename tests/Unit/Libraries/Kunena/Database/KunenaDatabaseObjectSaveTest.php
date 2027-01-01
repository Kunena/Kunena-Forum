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

namespace Kunena\Tests\Unit\Libraries\Kunena\Database;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Kunena\Forum\Libraries\Database\KunenaDatabaseObject;
use Kunena\Forum\Libraries\Tables\KunenaTable;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * A save which the table refuses is no save: Table::store() of Joomla says it with false, not with an exception (a comment said so
 * above the call), and the object said true, loaded itself again as a new object and told the plugins (onKunenaAfterSave) that it
 * was saved.
 */
final class KunenaDatabaseObjectSaveTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireJoomla();

        // The events of the delete, without plugins and without a site.
        $dispatcher = new Dispatcher();
        $container  = new Container();
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);

        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn($dispatcher);

        $plugins     = new ReflectionProperty(PluginHelper::class, 'plugins');
        $this->saved = ['container' => Factory::$container, 'application' => Factory::$application, 'plugins' => $plugins->getValue()];
        $plugins->setValue(null, []);
        Factory::$container   = $container;
        Factory::$application = $application;
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, $this->saved['plugins']);
        }

        parent::tearDown();
    }

    public function testARefusedSaveIsNoSave(): void
    {
        $table = self::getStubBuilder(KunenaTable::class)->disableOriginalConstructor()->onlyMethods(['bind', 'check', 'store'])->getStub();
        $table->method('bind')->willReturn(true);
        $table->method('check')->willReturn(true);
        $table->method('store')->willReturn(false);

        $object = new class ($table) extends KunenaDatabaseObject {
            public $id = 5;

            public function __construct(private readonly KunenaTable $refusing)
            {
                parent::__construct();
            }

            protected function getTable(): KunenaTable
            {
                return $this->refusing;
            }
        };

        $this->assertFalse($object->save());
    }
}
