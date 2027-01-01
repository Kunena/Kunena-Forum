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

namespace Kunena\Tests\Unit\Codebase;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The smilies of a new forum have their order: all of them had 0, so the first drag in the list of the backend sent smilies which nobody
 * touched to the end of the list.
 */
final class PackageScriptSmiliesOrderTest extends UnitTestCase
{
    public function testEverySmileyHasItsPlace(): void
    {
        $code = Files::read('src/script.php');
        $code = substr($code, (int) strpos($code, 'INSERT INTO `#__kunena_smileys`'));
        $code = substr($code, 0, (int) strpos($code, '";'));
        preg_match_all("/\\(\\d+, '[^\n]*', '\\d+\\.png', [01](?:, (\\d+))?\\)/", $code, $rows);

        $this->assertStringContainsString('`emoticonbar`,`ordering`)', $code);
        $this->assertSame(range(1, 34), array_map(intval(...), $rows[1]));
    }
}
