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
 * The install of a template:
 * - the files of the package went to the folder kinstall, the same for every install, which stayed after a failed one (no
 *   template in the package, an archive which could not be read): the next package with its template at the root moved the
 *   files of the old one into the folder of the templates, which the web server shows;
 * - a locked template (Aurelia, Agora) was compared with the case of the folder of the package: on Windows and macOS "Agora" is
 *   the folder agora, which was deleted and replaced.
 * (The task needs the backend: its code is read.)
 */
final class TemplatesControllerInstallTest extends UnitTestCase
{
    /**
     * The body of a method of the controller.
     */
    private function method(string $signature): string
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/TemplatesController.php'));

        $this->assertSame(1, preg_match('/' . preg_quote($signature, '/') . '\s*\{(.*?)\n    \}\n/s', $source, $m));

        return $m[1];
    }

    /**
     * The install of a package: the upload (install) and the file of kunena.org (installurl) both go through it.
     */
    private function install(): string
    {
        return $this->method('private function installPackage(string $package, string $name): bool');
    }

    public function testThePackageHasAFolderOfItsOwnWhichIsAlwaysRemoved(): void
    {
        $install = $this->install();

        $this->assertStringContainsString("\$tmpKunena = KunenaPath::tmpdir() . '/kinstall-' . bin2hex(random_bytes(8)) . '/';", $install);
        $this->assertStringNotContainsString("'/kinstall/'", $install);

        // Removed after the last branch, before the result is given back.
        $last = strrpos($install, "if (is_dir(\$tmpKunena)) {\n            Folder::delete(\$tmpKunena);\n        }");
        $this->assertNotFalse($last);
        $this->assertLessThan(strrpos($install, 'return $result;'), $last);
    }

    public function testTheUploadAndTheFileOfKunenaOrgAreInstalledTheSameWay(): void
    {
        $this->assertStringContainsString('$this->installPackage($package, (string) $file[\'name\'])', $this->method('public function install(): bool'));
        $this->assertStringContainsString('$this->installPackage($package, $url)', $this->method('public function installurl(): bool'));
    }

    public function testAFileOfKunenaOrgIsDownloadedOnlyFromTheHostOfItsList(): void
    {
        $installUrl = $this->method('public function installurl(): bool');
        $check      = strpos($installUrl, 'if (!KunenaExtensionCatalog::allowsDownload($url)) {');

        $this->assertNotFalse($check);
        $this->assertLessThan(strpos($installUrl, '->getHttp('), $check, 'Before the download.');
        $this->assertLessThan($check, strpos($installUrl, 'if (!$this->mayInstall()) {'), 'After the token and the rights.');
    }

    public function testALockedTemplateIsFoundWhateverItsCase(): void
    {
        $this->assertStringContainsString(
            "\\in_array(strtolower((string) \$template->directory), array_map(strtolower(...), \$this->locked), true)",
            $this->install(),
        );
    }
}
