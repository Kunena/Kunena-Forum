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

namespace Kunena\Tests\Unit\Plugin\Kunena\Joomla;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A secondary group which is none, or the same as the primary one, gives no access: with its default "with the child groups" the child
 * groups of the primary group could read the category. (The rule of the users of a topic has it already.)
 */
class SecondaryGroupTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testTheSameGroupTwiceIsOneGroup(): void
    {
        $code = self::method('plugins/plg_kunena_joomla/src/Helper/KunenaAccessJoomla.php', 'authoriseCategories');

        $this->assertMatchesRegularExpression('/\$adminAccess = \$category->adminAccess > 0 && \$category->adminAccess != \$category->pubAccess\s+&& /', $code);
    }
}
