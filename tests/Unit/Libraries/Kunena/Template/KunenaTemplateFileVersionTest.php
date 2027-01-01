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

namespace Kunena\Tests\Unit\Libraries\Kunena\Template;

use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionMethod;

/**
 * The scripts and style sheets of the forum have their version (the time the file was changed) in their address: a browser may keep
 * them long, and an update or a new compiled style sheet has a new address. They had none.
 */
final class KunenaTemplateFileVersionTest extends UnitTestCase
{
    private string $file = '';

    protected function setUp(): void
    {
        $this->requireJoomla();

        $this->file = 'tmp/kdversiontest' . bin2hex(random_bytes(4)) . '.js';
        file_put_contents(JPATH_ROOT . '/' . $this->file, '');
        touch(JPATH_ROOT . '/' . $this->file, 1700000000);
        clearstatcache();
    }

    protected function tearDown(): void
    {
        if ($this->file !== '' && is_file(JPATH_ROOT . '/' . $this->file)) {
            unlink(JPATH_ROOT . '/' . $this->file);
        }
    }

    private function version(string $filename): string
    {
        return (new ReflectionMethod(KunenaTemplate::class, 'fileVersion'))->invoke($this->bare(KunenaTemplate::class), $filename);
    }

    public function testAFileHasTheTimeItWasChanged(): void
    {
        $this->assertSame('?1700000000', $this->version($this->file));
    }

    public function testAMissingFileHasNoVersion(): void
    {
        $this->assertSame('', $this->version('tmp/kdversiontest-missing.js'));
    }

    public function testTheScriptsAndStyleSheetsHaveTheirVersion(): void
    {
        $source = Files::read('src/libraries/kunena/src/Template/KunenaTemplate.php');

        $this->assertSame(2, substr_count($source, '$filename = Uri::root(false) . $filename . $this->fileVersion($filename);'));
        $this->assertStringNotContainsString("\$filename = Uri::root(false) . \$filename;\n", $source);
    }
}
