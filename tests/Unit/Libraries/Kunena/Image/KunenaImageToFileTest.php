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
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A picture which is written again without a change of its size, as the tool "Optimize images" does: a PNG with a palette saved as WebP was an
 * empty file, and the transparent parts of a PNG became black. The tool then deletes the original.
 */
#[RequiresPhpExtension('gd')]
final class KunenaImageToFileTest extends UnitTestCase
{
    private array $files = [];

    protected function setUp(): void
    {
        $this->requireJoomla();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->files, is_file(...)));
    }

    /**
     * A PNG which is red on the left and transparent on the right.
     */
    private function png(bool $palette): string
    {
        $picture = $palette ? imagecreate(20, 10) : imagecreatetruecolor(20, 10);
        imagealphablending($picture, false);
        imagesavealpha($picture, true);
        $clear = imagecolorallocatealpha($picture, 0, 0, 0, 127);
        $red   = imagecolorallocate($picture, 255, 0, 0);

        if ($palette) {
            imagecolortransparent($picture, $clear);
        }

        imagefilledrectangle($picture, 0, 0, 19, 9, $clear);
        imagefilledrectangle($picture, 0, 0, 9, 9, $red);
        $this->files[] = $file = tempnam(sys_get_temp_dir(), 'kunena');
        imagepng($picture, $file);

        return $file;
    }

    #[TestWith([false, IMAGETYPE_PNG])]
    #[TestWith([false, IMAGETYPE_WEBP])]
    #[TestWith([true, IMAGETYPE_PNG])]
    #[TestWith([true, IMAGETYPE_WEBP])]
    public function testThePictureStaysAsItIs(bool $palette, int $type): void
    {
        $this->files[] = $file = tempnam(sys_get_temp_dir(), 'kunena');

        $this->assertTrue((new KunenaImage($this->png($palette)))->toFile($file, $type, ['quality' => $type === IMAGETYPE_PNG ? 9 : 82]));
        $this->assertSame([20, 10, $type], \array_slice(getimagesize($file) ?: [], 0, 3));

        $picture = imagecreatefromstring((string) file_get_contents($file));
        $colour  = static fn (int $x): array => imagecolorsforindex($picture, imagecolorat($picture, $x, 5));

        $this->assertSame(127, $colour(16)['alpha']);
        $this->assertSame(0, $colour(3)['alpha']);
        $this->assertGreaterThan(240, $colour(3)['red']);
    }
    /**
     * A PNG in true colour, one colour of which is transparent, without an alpha channel.
     */
    #[TestWith([IMAGETYPE_PNG])]
    #[TestWith([IMAGETYPE_WEBP])]
    public function testATransparentColourStaysTransparent(int $type): void
    {
        $this->files[] = $source = tempnam(sys_get_temp_dir(), 'kunena');
        $this->files[] = $file = tempnam(sys_get_temp_dir(), 'kunena');
        $picture       = imagecreatetruecolor(20, 10);
        imagefilledrectangle($picture, 0, 0, 19, 9, 0xFF00FF);
        imagefilledrectangle($picture, 0, 0, 9, 9, 0xFF0000);
        imagecolortransparent($picture, 0xFF00FF);
        imagepng($picture, $source);

        $this->assertTrue((new KunenaImage($source))->toFile($file, $type, ['quality' => $type === IMAGETYPE_PNG ? 9 : 82]));

        $picture = imagecreatefromstring((string) file_get_contents($file));
        $pixel   = imagecolorat($picture, 16, 5);
        $this->assertTrue($pixel === imagecolortransparent($picture) || imagecolorsforindex($picture, $pixel)['alpha'] === 127);
        $this->assertGreaterThan(240, imagecolorsforindex($picture, imagecolorat($picture, 3, 5))['red']);
    }
}
