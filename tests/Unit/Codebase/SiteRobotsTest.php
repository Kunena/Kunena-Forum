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

namespace Kunena\Tests\Unit\Codebase;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The option "Robots" of the site is in the global configuration, which the application gives. The component com_config has no such
 * parameter: a site with "noindex" had "index, follow" on the statistics, the recent posts and the misc pages.
 */
class SiteRobotsTest extends UnitTestCase
{
    public function testTheRobotsAreNotReadFromTheParametersOfAComponent(): void
    {
        $wrong = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(Files::path('src'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "getParams('com_config')")) {
                $wrong[] = $file->getPathname();
            }
        }

        $this->assertSame([], $wrong);
    }
}
