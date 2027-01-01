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

use Kunena\Forum\Libraries\Image\KunenaImageHelper;
use Kunena\Forum\Libraries\Path\KunenaPath;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The sizes of a picture (the sizes of an avatar) are turned as the camera held it: the picture made smaller loses the orientation
 * of the camera, so the avatar of a photo taken upright was lying on its side in every size (the original, shown by the browser
 * with its orientation, was upright).
 */
final class KunenaImageHelperOrientationTest extends UnitTestCase
{
    private string $folder = '';

    private mixed $tmpdir = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\function_exists('exif_read_data')) {
            $this->markTestSkipped('PHP has no exif.');
        }

        $this->folder = sys_get_temp_dir() . '/kunena-version-' . bin2hex(random_bytes(4));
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

    public function testTheSizeOfAnUprightPhotoIsUpright(): void
    {
        // A photo of 80 x 40 pixels which the camera held upright (EXIF orientation 6: turn it by 90 degrees to show it).
        $source = $this->folder . '/photo.jpg';
        $picture = imagecreatetruecolor(80, 40);
        ob_start();
        imagejpeg($picture, null, 90);
        $jpeg = (string) ob_get_clean();

        $tiff = 'II*' . "\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, 6, 0) . pack('V', 0);
        $app1 = "Exif\0\0" . $tiff;
        file_put_contents($source, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', \strlen($app1) + 2) . $app1 . substr($jpeg, 2));

        $this->assertSame(6, exif_read_data($source)['Orientation'] ?? null, 'The orientation of the camera is in the photo.');

        $this->assertTrue(KunenaImageHelper::version($source, $this->folder, 'size.jpg', 20, 20));

        [$width, $height] = getimagesize($this->folder . '/size.jpg');
        $this->assertLessThan($height, $width, 'Upright: higher than wide.');
    }
}
