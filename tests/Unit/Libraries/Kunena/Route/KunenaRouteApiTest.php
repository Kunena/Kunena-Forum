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

namespace Kunena\Tests\Unit\Libraries\Kunena\Route;

use InvalidArgumentException;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Tests\Unit\Support\LoadsRoute;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;
use Throwable;

/**
 * The REST API has no menu: Joomla throws an exception for it. The class of the addresses asked for it when it was loaded, in the middle
 * of the save of a reply: the reply was in the database, the client got an error, and the topic was not updated.
 */
final class KunenaRouteApiTest extends UnitTestCase
{
    use LoadsRoute;

    public function testTheClassStartsWithoutAMenu(): void
    {
        $this->requireJoomla();
        \defined('KUNENA_PROFILER') or \define('KUNENA_PROFILER', 0);
        $this->loadRoute();

        $config = new ReflectionProperty(KunenaConfig::class, 'instance');
        $saved  = [Factory::$application, KunenaRoute::$adminApp, $config->getValue()];
        $api    = $this->createStub(CMSApplication::class);
        $api->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'api');
        $api->method('getMenu')->willThrowException(new InvalidArgumentException('JLIB_APPLICATION_ERROR_MENU_LOAD'));
        $error = '';

        try {
            Factory::$application  = $api;
            KunenaRoute::$adminApp = false;
            $config->setValue(null, $this->bare(KunenaConfig::class));
            KunenaRoute::initialize();
            $started = KunenaRoute::$adminApp;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        } finally {
            [Factory::$application, KunenaRoute::$adminApp, $before] = $saved;
            $config->setValue(null, $before);
        }

        $this->assertSame('', $error);
        $this->assertTrue($started);
    }
}
