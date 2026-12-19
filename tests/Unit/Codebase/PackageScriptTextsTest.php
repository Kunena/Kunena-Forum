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

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The notices of the checks before an installation were English texts in the code ("You cannot not upgrade Kunena..."). They are in a
 * language file of the package, which Joomla loads from the unpacked package before it runs the checks.
 */
class PackageScriptTextsTest extends UnitTestCase
{
    public function testEveryTextOfTheChecksIsInTheLanguageFileOfThePackage(): void
    {
        $source = Files::read('src/script.php');

        $this->assertGreaterThan(5, preg_match_all("/'(PKG_KUNENA_\w+)'/", $source, $found));

        $used  = array_values(array_unique($found[1]));
        $texts = array_keys(Files::language('src/language/en-GB/pkg_kunena.sys.ini'));
        sort($used);
        sort($texts);

        $this->assertSame($texts, $used);
    }

    public function testNoNoticeOfTheChecksIsATextInTheCode(): void
    {
        preg_match_all('/enqueueMessage\(([^;]*)\'notice\'\s*\);/', Files::read('src/script.php'), $found);

        $this->assertGreaterThan(5, \count($found[1]));

        foreach ($found[1] as $text) {
            $this->assertStringStartsWith('Text::', trim($text));
        }
    }

    public function testTheBuildPutsTheLanguageFileInThePackage(): void
    {
        $this->assertMatchesRegularExpression(
            '~todir="\$\{build_dir\}/distribution/language"\s+overwrite="true">\s*<fileset dir="src/language" />~',
            Files::read('build.xml')
        );
    }
}
