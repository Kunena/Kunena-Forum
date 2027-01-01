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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * The tags of a new file get its number and its name after the length of the text was checked: a text of thousands of tags of one
 * file grew, and as the length of the saved text is allowed in an edit, it grew again with every edit, up to megabytes. The tags take
 * only the bytes which are left.
 */
final class KunenaMessageAttachmentTagsLengthTest extends UnitTestCase
{
    private mixed $application = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireJoomla();

        $this->application    = (new ReflectionProperty(Factory::class, 'application'))->getValue();
        Factory::$application = $this->createStub(CMSApplicationInterface::class);
    }

    protected function tearDown(): void
    {
        Factory::$application = $this->application;

        parent::tearDown();
    }

    public function testTheTagsHaveTheNamesOfTheFiles(): void
    {
        $this->assertSame(
            'See [attachment=12345]photo.jpg[/attachment] and [attachment=12346]map.png[/attachment]',
            $this->attach('See [attachment:1]photo.jpg[/attachment] and [attachment:2][/attachment]', [1 => [12345, 'photo.jpg'], 2 => [12346, 'map.png']]),
        );
    }

    public function testATagWithoutRoomForTheNameHasTheNumberOnly(): void
    {
        $text = str_repeat('a', KunenaMessage::MAX_LENGTH - 36);

        $this->assertSame(
            $text . '[attachment=12345][/attachment]',
            $this->attach($text . '[attachment:1]photo.jpg[/attachment]', [1 => [12345, str_repeat('n', 186) . '.jpg']]),
        );
    }

    public static function fullTexts(): array
    {
        $max  = KunenaMessage::MAX_LENGTH;
        $tags = static fn (int $bytes, string $tag): string => str_pad(str_repeat($tag, intdiv($bytes, \strlen($tag))), $bytes, 'a');
        $name = str_repeat('n', 186) . '.jpg';

        // text, files (the number in the tag => [id, name])
        return [
            'a long name'                        => [$tags($max, '[attachment:7][/attachment]'), [7 => [7, $name]]],
            'a number with more digits'          => [$tags($max, '[attachment:1][/attachment]'), [1 => [12345, '']]],
            'a long name and a longer number'    => [$tags($max, '[attachment:1][/attachment]'), [1 => [1234567890, $name]]],
            'some room left'                     => [$tags($max - 1000, '[attachment:1][/attachment]'), [1 => [12345, $name]]],
            'several files'                      => [$tags($max, '[attachment:1][/attachment][attachment:2][/attachment]'), [1 => [12345, $name], 2 => [12346, $name]]],
            'a name which is the tag of another' => [$tags($max, '[attachment:1][/attachment]'), [1 => [12345, '[attachment:2]'], 2 => [12346, $name]]],
            'spaces around it, which are cut'    => [str_repeat(' ', 2000000) . $tags($max, '[attachment:1][/attachment]') . str_repeat("\n", 2000000), [1 => [12345, $name]]],
            'a message of before the maximum'    => [$tags(1000000, '[attachment:1][/attachment]'), [1 => [12345, $name]]],
        ];
    }

    /**
     * Not longer than the maximum, or than the text was when it was longer already: an edit may have the length of the saved text.
     */
    #[DataProvider('fullTexts')]
    public function testTheTagsDoNotMakeTheTextLongerThanItMayBe(string $text, array $files): void
    {
        $saved = $this->attach($text, $files);

        $this->assertLessThanOrEqual(max(KunenaMessage::MAX_LENGTH, \strlen(trim($text))), \strlen($saved));
        $this->assertStringContainsString('[attachment=' . reset($files)[0] . ']', $saved);
        $this->assertStringNotContainsString('[attachment:', $saved);
    }

    /**
     * The text of a message after the new files were added to it.
     *
     * @param   string  $text   The text.
     * @param   array   $files  The number in the tag => the id and the name of the file.
     */
    private function attach(string $text, array $files): string
    {
        $attachments = [];

        foreach ($files as $tmpid => [$id, $filename]) {
            $attachment = $this->createPartialMock(KunenaAttachment::class, ['exists', 'save', 'IsImage']);
            $attachment->method('exists')->willReturn(true);
            $attachment->method('IsImage')->willReturn(true);
            $attachment->expects($this->once())->method('save')->willReturn(true);
            $attachment->id       = $id;
            $attachment->mesid    = 0;
            $attachment->filename = $filename;
            $attachments[$tmpid]  = $attachment;
        }

        $category = $this->createStub(KunenaCategory::class);
        $category->method('tryAuthorise')->willReturn(null);

        $message = $this->createPartialMock(KunenaMessage::class, ['getCategory']);
        $message->expects($this->exactly(\count($files)))->method('getCategory')->willReturn($category);

        foreach (
            [
            'id'               => 10,
            'message'          => $text,
            '_config'          => self::bare(KunenaConfig::class, ['config' => ['attachmentLimit' => 0]]),
            '_topic'           => self::bare(KunenaTopic::class, ['attachments' => 0]),
            '_attachments_add' => $attachments,
            '_attachments_del' => [],
            ] as $name => $value
        ) {
            (new ReflectionProperty(KunenaMessage::class, $name))->setValue($message, $value);
        }

        self::invoke($message, 'updateAttachments');

        return $message->message;
    }
}
