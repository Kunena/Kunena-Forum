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

namespace Kunena\Tests\Unit\Libraries\Kunena\Image;

use Kunena\Forum\Libraries\Image\KunenaImage;
use Kunena\Forum\Libraries\Image\KunenaImageHelper;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The small copies of a picture (the sizes of an avatar).
 */
class KunenaImageHelperVersionTest extends UnitTestCase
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
            array_map('unlink', glob($this->folder . '/*') ?: []);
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
}
