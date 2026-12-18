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

namespace Kunena\Tests\Unit\Language;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * A translation takes the values which its English text takes. PHP 8 throws an error on a placeholder which it does not know ("% S" for
 * "%s") and on one without a value, and the page of a visitor with that language stops.
 */
class LanguagePlaceholdersTest extends UnitTestCase
{
    public function testEveryTranslationTakesTheValuesOfTheEnglishText(): void
    {
        $english = [];
        $others  = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src'), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', (string) $file);

            if (!preg_match('#^(.*/language)/([a-z]{2,3}-[A-Z]{2})/([^/]+\.ini)$#', $path, $m)) {
                continue;
            }

            if ($m[2] === 'en-GB') {
                $english[$m[1] . '/' . $m[3]] = self::texts($path);
            } else {
                $others[$path] = $m[1] . '/' . $m[3];
            }
        }

        $checked = 0;
        $wrong   = [];

        foreach ($others as $path => $name) {
            foreach (self::texts($path) as $key => $text) {
                $values = self::values($english[$name][$key] ?? '');

                if ($values === 0) {
                    continue;
                }

                $checked++;
                $error = self::error($text, $values);

                // "% secondes": PHP takes the "% s" of a word as the placeholder ("%% des" is a percent sign and a word).
                if ($error === null && preg_match('/% [sd]\p{L}/u', str_replace('%%', '', $text))) {
                    $error = 'A placeholder inside a word';
                }

                if ($error !== null) {
                    $wrong[] = preg_replace('#^.*/src/#', '', $path) . ' ' . $key . ': ' . $error;
                }
            }
        }

        $this->assertGreaterThan(1000, $checked);
        $this->assertSame([], $wrong);
    }

    /**
     * @return array<string, string>
     */
    private static function texts(string $path): array
    {
        $texts = [];

        foreach (file($path) as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*"(.*)"/', $line, $m)) {
                $texts[$m[1]] = $m[2];
            }
        }

        return $texts;
    }

    /**
     * How many values the English text takes: 0 when it is no text for sprintf().
     */
    private static function values(string $text): int
    {
        if (!preg_match('/%(\d+\$)?[sdu]/', $text)) {
            return 0;
        }

        for ($count = 1; $count < 12; $count++) {
            if (self::error($text, $count) === null) {
                return $count;
            }
        }

        return 0;
    }

    private static function error(string $text, int $values): ?string
    {
        try {
            vsprintf($text, array_fill(0, $values, 1));
        } catch (Throwable $e) {
            return mb_scrub($e->getMessage());
        }

        return null;
    }
}
