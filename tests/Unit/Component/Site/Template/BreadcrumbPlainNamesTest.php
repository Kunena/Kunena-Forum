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

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The breadcrumb gets the names of the categories and the subject of a topic as text: the pages gave displayField('name'), which is
 * escaped already (parseText()), and the breadcrumb (and Joomla's module of the breadcrumbs) escapes again, so "Q&A" was
 * "Q&amp;A". (The same as the name of a profile, fixed before.)
 */
final class BreadcrumbPlainNamesTest extends UnitTestCase
{
    public function testNoBreadcrumbGetsAnEscapedField(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/site/template'), FilesystemIterator::SKIP_DOTS));
        $pages = 0;

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (!preg_match_all('/addBreadcrumb\((.*?),\s*(?:\$|\'|")/s', $source, $calls)) {
                continue;
            }

            $pages++;

            foreach ($calls[1] as $argument) {
                $this->assertStringNotContainsString('displayField(', $argument, $file->getPathname());
            }
        }

        $this->assertGreaterThan(10, $pages);
    }
}
