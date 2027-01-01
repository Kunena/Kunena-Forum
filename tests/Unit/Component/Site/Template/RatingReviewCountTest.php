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
 * The stars of a topic say from how many users its rating is: the rows of a category, of the topics of a user and of the posts did
 * not give the number, so they said "4 stars rating from:  User(s)" (with the debug on, the page ended in an error: the property is
 * not defined). Then every row gave it, and asked the database for it, one query for each topic, also when the ratings are off and
 * the widget shows nothing. The widget asks for it when it shows the stars. (The layouts need a whole site: their code is read.)
 */
final class RatingReviewCountTest extends UnitTestCase
{
    /**
     * @return  array<string, string>  The source of every layout of the templates, by its path.
     */
    private static function layouts(): array
    {
        $layouts = [];
        $files   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/site/template'), FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (str_ends_with((string) $file, '.php')) {
                $layouts[str_replace('\\', '/', (string) $file)] = (string) file_get_contents((string) $file);
            }
        }

        return $layouts;
    }

    public function testTheStarsOfAListSayTheNumber(): void
    {
        $widgets = array_filter(self::layouts(), static fn ($source, $path): bool => str_contains($path, '/widget/rating/'), ARRAY_FILTER_USE_BOTH);

        $this->assertNotEmpty($widgets);

        foreach ($widgets as $path => $source) {
            $this->assertStringContainsString('COM_KUNENA_RATE_TOOLTIP', $source, $path);
            $this->assertStringContainsString('$this->getReviewCount()', $source, $path);
            $this->assertStringNotContainsString('$this->reviewCount', $source, $path);
        }
    }

    public function testNoRowAsksForTheNumberBeforeTheWidget(): void
    {
        $calls = 0;

        foreach (self::layouts() as $path => $source) {
            if (!preg_match_all("/subLayout\\('Widget\\/Rating'\\)(.{0,400})/s", $source, $m)) {
                continue;
            }

            foreach ($m[1] as $call) {
                $calls++;
                $this->assertStringNotContainsString('getReviewCount(', strstr($call, '->setLayout(', true) ?: $call, $path);
            }
        }

        $this->assertGreaterThan(4, $calls);
    }
}
