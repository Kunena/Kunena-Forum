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

namespace Kunena\Tests\Unit\Plugin\System\Kunena;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Event\Application\AfterRouteEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Kunena\Forum\Plugin\System\Kunena\Extension\Kunena;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;

/**
 * The options page of Joomla for Kunena (com_config) opens the configuration of Kunena. A save, the options of another component
 * and a user who may not open Kunena stay with Joomla.
 */
final class OptionsPageRedirectTest extends UnitTestCase
{
    private const array PAGE = ['option' => 'com_config', 'view' => 'component', 'component' => 'com_kunena'];

    private mixed $application;

    private mixed $components;

    private mixed $method;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        $this->application = Factory::$application;
        $this->method      = $_SERVER['REQUEST_METHOD'] ?? null;
        $property          = new ReflectionProperty(ComponentHelper::class, 'components');
        $this->components  = $property->getValue();
        $property->setValue(null, ['com_kunena' => new ComponentRecord(['option' => 'com_kunena', 'enabled' => 1])]);
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            Factory::$application = $this->application;
            new ReflectionProperty(ComponentHelper::class, 'components')->setValue(null, $this->components);

            if ($this->method === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $this->method;
            }
        }

        parent::tearDown();
    }

    public function testThePageOpensTheConfigurationOfKunena(): void
    {
        $target = $this->redirectOf(self::PAGE);

        $this->assertSame('index.php?option=com_kunena&view=config', $target);
    }

    #[DataProvider('requestsOfJoomla')]
    public function testTheOtherRequestsStayWithJoomla(array $request, string $method, bool $mayOpenKunena): void
    {
        $this->assertNull($this->redirectOf($request, $method, $mayOpenKunena));
    }

    public static function requestsOfJoomla(): array
    {
        return [
            'another component'              => [['component' => 'com_content'] + self::PAGE, 'GET', true],
            'the global configuration'       => [['option' => 'com_config'], 'GET', true],
            'a save'                         => [['task' => 'component.save'] + self::PAGE, 'POST', true],
            'a posted form without a task'   => [self::PAGE, 'POST', true],
            'a user who can not open Kunena' => [self::PAGE, 'GET', false],
        ];
    }

    private function redirectOf(array $request, string $method = 'GET', bool $mayOpenKunena = true): ?string
    {
        $_SERVER['REQUEST_METHOD'] = $method;

        $user = $this->createStub(User::class);
        $user->method('authorise')->willReturnCallback(
            static fn ($action, $asset = null): bool => $mayOpenKunena && $action === 'core.manage' && $asset === 'com_kunena',
        );

        $target      = null;
        $application = $this->createStub(AdministratorApplication::class);
        $application->method('getInput')->willReturn(new Input($request));
        $application->method('getIdentity')->willReturn($user);
        $application->method('redirect')->willReturnCallback(static function ($url) use (&$target): void {
            $target = $url;
        });
        Factory::$application = $application;

        $plugin = new ReflectionClass(Kunena::class)->newInstanceWithoutConstructor();
        $plugin->onAfterRoute(new AfterRouteEvent('onAfterRoute', ['subject' => $application]));

        return $target;
    }
}
