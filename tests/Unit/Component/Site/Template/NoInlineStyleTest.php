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
 * A Content Security Policy without 'unsafe-inline' for the styles stops style="...": the style of a layout is a class (general.scss
 * of Aurelia, Agora has it too), an element which a script shows starts with the attribute "hidden", and a value which PHP computes is
 * a rule in the head of the page (addStyleDeclaration(), as the bars of a poll).
 */
final class NoInlineStyleTest extends UnitTestCase
{
    private const string MAIL    = 'An e-mail: the mail programs need the style at the element.';
    private const string MESSAGE = 'A part of a message, which is also in e-mails and in articles, without the style sheet of the forum.';

    /** The files and folders of src/site/template with a style attribute, and the reason. */
    private const array ALLOWED = [
        'aurelia/layouts/email/'                        => self::MAIL,
        'system/layouts/email/'                         => self::MAIL,
        'aurelia/layouts/attachment/item/image.php'     => self::MESSAGE,
        'aurelia/layouts/attachment/item/thumbnail.php' => self::MESSAGE,
        'aurelia/layouts/attachment/item/video.php'     => self::MESSAGE,
        'system/layouts/attachment/item/image.php'      => self::MESSAGE,
        'system/layouts/attachment/item/thumbnail.php'  => self::MESSAGE,
        'aurelia/layouts/bbcode/'                       => self::MESSAGE,
        'system/layouts/bbcode/'                        => self::MESSAGE,
    ];

    public function testNoLayoutHasAStyleAttribute(): void
    {
        $found = array_filter(
            $this->filesWithStyle(),
            static fn (string $file): bool => !array_filter(array_keys(self::ALLOWED), static fn (string $allowed): bool => str_starts_with($file, $allowed)),
        );

        $this->assertSame([], array_values($found));
    }

    public function testTheListOfTheAllowedFilesIsNotTooLong(): void
    {
        $found = $this->filesWithStyle();

        foreach (self::ALLOWED as $allowed => $reason) {
            $this->assertNotEmpty(
                array_filter($found, static fn (string $file): bool => str_starts_with($file, $allowed)),
                "{$allowed} has no style attribute any more: remove it from the list ({$reason})",
            );
        }
    }

    /**
     * @return  string[]  The files of the templates with a style attribute in a line of code (not a comment).
     */
    private function filesWithStyle(): array
    {
        $root  = \dirname(__DIR__, 5) . '/src/site/template';
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $lines = preg_grep('~^\s*(?:\*|//|/\*|#)~', file($file->getPathname()), PREG_GREP_INVERT);

            if (preg_grep('~(?<![\w-])style\s*=\s*\\\\?["\']~i', $lines)) {
                $found[] = str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1));
            }
        }

        sort($found);

        return $found;
    }
}
