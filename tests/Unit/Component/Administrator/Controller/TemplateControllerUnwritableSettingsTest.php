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
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use Kunena\Forum\Administrator\Controller\TemplateController;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The settings of a template whose file cannot be written come back in their page with the message: the list of the templates came, and
 * everything which was changed had to be chosen again.
 */
final class TemplateControllerUnwritableSettingsTest extends UnitTestCase
{
    // A process of its own: the folder of the templates is a constant.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheChosenSettingsComeBack(): void
    {
        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $this->assertFalse(\defined('KPATH_SITE'), 'The test may only write in its own folder.');
        $site = str_replace('\\', '/', sys_get_temp_dir()) . '/kunena-settings-' . bin2hex(random_bytes(6));
        \define('KPATH_SITE', $site);

        // A folder with the name of the file: it cannot be written.
        mkdir($site . '/template/mytemplate/config/params.ini', 0777, true);

        $state    = [];
        $messages = [];
        $app      = $this->createStub(CMSApplication::class);
        // The addresses of the backend stay as they are.
        $router = $this->createStub(Router::class);
        $router->method('build')->willReturnCallback(static fn ($url): Uri => new Uri($url));
        (new ReflectionProperty(Route::class, '_router'))->setValue(null, ['administrator' => $router]);
        $app->method('getName')->willReturn('administrator');
        $app->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'administrator');
        $app->method('enqueueMessage')->willReturnCallback(static function ($message, $type = 'message') use (&$messages): void {
            $messages[] = [$message, $type];
        });
        $app->method('setUserState')->willReturnCallback(static function ($key, $value) use (&$state): void {
            $state[$key] = $value;
        });
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        Factory::$application = $app;
        Factory::$language    = $language;

        $config               = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, []);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);

        $controller = (new ReflectionClass(TemplateController::class))->newInstanceWithoutConstructor();
        $set        = static fn (string $name, mixed $value) => (new ReflectionProperty($controller, $name))->setValue($controller, $value);
        $set('app', $app);
        $set('baseurl', 'administrator/index.php?option=com_kunena&view=templates');
        $set('input', new Input(['jform' => ['editorType' => 'ckeditor', 'avatarType' => 'x']]));

        try {
            @(new ReflectionMethod($controller, 'internalSaveParamFile'))->invoke($controller, 'mytemplate');
        } finally {
            foreach (['/template/mytemplate/config/params.ini', '/template/mytemplate/config', '/template/mytemplate', '/template', ''] as $folder) {
                rmdir($site . $folder);
            }
        }

        $this->assertSame(['error'], array_column($messages, 1));
        $this->assertStringContainsString('layout=edit&name=mytemplate', (string) (new ReflectionProperty($controller, 'redirect'))->getValue($controller));
        $this->assertSame('mytemplate', $state['com_kunena.edit.template.data']['template']);
        $this->assertSame('x', $state['com_kunena.edit.template.data']['params']['avatarType']);
    }
}
