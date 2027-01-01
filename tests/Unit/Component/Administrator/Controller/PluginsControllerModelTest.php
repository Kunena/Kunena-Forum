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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Component\Plugins\Administrator\Model\PluginModel as JoomlaPluginModel;
use Kunena\Forum\Administrator\Controller\PluginsController;
use Kunena\Forum\Administrator\Model\PluginModel;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Kunena > Plugins: the check-in (the button of the toolbar and the lock of a row) and the ordering of the plugins are done by the
 * model of the plugins of Joomla, as the publishing is. Kunena has no model of a plugin: the check-in stopped with the error
 * "Call to a member function checkIn() on false".
 */
final class PluginsControllerModelTest extends UnitTestCase
{
    public function testTheModelIsThePluginModelOfJoomla(): void
    {
        $this->requireJoomla();

        $factory = $this->createStub(MVCFactoryInterface::class);

        $component = $this->createStub(MVCComponent::class);
        $component->method('getMVCFactory')->willReturn($factory);

        $booted = [];
        $app    = $this->createStub(CMSApplication::class);
        $app->method('bootComponent')->willReturnCallback(
            static function (string $name) use ($component, &$booted): Stub {
                $booted[] = $name;

                return $component;
            },
        );

        $controller = (new ReflectionClass(PluginsController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(PluginsController::class, 'app'))->setValue($controller, $app);

        // The model of Kunena extends the one of com_plugins (it throws a refusal instead of keeping it for getError(), which is
        // deprecated), and keeps its component: the rights to change the state of a plugin are those of com_plugins.
        $model = $controller->getModel();

        $this->assertInstanceOf(PluginModel::class, $model);
        $this->assertInstanceOf(JoomlaPluginModel::class, $model);
        $this->assertSame(['com_plugins'], $booted);
        $this->assertSame($factory, (new ReflectionMethod($model, 'getMVCFactory'))->invoke($model));
        $this->assertSame('com_plugins', (new ReflectionProperty(BaseDatabaseModel::class, 'option'))->getValue($model));
        $this->assertSame('plugin', $model->getName());
    }
}
