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

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The names of the buttons which close an alert, and the tooltips of the login and of the download of a sound or a film, are in the
 * language of the visitor: they were "Close", "Username", "password" and "Download" in every language (a screen reader said them).
 */
final class FixedEnglishLabelsTest extends UnitTestCase
{
    public function testTheseLabelsAreLanguageKeys(): void
    {
        $found = [];

        foreach (['aurelia', 'agora', 'system'] as $template) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/site/template/' . $template), FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->getExtension() === 'php' && preg_match('/ (?:title|aria-label)="(?:Close|Download|Username|password)"/', file_get_contents($file->getPathname()))) {
                    $found[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $found);
    }
}
