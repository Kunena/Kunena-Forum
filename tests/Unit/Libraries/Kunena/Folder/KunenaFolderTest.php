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

namespace Kunena\Tests\Unit\Libraries\Kunena\Folder;

use FilesystemIterator;
use Joomla\Filesystem\Exception\FilesystemException;
use Kunena\Forum\Libraries\Folder\KunenaFolder;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Two requests which both find no folder make it at the same time: the second one fails, as the folder is there. That was an
 * error 500 for a visitor of the forum right after its cache was cleared.
 */
final class KunenaFolderTest extends UnitTestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        $this->requireJoomla();
        $this->folder = JPATH_ROOT . '/tmp/kdfolder' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach ([$this->folder . '/css', $this->folder] as $folder) {
            if ($this->folder !== '' && is_dir($folder)) {
                rmdir($folder);
            }
        }
    }

    /**
     * A KunenaFolder for which another request is always a moment earlier: it makes the next folder of the list, then ours fails.
     */
    private function withAnotherRequest(array $madeByTheOther): KunenaFolder
    {
        $folder = new class () extends KunenaFolder {
            public static array $others = [];

            public static int $tries = 0;

            protected static function make(string $folder): void
            {
                self::$tries++;
                $other = array_shift(self::$others);

                if ($other !== null) {
                    mkdir($other);
                }

                if ($other !== null || self::$tries > 5) {
                    throw new FilesystemException('Could not create directory.');
                }

                parent::make($folder);
            }
        };
        $folder::$others = $madeByTheOther;
        $folder::$tries  = 0;

        return $folder;
    }

    public function testAFolderIsMadeWithItsParents(): void
    {
        $this->assertTrue(KunenaFolder::create($this->folder . '/css'));
        $this->assertDirectoryExists($this->folder . '/css');
        $this->assertTrue(KunenaFolder::create($this->folder . '/css'), 'A folder which is there is fine.');
    }

    public function testAFolderWhichAnotherRequestMadeIsNoError(): void
    {
        $this->assertTrue($this->withAnotherRequest([$this->folder])::create($this->folder));
    }

    public function testTheFolderIsMadeWhenAnotherRequestMadeItsParent(): void
    {
        $this->assertTrue($this->withAnotherRequest([$this->folder])::create($this->folder . '/css'));
        $this->assertDirectoryExists($this->folder . '/css');
    }

    public function testAFolderWhichCanNotBeMadeIsStillAnError(): void
    {
        file_put_contents($this->folder, 'a file, no folder');

        try {
            $this->expectException(FilesystemException::class);
            KunenaFolder::create($this->folder . '/css');
        } finally {
            unlink($this->folder);
        }
    }

    public function testKunenaMakesItsFoldersThisWay(): void
    {
        $wrong = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src/libraries/kunena/src'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if (
                $file->getExtension() === 'php' && $file->getFilename() !== 'KunenaFolder.php'
                && preg_match('/\bFolder::create\(/', (string) file_get_contents($file->getPathname()))
            ) {
                $wrong[] = $file->getFilename();
            }
        }

        $this->assertSame([], $wrong, 'These files make a folder with Folder::create(), which fails when another request makes it too: use KunenaFolder::create().');
    }
}
