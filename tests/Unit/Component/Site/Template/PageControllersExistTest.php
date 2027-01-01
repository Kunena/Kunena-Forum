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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every controller which a page or a layout of the templates runs ($this->execute(), $this->subRequest()) exists: the page of who
 * is online ran "Statistics/WhoIsOnline", which has no controller, so its address was the error "The page does not exist" (404).
 * The class is built as KunenaRequest::factory() builds it, from the path and "/Display".
 */
final class PageControllersExistTest extends UnitTestCase
{
    public function testEveryControllerOfTheTemplatesExists(): void
    {
        $root    = \dirname(__DIR__, 5) . '/src/site/template';
        $missing = [];
        $count   = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all("/->(?:execute|subRequest)\('([A-Za-z0-9\/]+)'/", (string) file_get_contents($file->getPathname()), $m);

            foreach ($m[1] as $path) {
                $count++;
                $words = explode(' ', ucwords(strtolower(trim(preg_replace('/[^a-z0-9_]+/i', ' ', $path . '/Display')))));
                $sub   = \count($words) === 4 ? $words[2] . '\\' : '';
                $class = 'Kunena\\Forum\\Site\\Controller\\' . $words[0] . '\\' . $words[1] . '\\' . $sub . implode('', $words);

                if (!class_exists($class)) {
                    $missing[] = $path . ' (' . substr($file->getPathname(), \strlen($root) + 1) . ')';
                }
            }
        }

        $this->assertGreaterThan(20, $count, 'The controllers of the templates are found.');
        $this->assertSame([], $missing);
    }
}
