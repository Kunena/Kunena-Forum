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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The repairs and the deletes of the diagnostics have the right of the other tools which change data (core.admin), and run only
 * for the checks of the list: they needed the token only, and ran any method fix_<name> or delete_<name> of the class (an old one of
 * no check too). Their errors are texts of the language files. (The task needs a whole site: its code is read.)
 */
final class ToolsDiagnosticsRightsTest extends UnitTestCase
{
    public function testTheTaskNeedsTheRightAndACheckOfTheList(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/ToolsController.php'));

        $this->assertSame(1, preg_match('/public function diagnostics\(\): void.*?\n    \}\n/s', $source, $method));

        $right = strpos($method[0], "authorise('core.admin', 'com_kunena')");
        $fix   = strpos($method[0], 'KunenaDiagnostics::fix($fix)');

        $this->assertNotFalse($right);
        $this->assertLessThan($fix, $right);
        $this->assertStringContainsString("KunenaDiagnostics::isCheck(\$this->input->getCmd('fix', ''))", $method[0]);
        $this->assertStringContainsString("KunenaDiagnostics::isCheck(\$this->input->getCmd('delete', ''))", $method[0]);
        $this->assertStringNotContainsString("'Failed to", $method[0]);

        $language = Files::read('src/admin/language/en-GB/com_kunena.views.ini');

        $this->assertStringContainsString('COM_KUNENA_DIAGNOSTICS_FIX_FAILED = ', $language);
        $this->assertStringContainsString('COM_KUNENA_DIAGNOSTICS_DELETE_FAILED = ', $language);
    }
}
