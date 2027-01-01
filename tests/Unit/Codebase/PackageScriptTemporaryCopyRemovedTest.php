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

namespace Kunena\Tests\Unit\Codebase;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The installer script of the package keeps custom.scss of the templates in the folder for temporary files during an update and
 * puts it back afterwards. The copy stayed in that folder: a later update put it back over the template after the administrator
 * had deleted his custom.scss (no new copy was made then, and the old one was still there).
 */
final class PackageScriptTemporaryCopyRemovedTest extends UnitTestCase
{
    public function testTheTemporaryCopyIsDeletedAfterItIsPutBack(): void
    {
        $source = Files::read('src/script.php');

        $back   = strpos($source, 'File::copy($saved, JPATH_SITE . "/components/com_kunena/template/{$template}/assets/scss/custom.scss");');
        $delete = strpos($source, 'File::delete($saved);');

        $this->assertIsInt($back);
        $this->assertIsInt($delete, 'The copy is deleted.');
        $this->assertGreaterThan($back, $delete, 'After it was put back.');
        $this->assertLessThan(600, $delete - $back, 'In the same block: only a copy which was put back.');
    }

    /**
     * An update which stopped halfway has left the empty custom.scss of the package on the site: the update which is run again put it over
     * the copy, and the styles of the site were gone.
     */
    public function testAnEmptyFileIsNotPutOverTheCopy(): void
    {
        $this->assertMatchesRegularExpression(
            '~if \(file_exists\(\$custom\) && \(filesize\(\$custom\) > 0 \|\| !file_exists\(\$saved\)\)\) \{\s+File::copy\(\$custom, \$saved\);~',
            Files::read('src/script.php'),
        );
        $this->assertSame('', trim(Files::read('src/site/template/aurelia/assets/scss/custom.scss') . Files::read('src/site/template/agora/assets/scss/custom.scss')));
    }
}
