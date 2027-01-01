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

namespace Kunena\Tests\Unit\Libraries\Kunena\Attachment;

use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A file which was put into the text and taken out again is in the list of the files of the post. With its name elsewhere in the text (two
 * pictures of the clipboard are both image.png, a sentence names the file) it was shown nowhere.
 */
final class KunenaAttachmentInTextTest extends UnitTestCase
{
    public static function texts(): array
    {
        return [
            'its tag'                          => ['a [attachment=6]image.png[/attachment]', true],
            'the tag of another file'          => ['a [attachment=5]image.png[/attachment]', false],
            'a sentence with the name'         => ['See image.png', false],
            'a longer name'                    => ['[attachment=5]my-image.png[/attachment]', false],
            'an old tag with the name'         => ['a [attachment]image.png[/attachment]', true],
            'an old tag with the name on disk' => ['a [attachment]image_2.png[/attachment]', true],
            'the address of the file'          => ['[img]https://example.org/media/kunena/attachments/42/image_2.png[/img]', true],
            'no text'                          => ['', false],
        ];
    }

    #[DataProvider('texts')]
    public function testTheFileIsInTheTextOnlyWithItsTag(string $text, bool $expected): void
    {
        $this->requireJoomla();

        $message          = $this->createStub(KunenaMessage::class);
        $message->message = $text;
        $attachment       = $this->createPartialMock(KunenaAttachment::class, ['getMessage']);
        $attachment->expects($this->once())->method('getMessage')->willReturn($message);
        [$attachment->id, $attachment->inline, $attachment->protected]            = [6, 1, 0];
        [$attachment->filename, $attachment->filename_real, $attachment->folder] = ['image_2.png', 'image.png', 'media/kunena/attachments/42'];

        $this->assertSame($expected, $attachment->isInText());
    }
}
