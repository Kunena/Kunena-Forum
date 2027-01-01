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

namespace Kunena\Tests\Unit\Libraries\Kunena\Profiler;

use Kunena\Forum\Libraries\Profiler\KunenaProfiler;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The profiler of Kunena works only when it is on, and for the staff (KunenaForum::showsProfiler()). Its calls were guarded by
 * KunenaProfiler::getInstance(): the method of the profiler of Joomla, which always gives an object, so every request timed its
 * functions and layouts, with the profiler off too.
 */
final class KunenaProfilerEnabledTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        KunenaProfiler::setEnabled(null);
    }

    public function testItFollowsTheDecisionForTheUser(): void
    {
        KunenaProfiler::setEnabled(false);
        $this->assertFalse(KunenaProfiler::enabled());

        KunenaProfiler::setEnabled(true);
        $this->assertTrue(KunenaProfiler::enabled());
    }

    public function testWithoutADecisionItFollowsTheOption(): void
    {
        KunenaProfiler::setEnabled(null);

        $this->assertSame(\defined('KUNENA_PROFILER') && (bool) KUNENA_PROFILER, KunenaProfiler::enabled());
    }

    public function testNoCallIsGuardedByTheProfilerOfJoomlaOrTheOptionAlone(): void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src'), RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file);

            if ($file->getExtension() !== 'php' || str_contains($path, '/External/')) {
                continue;
            }

            foreach (file((string) $file) as $number => $line) {
                if (preg_match('/KunenaProfiler::getInstance\(\)|KUNENA_PROFILER\s*\?|if \(KUNENA_PROFILER\)/', $line)) {
                    $found[] = substr($path, strpos($path, '/src/') + 1) . ':' . ($number + 1);
                }
            }
        }

        $this->assertSame([], $found);
    }
}
