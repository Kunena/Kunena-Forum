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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * data-kd-confirm is asked by kunena-tools.js, which only the pages of the tools and of the topics load. The page of a Git install had it
 * without the script: "Update" changed the database at the first click, without the question about a backup.
 */
final class ConfirmScriptTest extends UnitTestCase
{
    public function testOnlyThePagesWithTheScriptUseIt(): void
    {
        $views = [];

        foreach (glob(Files::path('src/admin/tmpl') . '/*/*.php') as $file) {
            if (str_contains(file_get_contents($file), 'data-kd-confirm')) {
                $views[basename(\dirname($file))] = true;
            }
        }

        $this->assertSame([], array_diff(array_keys($views), ['tools', 'topics', 'topic']));
        $this->assertStringContainsString('data-kunena-confirm="', Files::read('src/admin/tmpl/install/default.php'));
    }
}
