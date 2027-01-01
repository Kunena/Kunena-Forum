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

namespace Kunena\Tests\Unit\Component;

use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The input of the request is read with get($name, $default, $filter) of Joomla: get('topics', [], 'post', 'array') is the call
 * of Joomla 1.5 (name, default, hash, type), so 'post' was the filter and 'array' was ignored. A text in the request instead of a
 * list (topics=abc) stayed a text, and array_keys() of it stopped the task with a TypeError (an error page instead of "no topic
 * selected").
 */
final class InputFilterArgumentTest extends UnitTestCase
{
    public function testTheInputIsReadWithAFilter(): void
    {
        $root  = \dirname(__DIR__, 3) . '/src';
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if ($file->getExtension() !== 'php' || str_contains($path, '/External/')) {
                continue;
            }

            foreach (file($path) as $number => $line) {
                // A method of the input with the name of a request (post, get, request) where the filter goes.
                if (preg_match("/(getInput\(\)|input)->get\w*\('[^']*',[^;]*?,\s*'(post|get|request)'/", $line)) {
                    $found[] = substr($path, \strlen($root) + 1) . ':' . ($number + 1);
                }
            }
        }

        $this->assertSame([], $found, 'The name of a request is given as the filter of the input.');
    }
}
