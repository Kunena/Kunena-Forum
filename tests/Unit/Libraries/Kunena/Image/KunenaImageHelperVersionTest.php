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
use Kunena\Forum\Libraries\Image\KunenaImageHelper;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The small copies of a picture (the sizes of an avatar).
 */
final class KunenaImageHelperVersionTest extends UnitTestCase
{
    private string $folder = '';

    private mixed $tmpdir = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        $this->folder = sys_get_temp_dir() . '/kunena-size-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        file_put_contents($this->folder . '/index.html', '<html><body></body></html>');

        $tmpdir       = new ReflectionProperty(KunenaPath::class, 'tmpdir');
        $this->tmpdir = $tmpdir->getValue();
        $tmpdir->setValue(null, sys_get_temp_dir());
    }

    protected function tearDown(): void
    {
        if ($this->folder !== '') {
            array_map(unlink(...), glob($this->folder . '/*') ?: []);
            rmdir($this->folder);
            (new ReflectionProperty(KunenaPath::class, 'tmpdir'))->setValue(null, $this->tmpdir);
        }

        parent::tearDown();
    }

    private function smallCopy(int $width, int $height, int $maxWidth, int $maxHeight, bool $crop = false): array
    {
        imagepng(imagecreatetruecolor($width, $height), $this->folder . '/source.png');

        $this->assertTrue(KunenaImageHelper::version($this->folder . '/source.png', $this->folder, 'size.png', $maxWidth, $maxHeight, 70, KunenaImage::SCALE_INSIDE, $crop));

        return \array_slice(getimagesize($this->folder . '/size.png'), 0, 2);
    }

    /**
     * The short side was rounded to 0, an error of GD: every list with the avatar failed, for every visitor.
     */
    public function testAVeryWideOrTallPictureHasASize(): void
    {
        $this->assertSame([36, 1], $this->smallCopy(800, 10, 36, 36));
        $this->assertSame([1, 36], $this->smallCopy(10, 800, 36, 36));
    }

    /**
     * The whole picture was enlarged before it was cropped: 6000 x 10 to 259200 x 432 pixels, more than the memory of PHP.
     */
    public function testACroppedPictureFillsTheSizeAndNeedsNoMoreMemory(): void
    {
        $this->assertSame([100, 100], $this->smallCopy(400, 200, 100, 100, true));
        $this->assertSame([100, 100], $this->smallCopy(200, 400, 100, 100, true));
        $this->assertSame([100, 50], $this->smallCopy(300, 300, 100, 50, true), 'A square picture for a size which is not.');
        $this->assertSame([432, 432], $this->smallCopy(6000, 10, 432, 432, true));
    }

    /**
     * The middle of the picture is kept, and its transparent parts stay transparent.
     */
    public function testTheMiddleIsKeptWithItsTransparentParts(): void
    {
        // 300 x 100: the left third red, the middle transparent, the right third blue.
        $picture = imagecreatetruecolor(300, 100);
        imagealphablending($picture, false);
        imagesavealpha($picture, true);
        imagefilledrectangle($picture, 0, 0, 99, 99, imagecolorallocatealpha($picture, 255, 0, 0, 0));
        imagefilledrectangle($picture, 100, 0, 199, 99, imagecolorallocatealpha($picture, 0, 255, 0, 127));
        imagefilledrectangle($picture, 200, 0, 299, 99, imagecolorallocatealpha($picture, 0, 0, 255, 0));
        imagepng($picture, $this->folder . '/source.png');

        KunenaImageHelper::version($this->folder . '/source.png', $this->folder, 'size.png', 50, 50, 70, KunenaImage::SCALE_INSIDE, true);
        $size = imagecreatefrompng($this->folder . '/size.png');

        foreach ([5, 25, 45] as $x) {
            $this->assertSame(127, (imagecolorat($size, $x, 25) >> 24) & 0x7F);
        }
    }
}
