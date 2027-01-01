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

namespace Kunena\Tests\Unit\Component\Site\Dispatcher;

use Exception;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Menu\SiteMenu;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Email\KunenaEmailUnsubscribe;
use Kunena\Forum\Site\Dispatcher\Dispatcher;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * With "Direct Component Access" off a page of the forum needs a menu item. The links to unsubscribe in the e-mails have none: every one
 * of them ended in "Component not found".
 */
final class DispatcherUnsubscribeAccessTest extends UnitTestCase
{
    /**
     * The code of the error which refuses the request, 0 for none.
     */
    private function access(array $request): int
    {
        $this->requireJoomla();

        $savedApplication = Factory::$application;
        $instance         = new ReflectionProperty(KunenaConfig::class, 'instance');
        $savedConfig      = $instance->getValue();
        $config           = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['accessComponent' => 0]);
        $instance->setValue(null, $config);

        $menu = $this->createStub(SiteMenu::class);
        $menu->method('getActive')->willReturn(null);
        $app = $this->createStub(CMSApplication::class);
        $app->method('getMenu')->willReturn($menu);
        $app->method('get')->willReturnCallback(static fn ($name, $default = null) => $name === 'secret' ? 'secret' : $default);

        Factory::$application = $app;

        // The refusal is logged with its address.
        $savedServer = $_SERVER;
        $_SERVER['HTTP_HOST'] = 'localhost';

        try {
            // The request of the address which the e-mail has.
            if (isset($request['link'])) {
                $request += ['option' => 'com_kunena', 'view' => 'topic', 'type' => 'topic', 'id' => '5', 'uid' => '10', 'sig' => KunenaEmailUnsubscribe::sign('topic', 5, 10)];
                unset($request['link']);
            }

            $app->method('getInput')->willReturn(new Input($request));
            self::invoke(self::bare(Dispatcher::class), 'checkAccess');
        } catch (Exception $e) {
            return (int) $e->getCode();
        } finally {
            Factory::$application = $savedApplication;
            $_SERVER              = $savedServer;
            $instance->setValue(null, $savedConfig);
        }

        return 0;
    }

    public function testTheLinksOfTheEmailsNeedNoMenuItem(): void
    {
        $this->assertSame(0, $this->access(['link' => 1, 'layout' => 'unsubscribe']));
        $this->assertSame(0, $this->access(['link' => 1, 'task' => 'unsubscribemail']));
    }

    /**
     * Only these links: another page, another view in "func", a wrong signature and a list are refused as before.
     */
    public function testNothingElseGetsIn(): void
    {
        foreach (
            [
                ['view' => 'topic', 'layout' => 'unsubscribe'], ['view' => 'topics'],
                ['link' => 1], ['link' => 1, 'layout' => 'reply'], ['link' => 1, 'layout' => 'unsubscribe', 'task' => 'post'],
                ['link' => 1, 'layout' => 'unsubscribe', 'func' => 'topics'], ['link' => 1, 'layout' => 'unsubscribe', 'view' => 'category'],
                ['link' => 1, 'layout' => 'unsubscribe', 'sig' => 'x'], ['link' => 1, 'layout' => 'unsubscribe', 'uid' => '11'],
                ['link' => 1, 'layout' => 'unsubscribe', 'id' => ['5']],
            ] as $request
        ) {
            $this->assertSame(404, $this->access($request), json_encode($request));
        }
    }
}
