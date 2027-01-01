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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Category;

use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryIcon;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RuntimeException;

/**
 * The image of a category: only a file which PHP received as an upload is taken.
 */
final class KunenaCategoryIconTest extends UnitTestCase
{
    /**
     * A category which no forum has.
     */
    private const int CATEGORY = 999999999;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();
    }

    public function testACategoryWithoutAnImageShowsNone(): void
    {
        $this->assertNull(KunenaCategoryIcon::getUrl(self::CATEGORY));
        $this->assertSame('', KunenaCategoryIcon::getImage(self::CATEGORY));
    }

    public function testAFormWithoutAFileChangesNothing(): void
    {
        KunenaCategoryIcon::save(self::CATEGORY, []);
        KunenaCategoryIcon::save(self::CATEGORY, ['error' => UPLOAD_ERR_NO_FILE, 'tmp_name' => '']);

        $this->assertNull(KunenaCategoryIcon::getUrl(self::CATEGORY));
    }

    public function testAFileWhichIsNoUploadIsRefused(): void
    {
        $this->expectException(RuntimeException::class);

        // A path in the request: any file which the server can read.
        KunenaCategoryIcon::save(self::CATEGORY, ['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__, 'size' => 10]);
    }

    public function testAnUploadWhichFailedIsRefused(): void
    {
        $this->expectException(RuntimeException::class);

        KunenaCategoryIcon::save(self::CATEGORY, ['error' => UPLOAD_ERR_PARTIAL, 'tmp_name' => '']);
    }

    /**
     * "Save as Copy" of a category: the form showed the image, and the copy had none.
     */
    public function testTheCopyOfACategoryHasItsImage(): void
    {
        $icons = new class () extends KunenaCategoryIcon {
            public static string $path = '';

            protected static function folder(): string
            {
                return self::$path;
            }
        };
        $icons::$path = sys_get_temp_dir() . '/kunena-icons-' . bin2hex(random_bytes(4));
        mkdir($icons::$path);
        file_put_contents($icons::$path . '/icon_3.webp', 'image');

        try {
            $icons::copy(3, 7);
            $icons::copy(4, 8);
            $this->assertSame(['icon_3.webp', 'icon_7.webp'], array_map(basename(...), glob($icons::$path . '/*')));
        } finally {
            array_map(unlink(...), glob($icons::$path . '/*'));
            rmdir($icons::$path);
        }

        // The save of the form does it before the changes of the image in the form.
        $source = Files::read('src/admin/src/Controller/CategoryController.php');
        $this->assertLessThan(strpos($source, "getInt('icon_image_remove', 0)"), strpos($source, 'KunenaCategoryIcon::copy($original, (int) $category->id)'));
        $this->assertStringContainsString('if ($original && $original !== (int) $category->id) {', $source);
    }
}
