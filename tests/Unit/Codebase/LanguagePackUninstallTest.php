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
 * The package of the languages removes the files of its languages with an installer of its own. Without the database that installer
 * throws an exception, which Joomla ignores in an uninstall: all the languages stayed on the site. (An uninstall needs a whole site:
 * the code is read.)
 */
final class LanguagePackUninstallTest extends UnitTestCase
{
    public function testEveryInstallerGetsTheDatabase(): void
    {
        $source = Files::read('src/admin/language/all/install.script.php');

        $this->assertSame(2, substr_count($source, 'new Installer()'));
        $this->assertSame(2, preg_match_all('/new Installer\(\);\s+\$installer->setDatabase\(\$db\);/', $source));
    }
}
