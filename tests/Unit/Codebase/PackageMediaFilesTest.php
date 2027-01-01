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

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Phing\Io\DirectoryScanner;
use Phing\Phing;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SimpleXMLElement;

/**
 * The media folder of a checkout which a test site is linked to has the uploads of that site: the build put the attachments and the
 * avatars of its users into the install package.
 */
final class PackageMediaFilesTest extends UnitTestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir() . '/kunena-media-' . uniqid();
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->folder, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->folder);
        parent::tearDown();
    }

    public function testThePackageHasTheFilesOfTheSourceAndNoUploads(): void
    {
        $source = [
            'attachments/.htaccess', 'attachments/index.html', 'avatars/gallery/index.html', 'avatars/nophoto.png',
            'avatars/resized/.htaccess', 'avatars/resized/index.html', 'avatars/s_nophoto.png', 'avatars/users/.htaccess',
            'avatars/users/index.html', 'category_images/index.html', 'core/js/x.js', 'inbox/.htaccess', 'inbox/index.html',
        ];
        $written = [
            'attachments/46/holiday.jpg', 'attachments/46/index.html', 'attachments/old.jpg', 'avatars/gallery/own/a.png',
            'avatars/resized/size36/users/avatar46.jpg', 'avatars/users/avatar46.jpg', 'cache/agora/css/kunena.css',
            'category_images/logo.png', 'inbox/46/letter.pdf',
        ];

        foreach ([...$source, ...$written] as $file) {
            $path = $this->folder . '/src/media/kunena/' . $file;
            is_dir(\dirname($path)) || mkdir(\dirname($path), 0777, true);
            file_put_contents($path, 'x');
        }

        $this->assertSame($source, $this->packaged());
    }

    /**
     * The files of the folder which the target of the media files copies, as Phing finds them.
     *
     * @return  string[]
     */
    private function packaged(): array
    {
        $build = new SimpleXMLElement(Files::read('build.xml'));
        $files = [];
        $media = (string) $build->xpath('//property[@name="kunena.media"]')[0]['value'];

        // Phing sets it when it starts.
        Phing::setProperty('host.fstype', PHP_OS_FAMILY === 'Windows' ? 'WINDOWS' : 'UNIX');

        foreach ($build->xpath('//target[@name="build-media"]/copy/fileset') as $fileset) {
            $names   = static fn (string $type): array => array_map(static fn (SimpleXMLElement $rule): string => (string) $rule['name'], $fileset->xpath($type));
            $scanner = new DirectoryScanner();
            $scanner->setBasedir($this->folder . '/' . str_replace('${kunena.media}', $media, (string) $fileset['dir']));
            $scanner->setIncludes($names('include') ?: ['**']);
            $scanner->setExcludes($names('exclude'));
            $scanner->scan();
            array_push($files, ...$scanner->getIncludedFiles());
        }

        $files = array_values(array_unique(array_map(static fn (string $file): string => preg_replace('~^kunena/~', '', str_replace('\\', '/', $file)), $files)));
        sort($files);

        return $files;
    }
}
