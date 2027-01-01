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

namespace Kunena\Tests\Unit\Libraries\Kunena\Image;

use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * An animated picture which is larger than the limits was made smaller by the upload, and was a still one then. A GIF of a member lost its
 * animation without a word.
 */
final class KunenaImageAnimatedTest extends UnitTestCase
{
    private function animated(string $data): bool
    {
        $file = tempnam(sys_get_temp_dir(), 'kunena');

        try {
            file_put_contents($file, $data);

            return KunenaImage::isAnimated($file);
        } finally {
            unlink($file);
        }
    }

    public function testAnAnimatedPictureIsKnown(): void
    {
        $this->requireJoomla();
        $this->assertTrue(method_exists(KunenaImage::class, 'isAnimated'));

        // A header with two colours, and a picture of one point with a "," (the mark of a picture) in its data.
        $header  = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x2C\x2C\x2C\xFF\xFF\xFF";
        $control = "\x21\xF9\x04\x00\x0A\x00\x00\x00";
        $picture = "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x03\x2C\x2C\x01\x00";
        $colours = "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x80\x2C\x2C\x2C\xFF\xFF\xFF\x02\x02\x44\x01\x00";

        $this->assertFalse($this->animated($header . $control . $picture . "\x3B"));
        $this->assertTrue($this->animated($header . $control . $picture . $control . $picture . "\x3B"));
        $this->assertTrue($this->animated($header . $colours . $colours . "\x3B"), 'With colours of their own.');
        $this->assertFalse($this->animated($header . $colours), 'Cut off.');
        $this->assertFalse($this->animated('GIF89a'));
        $this->assertFalse($this->animated(''));

        $part = static fn (string $type, string $data): string => pack('N', \strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $png  = "\x89PNG\r\n\x1a\n" . $part('IHDR', str_repeat("\0", 13));

        $this->assertTrue($this->animated($png . $part('acTL', pack('NN', 2, 0)) . $part('IDAT', 'x')));
        $this->assertFalse($this->animated($png . $part('IDAT', 'acTL')));
        $this->assertTrue($this->animated("RIFF\x20\0\0\0WEBPVP8X\x0A\0\0\0\x02\0\0\0"));
        $this->assertFalse($this->animated("RIFF\x20\0\0\0WEBPVP8X\x0A\0\0\0\x10\0\0\0"));

        // An AVIF: its kind, or one of the others it names. What follows its first part does not count.
        $this->assertTrue($this->animated("\0\0\0\x18ftypavis\0\0\0\0avifmif1"));
        $this->assertTrue($this->animated("\0\0\0\x18ftypavif\0\0\0\0mif1avis"));
        $this->assertFalse($this->animated("\0\0\0\x18ftypavif\0\0\0\0mif1miafavis"));
    }

    public function testTheUploadsLeaveItAsItIs(): void
    {
        $this->assertStringContainsString('!KunenaImage::isAnimated($uploadFile)', Files::read('src/site/src/Controllers/Topic/TopicAttachmentsTrait.php'));
        $this->assertStringContainsString('!KunenaImage::isAnimated($stored)', Files::read('src/libraries/kunena/src/Attachment/KunenaAttachment.php'));
    }
}
