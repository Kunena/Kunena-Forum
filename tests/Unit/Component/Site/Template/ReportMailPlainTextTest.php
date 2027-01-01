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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Closure;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;

/**
 * The mail of a report to the moderators had its HTML only. A mail without a plain text is a sign of spam for the mail servers, and a
 * report, which has the text of the reported post, was refused as spam (#9074). The text is sent next to the HTML.
 */
final class ReportMailPlainTextTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getLanguage')->willReturn($language);
        // KunenaRoute looks for the menu of the site when it is loaded, but not on the command line.
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'cli');
        $application->method('get')->willReturnCallback(static fn ($name, $default = null) => $name === 'live_site' ? 'https://forum.example' : $default);

        $config = new ReflectionProperty(KunenaConfig::class, 'instance');
        $uris   = new ReflectionProperty(Uri::class, 'instances');

        $this->saved = [Factory::$application, Factory::$language, $config->getValue(), $uris->getValue()];

        // The address of the request, which the command line does not have.
        $uris->setValue(null, ['SERVER' => new Uri('https://forum.example/index.php')] + $uris->getValue());

        Factory::$application = $application;
        Factory::$language    = $language;
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            [Factory::$application, Factory::$language, $config, $uris] = $this->saved;
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);
            (new ReflectionProperty(Uri::class, 'instances'))->setValue(null, $uris);
        }
    }

    public static function templates(): array
    {
        return ['aurelia' => ['aurelia'], 'system' => ['system']];
    }

    /**
     * The mail which the layout of a template makes, as it goes to the mail server.
     */
    private function mail(string $template, int $plainEmail): string
    {
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['plainEmail' => $plainEmail, 'boardTitle' => 'Forum', 'emailHeader' => '']);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);

        $message = new class () {
            public function getAuthor(): object
            {
                return (object) ['username' => 'spammer', 'name' => 'Sam'];
            }

            public function getTopic(): object
            {
                return (object) ['subject' => 'Tom & Jerry'];
            }

            public function getUrl($category = null, $xhtml = true): string
            {
                return '/forum/topic/5?a=1&b=2';
            }

            public function displayField(string $field, $html = true): string
            {
                return $html ? '<strong>Buy</strong> this' : 'Buy this';
            }
        };

        $layout = new class ($message) {
            public Mail $mail;

            public object $me;

            public string $title = 'Spam';

            public string $content = 'Please look';

            public string $messageLink = '';

            public function __construct(public object $message)
            {
                $this->mail = new Mail();
                $this->me   = (object) ['username' => 'reporter', 'name' => 'Rita'];
            }

            public function text(string $key): string
            {
                return $key;
            }

            public function escape(string $text): string
            {
                return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
            }
        };

        $file   = Files::path('src/site/template/' . $template . '/layouts/email/report/default.php');
        $render = function () use ($file): void {
            include $file;
        };

        ob_start();

        try {
            Closure::bind($render, $layout, $layout::class)();
        } finally {
            $body = (string) ob_get_clean();
        }

        $layout->mail->setSender(['forum@example.com', 'Forum']);
        $layout->mail->addRecipient('moderator@example.com');
        $layout->mail->setBody(trim($body));
        $this->assertTrue($layout->mail->preSend());

        return $layout->mail->getSentMIMEMessage();
    }

    /**
     * The decoded parts of a mail, by their type.
     */
    private static function parts(string $mail): array
    {
        $parts = [];

        preg_match_all('~Content-Type: (text/\w+)[^\n]*\n(?:[\w-]+:[^\n]*\n)*\r?\n(.*?)(?=\r?\n--|\z)~s', $mail, $found, PREG_SET_ORDER);

        foreach ($found as [$all, $type, $text]) {
            $parts[$type] = str_contains($all, 'base64') ? base64_decode($text) : quoted_printable_decode($text);
        }

        return $parts;
    }

    #[DataProvider('templates')]
    public function testTheHtmlMailHasAPlainTextToo(string $template): void
    {
        $mail  = $this->mail($template, 0);
        $parts = self::parts($mail);

        $this->assertStringContainsString('Content-Type: multipart/alternative', $mail);
        $this->assertSame(['text/plain', 'text/html'], array_keys($parts));
        $this->assertStringContainsString('<strong>Buy</strong> this', $parts['text/html']);

        foreach (['reporter (Rita)', 'Spam', 'Please look', 'spammer (Sam)', 'Tom & Jerry', 'Buy this', 'https://forum.example/forum/topic/5?a=1&b=2'] as $text) {
            $this->assertStringContainsString($text, $parts['text/plain']);
        }

        $this->assertSame(strip_tags($parts['text/plain']), $parts['text/plain'], 'No HTML in the text.');
    }

    /**
     * The setting "Plain text e-mails" of the forum: the text only, as before.
     */
    #[DataProvider('templates')]
    public function testThePlainMailIsTextOnly(string $template): void
    {
        $mail = $this->mail($template, 1);

        $this->assertStringNotContainsString('multipart/alternative', $mail);
        $this->assertStringNotContainsString('text/html', $mail);
        $this->assertStringContainsString('Please look', $mail);
    }
}
