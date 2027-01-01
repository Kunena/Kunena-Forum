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

namespace Kunena\Tests\Integration\Libraries\Kunena\Email;

use Joomla\CMS\Application\ConsoleApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Email\KunenaMailTemplate;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionClass;
use ReflectionProperty;

/**
 * A mail from a mail template of Joomla, made by the class of Joomla: the HTML of a template without a html body is made from the
 * text, and the message of a user is text there.
 */
final class KunenaMailTemplateTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private const array HTML = ['subject' => 'A & B', 'message' => '<b>Hello</b>'];

    private const array PLAIN = ['subject' => 'A & B', 'message' => "Hello <img src=x onerror=alert(1)>\nSecond line"];

    private array $saved = [];

    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver     = $this->getDBDriver();
        $dispatcher = new Dispatcher();
        $settings   = new Registry(['live_site' => 'https://forum.example', 'sitename' => 'Forum']);
        $language   = $this->createStub(Language::class);
        $language->method('getTag')->willReturn('en-GB');
        $language->method('_')->willReturnArgument(0);
        $languages = $this->createStub(LanguageFactoryInterface::class);
        $languages->method('createLanguage')->willReturn($language);
        $application = $this->createStub(ConsoleApplication::class);
        $application->method('getDispatcher')->willReturn($dispatcher);
        $application->method('getConfig')->willReturn($settings);
        $application->method('get')->willReturnCallback(static fn ($name, $default = null) => $settings->get($name, $default));
        $application->method('getLanguage')->willReturn($language);

        $container = new Container();
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share(DispatcherInterface::class, static fn (): Dispatcher => $dispatcher);
        $container->share(LanguageFactoryInterface::class, static fn (): Stub => $languages);
        $container->share('config', static fn (): Registry => $settings);

        // Joomla sends HTML, without its layout around it.
        $mails         = new ComponentRecord(['option' => 'com_mails', 'enabled' => 1]);
        $mails->params = new Registry(['mail_style' => 'html', 'disable_htmllayout' => '0']);

        // No log of the forum: it needs a user and a session.
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['logModeration' => 0]);

        $components  = new ReflectionProperty(ComponentHelper::class, 'components');
        $instance    = new ReflectionProperty(KunenaConfig::class, 'instance');
        $plugins     = new ReflectionProperty(PluginHelper::class, 'plugins');
        $this->saved = [Factory::$application, Factory::$container, $components->getValue(), $instance->getValue(), $_SERVER['HTTP_HOST'] ?? null, $plugins->getValue()];

        $_SERVER['HTTP_HOST'] = 'forum.example';

        Factory::$application = $application;
        Factory::$container   = $container;
        $components->setValue(null, ['com_mails' => $mails]);
        $instance->setValue(null, $config);
        $plugins->setValue(null, []);
        Uri::reset();
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            [Factory::$application, Factory::$container, $components, $config, $host, $plugins] = $this->saved;
            (new ReflectionProperty(ComponentHelper::class, 'components'))->setValue(null, $components);
            (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, $plugins);
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);
            Uri::reset();

            if ($host === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $host;
            }
        }

        parent::tearDown();
    }

    private function template(string $htmlbody, string $language = ''): void
    {
        $this->insertRow('#__mail_templates', [
            'template_id' => 'com_kunena.test', 'extension' => 'com_kunena', 'language' => $language, 'subject' => '{SUBJECT}',
            'body'        => "Subject: {SUBJECT}\n{MESSAGE}", 'htmlbody' => $htmlbody, 'attachments' => '', 'params' => '{"tags":["subject","message"]}',
        ]);
    }

    private function send(): string
    {
        $mail = new class () extends Mail {
            public function send()
            {
                return true;
            }
        };

        $this->assertTrue(KunenaMailTemplate::send('com_kunena.test', 'en-GB', $mail, self::HTML, self::PLAIN, ['subject'], 'member@forum.example'));

        return $mail->Body;
    }

    public function testTheHtmlMadeFromTheTextEscapesTheMessage(): void
    {
        $this->template('');

        $body = $this->send();

        $this->assertStringContainsString('Subject: A &amp; B<br>', $body);
        $this->assertStringContainsString('Hello &lt;img src=x onerror=alert(1)&gt;<br>', $body);
        $this->assertStringNotContainsString('<img', $body);
    }

    public function testAHtmlBodyKeepsTheHtmlOfTheMessage(): void
    {
        $this->template('<p>{SUBJECT}</p>{MESSAGE}');

        $this->assertStringContainsString('<p>A &amp; B</p><b>Hello</b>', $this->send());
    }

    /**
     * The row of the language is the one which Joomla sends, also when only the other one has a html body.
     */
    public function testTheTemplateOfTheLanguageDecides(): void
    {
        $this->template('<p>{SUBJECT}</p>{MESSAGE}');
        $this->template('', 'en-GB');

        $this->assertStringNotContainsString('<img', $this->send());
    }
}
