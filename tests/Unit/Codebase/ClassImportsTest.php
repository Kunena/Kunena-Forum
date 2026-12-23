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

namespace Kunena\Tests\Unit\Codebase;

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * A class of PHP in a file with a namespace needs a "use" or a backslash. Without it PHP looks for the class in the namespace of the
 * file, and only when the line runs: TopicController threw a RuntimeException which it did not import, so a refused request got the
 * error 500 "Class not found" instead of 400, 403 or 404 (issue 10598).
 */
class ClassImportsTest extends UnitTestCase
{
    #[DataProvider('codes')]
    public function testTheCheckFindsAMissingImport(string $code, array $missing): void
    {
        $this->assertSame($missing, self::missing("<?php\nnamespace Foo;\n" . $code));
    }

    public static function codes(): array
    {
        return [
            'new'                   => ['throw new RuntimeException("x");', ['RuntimeException']],
            'catch'                 => ['try { a(); } catch (Exception $e) { }', ['Exception']],
            'the second of a catch' => ['try { a(); } catch (\Error | Exception $e) { }', ['Exception']],
            'instanceof'            => ['$a = $e instanceof Exception;', ['Exception']],
            'static'                => ['$a = DateTime::createFromFormat("Y", "2026");', ['DateTime']],
            'imported'              => ["use RuntimeException;\nthrow new RuntimeException('x');", []],
            'other case'            => ["use StdClass;\n\$a = new stdClass();", []],
            'alias'                 => ["use Bar\\Problem as Exception;\nthrow new Exception('x');", []],
            'backslash'             => ['throw new \RuntimeException("x");', []],
            'comment'               => ['// throw new RuntimeException("x");', []],
            'closure'               => ["\$a = function () use (\$b) { return new RuntimeException('x'); };", ['RuntimeException']],
        ];
    }

    public function testEveryClassOfPhpIsImported(): void
    {
        $found = [];
        $files = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src'), FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if ($file->getExtension() !== 'php' || str_contains($path, '/External/')) {
                continue;
            }

            $files++;

            foreach (self::missing((string) file_get_contents($path)) as $class) {
                $found[] = preg_replace('#^.*?/src/#', '', $path) . ' ' . $class;
            }
        }

        $this->assertGreaterThan(300, $files);
        $this->assertSame([], $found, 'Classes of PHP without a "use" in a file with a namespace.');
    }

    /**
     * The classes of PHP which the code uses by their short name and does not import.
     *
     * @return string[]
     */
    private static function missing(string $code): array
    {
        $tokens    = array_values(array_filter(PhpToken::tokenize($code), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        $namespace = false;
        $known     = [];
        $used      = [];
        $depth     = 0;
        $catch     = false;

        foreach ($tokens as $i => $token) {
            $before = $tokens[$i - 1] ?? null;
            $after  = $tokens[$i + 1] ?? null;

            if ($token->text === '{') {
                $depth++;
            } elseif ($token->text === '}') {
                $depth--;
            } elseif ($token->is(T_NAMESPACE)) {
                $namespace = true;
            } elseif ($token->is(T_CATCH)) {
                $catch = true;
            } elseif ($token->text === ')') {
                $catch = false;
            } elseif ($token->is(T_USE) && $depth === 0 && $after?->text !== '(') {
                // The last name before the ";" is the short name or the alias.
                for ($n = $i + 1; isset($tokens[$n]) && $tokens[$n]->text !== ';'; $n++) {
                    $name = $tokens[$n]->text;
                }

                $known[strtolower(basename(str_replace('\\', '/', $name ?? '')))] = true;
            } elseif ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) && $after?->is(T_STRING)) {
                $known[strtolower($after->text)] = true;
            } elseif ($token->is(T_STRING) && ($before?->is([T_NEW, T_INSTANCEOF]) || $after?->is(T_DOUBLE_COLON) || $catch)) {
                $used[$token->text] = true;
            }
        }

        if (!$namespace) {
            return [];
        }

        return array_values(array_filter(
            array_keys($used),
            static fn (string $class): bool => !isset($known[strtolower($class)])
                && (class_exists($class, false) || interface_exists($class, false))
                && (new ReflectionClass($class))->isInternal()
        ));
    }
}
