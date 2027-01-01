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

namespace Kunena\Tests\Integration\Component\Site\Controller\Application\Misc\Initial;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controller\Application\Misc\Initial\MiscDisplay;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;

/**
 * The page with an own text (menu item "Custom content") and the cache of Joomla: its text is made for its reader. The copy of the
 * cache was the one of the first reader, so a guest read the text in [hide] after a member had opened the page.
 */
final class MiscDisplayHiddenTextTest extends LibraryTestCase
{
    protected array $settings = ['template' => 'aurelia', 'boardOffline' => 0, 'readOnly' => 0, 'debug' => 0, 'fallbackEnglish' => 0, 'miscId' => 0];

    /**
     * The text of the page.
     *
     * @param   string  $format  The format of the menu item.
     */
    private function body(string $format): string
    {
        // With a start there is no canonical address, which needs the router of the site.
        $input       = new Input(['view' => 'misc', 'Itemid' => 5, 'limitstart' => 1]);
        $application = $this->createStub(CMSApplication::class);
        $application->method('getInput')->willReturn($input);
        $application->method('getIdentity')->willReturn(new User());
        $application->method('getLanguage')->willReturn(Factory::$language);
        $application->method('getDocument')->willReturn($this->createStub(HtmlDocument::class));
        $application->method('getDispatcher')->willReturn(Factory::getApplication()->getDispatcher());
        // SiteApplication::getParams() is not in CMSApplication, and SiteApplication is final.
        $page = new readonly class ($application, new Registry(['body' => 'Open [hide]SECRET[/hide]' . "\n<b>", 'body_format' => $format])) {
            public function __construct(private CMSApplication $application, private Registry $params)
            {
            }

            public function getParams(): Registry
            {
                return $this->params;
            }

            public function __call(string $name, array $arguments): mixed
            {
                return $this->application->{$name}(...$arguments);
            }
        };
        Factory::$application = $application;

        $display = new class () extends MiscDisplay {
            public function __construct()
            {
            }

            public function exists(): bool
            {
                return true;
            }
        };
        $class = new ReflectionClass(MiscDisplay::class);

        foreach (['app' => $page, 'input' => $input, 'options' => new Registry(), 'config' => KunenaConfig::getInstance()] as $name => $value) {
            $class->getProperty($name)->setValue($display, $value);
        }

        $class->getMethod('before')->invoke($display);

        return (string) $class->getProperty('body')->getValue($display);
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['KPATH_SITE' => 'site', 'KPATH_FRAMEWORK' => 'libraries/kunena'] as $constant => $folder) {
            if (!\defined($constant)) {
                \define($constant, \dirname(__DIR__, 8) . '/src/' . $folder);
            }
        }

        // The cache of Joomla has the copy which was made for a member.
        $cache = $this->createStub(CallbackController::class);
        $cache->method('get')->willReturn('Open SECRET');
        $caches = $this->createStub(CacheControllerFactoryInterface::class);
        $caches->method('createCacheController')->willReturn($cache);
        Factory::$container->share(CacheControllerFactoryInterface::class, static fn (): Stub => $caches);

        Factory::$container->share('config', static fn (): Registry => new Registry(['live_site' => 'https://forum.example']));
        $this->replace(Uri::class, 'base', []);
        $this->replace(Uri::class, 'root', []);
        $this->replace(Uri::class, 'instances', ['SERVER' => new Uri('https://forum.example/index.php')]);

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['aurelia' => $template]);
    }

    public function testAGuestDoesNotGetTheHiddenTextOfAMember(): void
    {
        $body = $this->body('bbcode');

        $this->assertStringContainsString('Open', $body);
        $this->assertStringContainsString('COM_KUNENA_BBCODE_HIDDENTEXT', $body);
        $this->assertStringNotContainsString('SECRET', $body);
    }

    public function testAPlainTextKeepsItsLines(): void
    {
        $this->assertSame("Open [hide]SECRET[/hide]<br />\n&lt;b&gt;", $this->body('text'));
    }
}
