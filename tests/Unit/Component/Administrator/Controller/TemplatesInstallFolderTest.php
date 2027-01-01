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
 * The install of a template package refuses, with a message, a folder which is no template name (letters, digits, - and _: the
 * edit, the default and the uninstall take no other), and the folder "system" of the fallback layouts. A package folder
 * "mytpl-1.0" was installed and could then not be edited, made the default or uninstalled; a package "system" replaced the
 * fallback layouts of every template; a locked template was left out without a word. (The task needs an upload: its code is
 * read.)
 */
final class TemplatesInstallFolderTest extends UnitTestCase
{
    public function testTheFolderIsATemplateNameBeforeItIsInstalled(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/TemplatesController.php'));

        $this->assertMatchesRegularExpression('/protected mixed \$locked = \[[^\]]*\'system\'/', $source);

        // The install of a package, which the upload and the file of kunena.org both go through.
        $this->assertSame(1, preg_match('/private function installPackage\(string \$package, string \$name\): bool\n    \{(.*?)\n    \}\n/s', $source, $m));

        $check = strpos($m[1], 'if (!preg_match(\'/^[\w\-]+$/\', (string) $template->directory)) {');

        $this->assertNotFalse($check, 'The folder is checked.');
        $this->assertLessThan(strpos($m[1], 'Folder($tmpKunena . $template->sourcedir'), $check, 'Before the template is copied in.');
        $this->assertStringContainsString("Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_LOCKED'", $m[1]);

        $ini = Files::read('src/admin/language/en-GB/com_kunena.controllers.ini');

        foreach (['COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_LOCKED', 'COM_KUNENA_A_TEMPLATE_MANAGER_INSTALL_WRONG_FOLDER'] as $key) {
            $this->assertMatchesRegularExpression('/^' . $key . '\s*=/m', $ini);
        }
    }
}
