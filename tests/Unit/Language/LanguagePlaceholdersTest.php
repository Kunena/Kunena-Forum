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
final class LanguagePlaceholdersTest extends UnitTestCase
{
    public function testEveryTranslationTakesTheValuesOfTheEnglishText(): void
    {
        [$english, $others] = self::languages();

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
     * The other direction: a translation which leaves a value out stops no page, but the visitor reads "Profile of" without the name.
     */
    public function testEveryTranslationShowsTheValuesOfTheEnglishText(): void
    {
        $this->assertSame([], $this->differences(function (string $key, string $english, string $text): ?string {
            // MessageNotificationTrait::formatEmailHeading() adds the name of the forum to a heading without a place for it.
            if (preg_match('/^COM_KUNENA_POST_EMAIL_(MOD|NOTIFICATION)\d/', $key)) {
                return null;
            }

            $from = self::placeholders($english);
            $to   = self::placeholders($text);

            if (array_keys($from) !== array_keys($to)) {
                return \count($from) . ' values in English, here ' . \count($to);
            }

            foreach ($from as $number => $type) {
                // A name as a number is 0.
                if ($type === 's' && $to[$number] !== 's') {
                    return 'the text of value ' . $number . ' as a number';
                }
            }

            return null;
        }));
    }

    public function testEveryTranslationHasTheVariablesOfTheEnglishText(): void
    {
        $variables = static function (string $text): array {
            preg_match_all('/\{[^{}\s][^{}]*\}/u', $text, $m);
            $found = array_unique($m[0]);
            sort($found);

            return $found;
        };

        $this->assertSame([], $this->differences(
            static fn (string $key, string $english, string $text): ?string => $variables($english) === $variables($text)
                ? null
                : implode(' ', $variables($text)) . ' instead of ' . implode(' ', $variables($english)),
        ));
    }

    /**
     * A tag which is not closed ("</ em>" closes nothing) makes the rest of the page bold.
     */
    public function testEveryTagOfATranslationIsClosed(): void
    {
        $this->assertSame([], $this->differences(static function (string $key, string $english, string $text): ?string {
            if (preg_match('#</(?![a-zA-Z][a-zA-Z0-9]*>)#', $text, $m, PREG_OFFSET_CAPTURE)) {
                return 'a broken closing tag at ' . $m[0][1];
            }

            preg_match_all('#<(/?)([a-zA-Z][a-zA-Z0-9]*)(?=[\s>/])#', $text, $m, PREG_SET_ORDER);
            $open = [];

            foreach ($m as [, $close, $tag]) {
                $tag = strtolower($tag);

                if (!\in_array($tag, ['br', 'hr', 'img', 'input'], true)) {
                    $open[$tag] = ($open[$tag] ?? 0) + ($close === '' ? 1 : -1);
                }
            }

            $open = array_keys(array_filter($open));

            return $open === [] ? null : 'not closed or not opened: ' . implode(', ', $open);
        }));
    }

    public function testEveryLanguageHasEveryTextOfTheEnglishFiles(): void
    {
        [$english, $others] = self::languages();
        $missing            = [];

        foreach ($others as $path => $name) {
            foreach (array_keys(array_diff_key($english[$name] ?? [], self::texts($path))) as $key) {
                $missing[] = preg_replace('#^.*/src/#', '', $path) . ' ' . $key;
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * The texts of all languages for which the check returns what is wrong.
     *
     * @param   callable(string, string, string): ?string  $check  The check of a key, its English text and its translation.
     *
     * @return string[]
     */
    private function differences(callable $check): array
    {
        [$english, $others] = self::languages();
        $checked            = 0;
        $wrong              = [];

        foreach ($others as $path => $name) {
            foreach (self::texts($path) as $key => $text) {
                // An empty translation is a word which the language does not use there (the "from" of Hungarian).
                if (!isset($english[$name][$key]) || trim($text) === '') {
                    continue;
                }

                $checked++;
                $error = $check($key, $english[$name][$key], $text);

                if ($error !== null) {
                    $wrong[] = preg_replace('#^.*/src/#', '', $path) . ' ' . $key . ': ' . $error;
                }
            }
        }

        $this->assertGreaterThan(100000, $checked);

        return $wrong;
    }

    /**
     * The placeholders of a text: the number of the value => its type.
     *
     * @return array<int, string>
     */
    private static function placeholders(string $text): array
    {
        preg_match_all('/%(?:(\d+)\$)?[-+0]*\d*(?:\.\d+)?([a-zA-Z%])/', $text, $m, PREG_SET_ORDER);
        $found = [];
        $next  = 0;

        foreach ($m as [, $number, $type]) {
            if ($type !== '%') {
                $found[$number === '' ? ++$next : (int) $number] = $type;
            }
        }

        ksort($found);

        return $found;
    }

    /**
     * @return array{array<string, array<string, string>>, array<string, string>}  The English texts by file, the file of every translation.
     */
    private static function languages(): array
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

        return [$english, $others];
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
