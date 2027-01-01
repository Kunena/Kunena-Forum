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

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The links of the backend to the forum are escaped once. Route::link() escapes the address itself unless it is told not to: escaped again
 * it was "index.php?option=com_kunena&amp;amp;view=topic" on a site without search engine friendly addresses, and opened another page.
 */
final class SiteLinksEscapedOnceTest extends UnitTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function layouts(): array
    {
        $layouts = [];
        $root    = Files::path('src/admin/tmpl');

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "Route::link('site'")) {
                $layouts[substr(strtr($file->getPathname(), '\\', '/'), \strlen(strtr($root, '\\', '/')) + 1)] = [$file->getPathname()];
            }
        }

        return $layouts;
    }

    #[DataProvider('layouts')]
    public function testTheAddressIsNotEscapedByTheRouter(string $file): void
    {
        $source = (string) file_get_contents($file);

        // The arguments up to the closing bracket, with the brackets in them.
        $calls = preg_match_all('/Route::link(\((?:[^()]++|(?1))*\))/', $source, $found);

        $this->assertGreaterThan(0, $calls);

        foreach ($found[1] as $arguments) {
            $this->assertStringEndsWith(', false)', $arguments);
        }

        // The layout escapes it.
        $this->assertStringContainsString('href="<?php echo $this->escape(', $source);
    }
}
