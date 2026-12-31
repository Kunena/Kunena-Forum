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

namespace Kunena\Tests\Unit\Access;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * An access plugin gives no category which is unpublished or in an unpublished section.
 */
class UnpublishedSectionTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testThePluginChoosesAmongTheVisibleCategories(): void
    {
        $code = self::method('libraries/kunena/src/Access/KunenaAccess.php', 'getAllowedCategories');

        $this->assertStringContainsString('array_intersect_key($access->authoriseCategories($id, $categories), $visible)', $code);
        $this->assertGreaterThan(strpos($code, 'unset($categories[$category->id]);'), strpos($code, '$visible = $categories;'));
    }
}
