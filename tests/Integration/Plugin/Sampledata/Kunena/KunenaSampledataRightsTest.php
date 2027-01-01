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

namespace Kunena\Tests\Integration\Plugin\Sampledata\Kunena;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\PrepareStatementFailureException;
use Joomla\Event\DispatcherInterface;
use Joomla\Input\Input;
use Kunena\Forum\Plugin\Sampledata\Kunena\Extension\Kunena;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\MockObject\Stub;

/**
 * The sample data replaces the categories and the messages of the forum: com_ajax calls the plugin on the site too, and every visitor
 * has a token. Only who may manage the forum installs it, in the backend.
 */
final class KunenaSampledataRightsTest extends LibraryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_sampledata_kunena/src/Extension/Kunena.php';

        $this->insertRow('#__kunena_categories', ['id' => 1, 'parentid' => 0, 'name' => 'Own section', 'alias' => '1-own', 'params' => '{}']);
    }

    /**
     * The answers of the step, for a user who may manage the forum or not.
     */
    private function apply(string $client, bool $mayManage, bool $token = true): array
    {
        $user = $this->createStub(User::class);
        $user->method('authorise')->willReturnCallback(static fn ($action, $asset = null): bool => $mayManage && [$action, $asset] === ['core.manage', 'com_kunena']);
        $users = $this->createStub(UserFactoryInterface::class);
        $users->method('loadUserById')->willReturn($user);
        Factory::getContainer()->share(UserFactoryInterface::class, static fn (): Stub => $users);
        $session = $this->createStub(Session::class);
        $session->method('getToken')->willReturn('token');
        $session->method('isNew')->willReturn(false);

        $input = new Input([]);
        $app   = $this->createStub(CMSApplication::class);
        $app->method('isClient')->willReturnCallback(static fn ($name): bool => $name === $client);
        $app->method('getIdentity')->willReturn($user);
        $app->method('getDispatcher')->willReturn(Factory::getContainer()->get(DispatcherInterface::class));
        $app->method('getSession')->willReturn($session);
        $app->method('get')->willReturnCallback(static fn ($name, $default = null) => $name === 'secret' ? 'secret' : $default);
        $app->method('getInput')->willReturnCallback(static function () use (&$input) {
            return $input;
        });
        Factory::$application = $app;

        $values = ['type' => 'kunena'] + ($token ? [Session::getFormToken() => '1'] : []);
        $input  = new class ($values) extends Input {
            public function __get($name)
            {
                return new Input($name === 'server' ? [] : $this->data);
            }
        };

        $plugin = new Kunena(['name' => 'kunena', 'type' => 'sampledata']);
        $plugin->setApplication($app);
        $plugin->setDatabase(Factory::getContainer()->get(DatabaseInterface::class));
        $event = new AjaxEvent('onAjaxSampledataApplyStep1', ['subject' => $app]);
        $plugin->onAjaxSampledataApplyStep1($event);

        return (array) $event->getArgument('result', []);
    }

    public function testOnlyWhoMayManageTheForumInTheBackendGetsPastTheCheck(): void
    {
        $refused = [['success' => false, 'message' => 'JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN']];

        $this->assertSame($refused, $this->apply('site', false));
        $this->assertSame($refused, $this->apply('site', true));
        $this->assertSame($refused, $this->apply('administrator', false));
        $this->assertSame([], $this->apply('administrator', true, false));
        $this->assertSame([['name' => 'Own section']], $this->fetchAll('SELECT name FROM #__kunena_categories'));

        // Past the check the step looks for the system plugin of Kunena: the tests have no table of the extensions.
        $this->expectException(PrepareStatementFailureException::class);
        $this->apply('administrator', true);
    }
}
