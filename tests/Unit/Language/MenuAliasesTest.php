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

namespace Kunena\Tests\Unit\Language;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The items of the menu of the forum have an alias of their own in each language: Joomla refuses a second item with the same alias, and
 * Tools > Restore Kunena Menu stopped there.
 */
final class MenuAliasesTest extends UnitTestCase
{
    public function testTheAliasesOfALanguageAreDifferent(): void
    {
        $double = [];

        foreach (glob(Files::path('src/admin/language') . '/*/com_kunena.install.ini') as $file) {
            preg_match_all('/^COM_KUNENA_MENU_(?!FORUM_)\w+_ALIAS\s*=\s*"(.*)"/m', (string) file_get_contents($file), $matches);
            $aliases = array_map(static fn (string $alias): string => mb_strtolower(trim($alias)), $matches[1]);

            if (\count($aliases) !== \count(array_unique($aliases))) {
                $double[] = basename(\dirname($file));
            }
        }

        $this->assertSame([], $double);
    }
}
