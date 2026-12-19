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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Category;

use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryIcon;
use Kunena\Tests\Unit\UnitTestCase;
use RuntimeException;

/**
 * The image of a category: only a file which PHP received as an upload is taken.
 */
class KunenaCategoryIconTest extends UnitTestCase
{
    /**
     * A category which no forum has.
     */
    private const CATEGORY = 999999999;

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
}
