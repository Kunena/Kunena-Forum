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

namespace Kunena\Tests\Unit\Plugin\WebServices\Kunena;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Event\Application\BeforeApiRouteEvent;
use Joomla\CMS\Router\ApiRouter;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Plugin\WebServices\Kunena\Extension\Kunena;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * Joomla logs the user of an API token in only on a route which is not public. The lists were public for every request, so the token was
 * ignored: a member read as a guest, and saw nothing of the categories for members.
 */
final class PublicRoutesTest extends UnitTestCase
{
    /**
     * Are the routes to read public for a request with these headers?
     *
     * @param   array<string, string>  $server
     */
    private function isPublic(array $server, int $option = 1): bool
    {
        $this->requireJoomla();

        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_webservices_kunena/src/Extension/Kunena.php';

        $input  = new Input([]);
        $values = new Input($server);
        (new ReflectionProperty(Input::class, 'inputs'))->setValue($input, ['server' => $values]);

        $app = $this->createStub(CMSApplication::class);
        $app->method('getInput')->willReturn($input);

        $plugin         = (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor();
        $plugin->params = new Registry(['public' => $option]);
        $plugin->setApplication($app);

        $router = new ApiRouter($app);
        $plugin->onBeforeApiRoute(new BeforeApiRouteEvent('onBeforeApiRoute', ['router' => $router, 'subject' => $app]));

        $public = [];

        foreach ($router->getRoutes() as $route) {
            if (\in_array('GET', $route->getMethods(), true)) {
                $public[] = $route->getDefaults()['public'];
            } else {
                $this->assertFalse($route->getDefaults()['public'], 'A reply is never public.');
            }
        }

        $this->assertCount(6, $public);
        $this->assertCount(1, array_unique($public));

        return $public[0];
    }

    public function testARequestWithATokenLogsIn(): void
    {
        $this->assertFalse($this->isPublic(['HTTP_X_JOOMLA_TOKEN' => 'c2hhMjU2']));
        $this->assertFalse($this->isPublic(['HTTP_AUTHORIZATION' => 'Bearer c2hhMjU2']));
        $this->assertFalse($this->isPublic(['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer c2hhMjU2']));
    }

    public function testARequestWithoutATokenReadsAsAGuest(): void
    {
        $this->assertTrue($this->isPublic([]));
        $this->assertTrue($this->isPublic(['HTTP_AUTHORIZATION' => 'Basic YTpi']));
        $this->assertFalse($this->isPublic([], 0));
    }
}
