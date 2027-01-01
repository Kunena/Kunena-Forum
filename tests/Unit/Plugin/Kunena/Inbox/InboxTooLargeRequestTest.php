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

namespace Kunena\Tests\Unit\Plugin\Kunena\Inbox;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Plugin\Kunena\Inbox\Extension\Inbox;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;
use Throwable;

/**
 * A private message with a file larger than PHP takes (post_max_size): the request arrives empty, without its task. The answer was the
 * list of the messages, which the form took for "sent": the message was gone.
 */
final class InboxTooLargeRequestTest extends UnitTestCase
{
    private ?Container $savedContainer = null;

    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();
        \defined('KUNENA_PROFILER') or \define('KUNENA_PROFILER', 0);
        \defined('KPATH_SITE') || \define('KPATH_SITE', Files::path('src/site'));

        foreach (['Helper/InboxAttachments', 'Helper/InboxHelper', 'Extension/Inbox'] as $file) {
            require_once Files::path('src/plugins/plg_kunena_inbox/src/' . $file . '.php');
        }

        $this->savedContainer = EmptyDatabase::install();
        $application          = [Factory::$application, Factory::$language];
        $language             = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $stub = $this->createStub(CMSApplication::class);
        $stub->method('getInput')->willReturn(new Input(['plugin' => 'inbox']));
        $stub->method('getLanguage')->willReturn($language);
        $stub->method('getDispatcher')->willReturn(new Dispatcher());
        // Before the helper of the users: its file loads the current user, with the avatars.
        Factory::$application = $stub;
        Factory::$language    = $language;

        $config      = new ReflectionProperty(KunenaConfig::class, 'instance');
        $savedConfig = $config->getValue();
        $config->setValue(null, $this->bare(KunenaConfig::class, ['config' => ['fallbackEnglish' => 0]]));
        $avatars      = new ReflectionProperty(KunenaAvatar::class, 'instance');
        $savedAvatars = $avatars->getValue();
        $avatars->setValue(null, new KunenaAvatar());
        $me = new ReflectionProperty(KunenaUserHelper::class, '_me');
        $avatars->setValue(null, $savedAvatars);

        $this->saved = [...$application, $savedConfig, $me->getValue(), $_POST, $_SERVER['REQUEST_METHOD'] ?? null];
        $me->setValue(null, $this->bare(KunenaUser::class, ['userid' => 42, '_exists' => true]));

        $_POST                     = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            [Factory::$application, Factory::$language, $config, $me, $_POST, $method] = $this->saved;
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);
            (new ReflectionProperty(KunenaUserHelper::class, '_me'))->setValue(null, $me);

            if ($method === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $method;
            }
        }

        Factory::$container = $this->savedContainer;
    }

    public function testAnEmptyRequestIsToldAsTooLarge(): void
    {
        $plugin = new class () extends Inbox {
            public function __construct()
            {
                $this->params = new Registry();
            }

            public function loadLanguage($extension = '', $basePath = JPATH_ADMINISTRATOR)
            {
                return true;
            }
        };
        $answer = 'the list';

        try {
            $plugin->onAjaxInbox(new AjaxEvent('onAjaxInbox', ['subject' => Factory::$application]));
        } catch (Throwable $e) {
            $answer = $e->getMessage();
        }

        $this->assertSame('COM_KUNENA_UPLOAD_ERROR_SIZE', $answer);
    }
}
