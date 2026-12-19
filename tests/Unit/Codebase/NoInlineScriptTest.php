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

use FilesystemIterator;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A Content Security Policy without 'unsafe-inline' stops onclick="..." and javascript: links: an element says with an attribute what
 * it does (src/media/kunena/core/js/actions.js), and a <script> in the page has the nonce of the page (KunenaNonce).
 */
final class NoInlineScriptTest extends UnitTestCase
{
    /** The popup of JomSocial and the links of the two plugins without an address; the page of a fatal error, which has no scripts. */
    private const ALLOWED = [
        'src/plugins/plg_kunena_community/src/Helper/KunenaPrivateCommunity.php',
        'src/plugins/plg_kunena_easysocial/src/Helper/KunenaPrivateEasySocial.php',
        'src/libraries/kunena/src/Error/KunenaError.php',
    ];

    public function testNoElementHasAScriptInAnAttribute(): void
    {
        $found = $this->find('~(?:[\s\'"]on(?:click|change|submit|input|load|error|key\w+|mouse\w+|focus|blur)\s*=\s*\\\\?["\']|href\s*=\s*\\\\?["\']\s*javascript:|return\s+["\']javascript:)~i');

        $this->assertSame([], array_values(array_diff($found, self::ALLOWED)));
    }

    public function testAScriptOfAPageHasTheNonce(): void
    {
        $found = $this->find('~(?<!#)<script\b(?![^>]*\bsrc=)(?!\s+type="application/(?:ld\+)?json")(?!<\?php echo KunenaNonce)(?!\' \. (?:\$nonce|KunenaNonce))[^\n]*~i');

        $this->assertSame([], array_values($found));
    }

    /**
     * @return  string[]  The files with a line of code (not a comment) with the pattern.
     */
    private function find(string $pattern): array
    {
        $root  = \dirname(__DIR__, 3);
        $found = [];

        foreach (['src/admin', 'src/site', 'src/plugins', 'src/modules', 'src/libraries/kunena/src'] as $folder) {
            if (!is_dir("{$root}/{$folder}")) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!\in_array($file->getExtension(), ['php', 'xml'], true)) {
                    continue;
                }

                $lines = preg_grep('~^\s*(?:\*|//|/\*|#)~', file($file->getPathname()), PREG_GREP_INVERT);

                if (preg_grep($pattern, $lines)) {
                    $found[] = str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1));
                }
            }
        }

        sort($found);

        return $found;
    }
}
