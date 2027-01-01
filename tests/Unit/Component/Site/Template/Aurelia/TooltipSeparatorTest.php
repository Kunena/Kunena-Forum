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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The tooltips of Bootstrap show their whole text: the "::" between a title and a text, which the tooltips of an old Joomla split,
 * was shown ("Web site Name::Example: Kunena", "Published::Unpublish item").
 */
final class TooltipSeparatorTest extends UnitTestCase
{
    public function testNoTooltipShowsTheSeparatorOfOldTooltips(): void
    {
        $found = [];

        foreach (['src/site/template', 'src/site/src', 'src/admin/tmpl', 'src/admin/src'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path($folder))) as $file) {
                if ($file->getExtension() === 'php' && preg_match("/\\.\\s*'::'\\s*\\.\\s*(Text::|\\\$action)/", file_get_contents($file->getPathname()))) {
                    $found[] = $file->getFilename();
                }
            }
        }

        $this->assertSame([], $found);
    }
}
