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
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The texts of all languages are readable. Nine files had texts whose UTF-8 bytes were read as Windows-1252 and saved as UTF-8 again
 * ("Ngá»«ng" for "Ngừng"): a file of valid UTF-8, so a check of the encoding finds nothing, but about 1700 texts which nobody can read.
 */
final class LanguageFilesNotGarbledTest extends UnitTestCase
{
    /**
     * The first byte of a letter of two bytes or of three bytes as a character of Windows-1252, then the bytes which follow it as
     * characters. The letters among those (š, ž, œ, ÿ...) count only after a first byte of three: "Úškrn" is a word.
     */
    private const string GARBLED = '/\x{FFFD}'
        . '|[\x{C2}-\x{DF}][\x{80}-\x{BF}\x{2C6}\x{2DC}\x{2013}-\x{203A}\x{20AC}\x{2122}]'
        . '|[\x{E0}-\x{EF}](?:[\x{80}-\x{BF}\x{152}\x{153}\x{160}\x{161}\x{178}\x{17D}\x{17E}\x{192}\x{2C6}\x{2DC}\x{2013}-\x{203A}\x{20AC}\x{2122}]){2}/u';

    #[DataProvider('texts')]
    public function testTheCheckKnowsGarbledTexts(string $text, bool $garbled): void
    {
        $this->assertSame($garbled, preg_match(self::GARBLED, $text) === 1);
    }

    public static function texts(): array
    {
        return [
            'Vietnamese, garbled' => ['Ngá»«ng khÃ´ng khai', true],
            'Serbian, garbled'    => ['Opcija je viÅ¡e', true],
            'a lost character'    => ["Ä\u{FFFD}", true],
            'Vietnamese'          => ['Ngừng không khai', false],
            'Serbian'             => ['Opcija je više', false],
            'Slovak'              => ['Úškrn', false],
            'French'              => ['« À propos » : déjà répondu', false],
            'Thai'                => ['ไม่นำเสนอ', false],
        ];
    }

    public function testNoTextOfALanguageIsGarbled(): void
    {
        $garbled = [];
        $files   = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src'), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', (string) $file);

            if (!preg_match('#/language/.+\.ini$#', $path)) {
                continue;
            }

            $files++;

            foreach (file($path) as $number => $line) {
                // No match at all (false) is a line which is not UTF-8.
                if (preg_match(self::GARBLED, $line) !== 0) {
                    $garbled[] = preg_replace('#^.*/src/#', '', $path) . ':' . ($number + 1) . ' ' . trim($line);
                }
            }
        }

        $this->assertGreaterThan(1000, $files);
        $this->assertSame([], $garbled);
    }
}
