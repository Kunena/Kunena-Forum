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
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The orientation of the camera is read from a JPEG only: on a PNG (a GIF, a WebP) the upload which resizes the picture gave the
 * warning "File not supported", which, shown, broke the answer of the upload. Without the extension exif of PHP (Joomla does not
 * need it) the picture is not turned, and not refused: every picture which the server had to resize was refused.
 */
final class KunenaImageOrientationTest extends UnitTestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function testAPngGivesNoWarning(): void
    {
        $this->requireJoomla();

        if (!\function_exists('exif_read_data')) {
            $this->markTestSkipped('PHP has no exif.');
        }

        $source        = sys_get_temp_dir() . '/kunena-orientation-' . bin2hex(random_bytes(4)) . '.png';
        $this->files[] = $source;
        imagepng(imagecreatetruecolor(20, 10), $source);

        $warnings = [];
        set_error_handler(static function (int $level, string $text) use (&$warnings): bool {
            $warnings[] = $text;

            return true;
        });

        try {
            (new KunenaImage($source))->correctImageOrientation();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
    }

    /**
     * The sizes of a photo after it was turned: one of 90 x 125 which the camera held upright is 125 x 90 and fits in 160 x 120. It was "too
     * large" and enlarged to 160 x 115, and so was a small picture with too many bytes.
     */
    #[TestWith([90, 125, 6, 160, 120, [125, 90]])]
    #[TestWith([90, 125, 1, 160, 120, [86, 120]])]
    #[TestWith([300, 100, 6, 0, 150, [50, 150]])]
    #[TestWith([30, 20, 1, 80, 80, [30, 20]])]
    #[TestWith([30, 20, 1, 0, 0, [30, 20]])]
    public function testAPictureWhichFitsIsNotEnlarged(int $width, int $height, int $orientation, int $maxWidth, int $maxHeight, array $expected): void
    {
        $this->requireJoomla();

        if (!\function_exists('exif_read_data')) {
            $this->markTestSkipped('PHP has no exif.');
        }

        $source        = sys_get_temp_dir() . '/kunena-orientation-' . bin2hex(random_bytes(4)) . '.jpg';
        $this->files[] = $source;
        imagejpeg(imagecreatetruecolor($width, $height), $source);
        // The orientation of the camera: one entry (0x0112, a short) behind the start of the picture.
        $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01" . pack('n', $orientation) . "\0\0\0\0\0\0";
        $jpeg = file_get_contents($source);
        file_put_contents($source, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', \strlen($exif) + 2) . $exif . substr($jpeg, 2));

        $image = new KunenaImage($source);
        $image->correctImageOrientation();
        $image->shrink($maxWidth, $maxHeight);

        $this->assertSame($expected, [$image->getWidth(), $image->getHeight()]);
    }

    /**
     * Both uploads (the editor, and the form without its script).
     */
    public function testTheUploadsOnlyMakeSmaller(): void
    {
        foreach (['src/site/src/Controllers/Topic/TopicAttachmentsTrait.php', 'src/libraries/kunena/src/Attachment/KunenaAttachment.php'] as $file) {
            $this->assertMatchesRegularExpression('/correctImageOrientation\(\);\s*\$image->shrink\(/', Files::read($file), $file);
        }
    }

    public function testWithoutExifThePictureIsNotRefused(): void
    {
        $source = Files::read('src/libraries/kunena/src/Image/KunenaImage.php');

        $this->assertStringContainsString("if (!\\function_exists('exif_read_data') || @exif_imagetype(\$this->getPath()) !== IMAGETYPE_JPEG) {\n            return;", str_replace("\r\n", "\n", $source));
        $this->assertStringNotContainsString('exif_read_data() method not available', $source);
    }
}
