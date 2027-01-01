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

namespace Kunena\Tests\Unit\Component\Administrator;

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Each right which the forum asks of com_kunena can be given in its permissions: "Configure Options Only" opens the configuration, but was
 * not in the list.
 */
final class AccessActionsTest extends UnitTestCase
{
    public function testTheRightsWhichAreAskedAreInThePermissions(): void
    {
        $asked = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/admin'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                preg_match_all("/authorise\('(core\.[a-z.]+)', 'com_kunena'\)/", (string) file_get_contents($file->getPathname()), $matches);
                $asked = array_merge($asked, $matches[1]);
            }
        }

        $this->assertContains('core.options', $asked);

        $actions = [];

        foreach (simplexml_load_string(Files::read('src/admin/access.xml'))->xpath('//action') as $action) {
            $actions[] = (string) $action['name'];
        }

        $this->assertSame([], array_values(array_diff(array_unique($asked), $actions)));
    }
}
