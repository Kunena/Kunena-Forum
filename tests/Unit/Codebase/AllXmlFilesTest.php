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

namespace Kunena\Tests\Unit\Codebase;

use DOMDocument;
use FilesystemIterator;
use Kunena\Tests\Unit\UnitTestCase;
use LibXMLError;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every XML file (the forms, the manifests, the menus of the layouts) is read by Joomla: one mistake in it, as an attribute which
 * is there twice, is an error 500 of its page.
 */
final class AllXmlFilesTest extends UnitTestCase
{
    /**
     * @return  iterable<string, array{string}>
     */
    public static function files(): iterable
    {
        $root = \dirname(__DIR__, 3);

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/src", FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'xml') {
                yield str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1)) => [$file->getPathname()];
            }
        }
    }

    #[DataProvider('files')]
    public function testTheFileCanBeRead(string $file): void
    {
        $before = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument();
            $document->load($file, LIBXML_NONET);
            $errors = array_map(static fn (LibXMLError $error): string => "line {$error->line}: " . trim($error->message), libxml_get_errors());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }

        $this->assertSame([], $errors);
    }
}
