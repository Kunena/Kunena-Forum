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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use stdClass;

/**
 * An attachment in the text which is hidden from the guests shows a guest the note, not the name of the file: with the name (and the id
 * of the author) he had the address of the file.
 */
final class KunenaBBCodeAttachmentGuestTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        \defined('KPATH_MEDIA') || \define('KPATH_MEDIA', JPATH_ROOT . '/media/kunena');
        \defined('KURL_MEDIA') || \define('KURL_MEDIA', '/media/kunena');

        class_exists(KunenaBBCode::class);

        foreach ([[KunenaConfig::class, 'instance'], [KunenaAttachmentHelper::class, '_instances'], [KunenaTemplate::class, '_instances'], [Factory::class, 'application'], [Factory::class, 'language']] as [$class, $name]) {
            $property      = new ReflectionProperty($class, $name);
            $this->saved[] = [$property, $property->getValue()];
        }

        (new ReflectionProperty(KunenaAttachmentHelper::class, '_instances'))->setValue(null, [
            5 => self::bare(KunenaAttachment::class, ['id' => 5, '_exists' => true, 'mesid' => 1, 'userid' => 57, 'filetype' => 'image/png']),
            6 => self::bare(KunenaAttachment::class, ['id' => 6, '_exists' => true, 'mesid' => 1, 'userid' => 57, 'filetype' => 'application/pdf']),
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as [$property, $value]) {
            $property->setValue(null, $value);
        }
    }

    private function show(string $tag, string $content, bool $guest, int $images, int $files, array|int $attachments = [], array $parent = [], string $method = 'DoAttachment'): string
    {
        $config = self::bare(KunenaConfig::class, ['config' => ['showImgForGuest' => $images, 'showFileForGuest' => $files, 'template' => 'aurelia', 'debug' => 0]]);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $config);

        $user     = self::bare(User::class, ['id' => $guest ? 0 : 7, 'guest' => (int) $guest]);
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $app = $this->createStub(CMSApplication::class);
        $app->method('getIdentity')->willReturn($user);
        $app->method('getLanguage')->willReturn($language);
        $app->method('getInput')->willReturn(new Input([]));
        Factory::$application = $app;
        Factory::$language    = $language;

        $template = $this->createStub(KunenaTemplate::class);
        $template->method('getTemplatePaths')->willReturnCallback(static fn (string $path): array => [
            Files::path('src/site/template/aurelia/' . $path), Files::path('src/site/template/system/' . $path),
        ]);
        (new ReflectionProperty(KunenaTemplate::class, '_instances'))->setValue(null, ['aurelia' => $template]);

        $parser                      = self::bare(KunenaBBCode::class, ['escape_content' => true]);
        $parser->context             = null;
        $parser->parent              = new stdClass();
        $parser->parent->attachments = $attachments;

        foreach ($parent as $key => $value) {
            $parser->parent->{$key} = $value;
        }

        return (string) self::bare(KunenaBBCodeLibrary::class, ['config' => $config])
            ->{$method}($parser, BBCode::BBCODE_OUTPUT, 'attachment', $tag, [], $content);
    }

    public static function hidden(): array
    {
        return [
            'a file'                     => ['6', 'secret.pdf', 1, 0, 'HIDEFILE'],
            'an image'                   => ['5', 'secret.png', 0, 1, 'HIDEIMG'],
            'an image with another name' => ['5', 'secret', 0, 1, 'HIDEIMG'],
        ];
    }

    #[DataProvider('hidden')]
    public function testAGuestGetsTheNote(string $id, string $name, int $images, int $files, string $note): void
    {
        $html = $this->show($id, $name, true, $images, $files);

        $this->assertStringNotContainsString('secret', $html);
        $this->assertStringContainsString('COM_KUNENA_SHOWIMGFORGUEST_' . $note, $html);
    }

    public function testATagWithoutANumberInAMessageWithAnotherFile(): void
    {
        $other = $this->createStub(KunenaAttachment::class);
        $other->method('getFilename')->willReturn('own.png');

        $html = $this->show('', 'secret.pdf', true, 1, 0, [9 => $other]);

        $this->assertStringNotContainsString('secret', $html);
        $this->assertStringContainsString('HIDEFILE', $html);
    }

    /**
     * The tag in a quote of another message, as before: its text.
     */
    public function testTheOtherReadersGetTheText(): void
    {
        $this->assertSame('name.pdf', $this->show('6', 'name.pdf', false, 0, 0));
        $this->assertSame('name.pdf', $this->show('6', 'name.pdf', true, 0, 1));
        $this->assertSame('name.png', $this->show('5', 'name.png', true, 1, 0));
    }

    /**
     * The text of a private part is shown with the private message as its parent, whose attachments are a number (the column of the
     * count), not a list: an empty tag took the first file of that number, a TypeError, and the message was an error for its readers.
     * Without a list the tag gives nothing, as in a message without files.
     */
    public function testATagInAPrivatePartWithoutAList(): void
    {
        $this->assertSame('', $this->show('', '', false, 1, 1, 2));
        $this->assertSame('', $this->show('', 'name.pdf', false, 1, 1, 2));
    }

    /**
     * In an activity stream (forceMinimal, the add-on of JomSocial) a tag with the name of a file which the message has not: the
     * minimal output asked the missing attachment whether it is an image, an Error, and the stream did not show. Its text, as on the
     * page of the topic.
     */
    public function testANameWhichIsNoFileOfTheMessageInAnActivityStream(): void
    {
        $other = $this->createStub(KunenaAttachment::class);
        $other->method('getFilename')->willReturn('own.png');

        $this->assertSame('missing.pdf', $this->show('', 'missing.pdf', false, 1, 1, [9 => $other], ['forceMinimal' => true]));
    }

    /**
     * The text of the tag comes from the parser as HTML: it was escaped once more, and the reader saw &amp;.
     */
    public function testTheTextIsEscapedOnce(): void
    {
        $name = 'Tom&#039;s &amp; co.pdf';

        $this->assertSame($name, $this->show('6', $name, false, 1, 1));
        $this->assertSame($name, $this->show('', $name, false, 1, 1, [9 => $this->createStub(KunenaAttachment::class)]));
    }
    /**
     * The private part of a message has the number of its files, not a list: a [file] of an old message in it went through that number
     * (a warning of PHP on the page).
     */
    public function testAnOldFileInAPrivatePartGivesNoWarning(): void
    {
        $warnings = [];
        set_error_handler(static function (int $code, string $text) use (&$warnings): bool {
            $warnings[] = $text;

            return true;
        }, E_WARNING);

        try {
            $this->show('', 'old.pdf', false, 1, 1, 2, [], 'DoFile');
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
    }
}
