<?php

/**
 * Kunena Package
 *
 * @package        Kunena.Tests
 * @subpackage     Unit
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Component\Site\Template;

use FilesystemIterator;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * HTMLHelper::_('dropdown.init') of Joomla prints a script which needs jQuery, which Kunena does not load: "jQuery is not defined" in
 * the console. The dropdowns work by data-bs-toggle. The helper also loaded all scripts of Bootstrap: a layout loads the one it uses.
 */
final class BootstrapScriptsTest extends UnitTestCase
{
    /** The templates of Kunena: a template of somebody else can be in the folder of a development site. */
    private const array TEMPLATES = ['agora', 'aurelia', 'system'];

    public function testNoLayoutCallsTheDropdownHelperWhichNeedsJquery(): void
    {
        $this->assertSame([], $this->filesWith('~[\'"]dropdown\.init[\'"]~i'));
    }

    /** The template loads the scripts of the dropdowns and the collapses for every page, but not the one of the tabs. */
    public function testALayoutWithTabsLoadsTheirScript(): void
    {
        $tabs = $this->filesWith('~data-bs-toggle="tab"~');

        $this->assertContains('aurelia/layouts/category/manage/default.php', $tabs);
        $this->assertSame([], array_values(array_diff($tabs, $this->filesWith('~HTMLHelper::_\(\'bootstrap\.tab\'\)~'))));
    }

    /**
     * @return  string[]  The PHP files of the templates with the pattern in a line of code (not a comment).
     */
    private function filesWith(string $pattern): array
    {
        $root  = \dirname(__DIR__, 5) . '/src/site/template';
        $found = [];

        foreach (self::TEMPLATES as $template) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$template}", FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $lines = preg_grep('~^\s*(?:\*|//|/\*|#)~', file($file->getPathname()), PREG_GREP_INVERT);

                if (preg_grep($pattern, $lines)) {
                    $found[] = str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1));
                }
            }
        }

        sort($found);

        return $found;
    }
}
