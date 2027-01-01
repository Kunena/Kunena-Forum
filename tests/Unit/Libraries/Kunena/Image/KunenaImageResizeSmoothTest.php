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
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A picture made smaller is resampled, as the images of Joomla are: each pixel of the small picture took one pixel of the large
 * one (imagecopyresized), so the sizes of the avatars and the resized photos were jagged. The pictures with a transparent colour
 * of a palette keep the copy without resampling (KunenaImageResizePaletteTest).
 */
final class KunenaImageResizeSmoothTest extends UnitTestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function testAPictureMadeSmallerIsResampled(): void
    {
        $this->requireJoomla();

        // 40 x 40 of black and white stripes one pixel wide, made 4 x 4: each pixel of the small picture is an average (grey).
        $source = sys_get_temp_dir() . '/kunena-smooth-' . bin2hex(random_bytes(4)) . '.png';
        $result = $source . '.resized.png';
        $this->files = [$source, $result];

        $picture = imagecreatetruecolor(40, 40);
        $white   = imagecolorallocate($picture, 255, 255, 255);

        for ($x = 0; $x < 40; $x += 2) {
            imageline($picture, $x, 0, $x, 39, $white);
        }

        imagepng($picture, $source);

        $image = new KunenaImage($source);
        $image->resize(4, 4, false);
        $image->toFile($result, IMAGETYPE_PNG);

        $red = (imagecolorat(imagecreatefrompng($result), 1, 1) >> 16) & 0xFF;

        $this->assertGreaterThan(64, $red, 'Grey, not black.');
        $this->assertLessThan(192, $red, 'Grey, not white.');
    }
}
