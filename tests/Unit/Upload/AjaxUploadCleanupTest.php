<?php

namespace Kunena\Tests\Unit\Upload;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AjaxUploadCleanupTest extends TestCase
{
    private string $directory;
    private string $originalDirectory;

    protected function setUp(): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);
        require_once __DIR__ . '/fixtures/ajax_upload_stubs.php';
        require_once __DIR__ . '/../../../src/libraries/kunena/src/Image/KunenaImageHelper.php';
        require_once __DIR__ . '/../../../src/libraries/kunena/src/Upload/KunenaUpload.php';

        Factory::$application = new class () {
            public function getIdentity() { return (object) ['id' => 42]; }
            public function getSession() { return new class () {
                public function getToken() { return 'test-session'; }
            }; }
            public function get($key) { return 'test-secret'; }
        };

        $this->originalDirectory = getcwd();
        $this->directory = sys_get_temp_dir() . '/kunena-upload-test-' . bin2hex(random_bytes(8));
        mkdir($this->directory);
        chdir($this->directory);
    }

    protected function tearDown(): void
    {
        chdir($this->originalDirectory);
        foreach (glob($this->directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    private function upload(): KunenaUpload
    {
        $upload = $this->getMockBuilder(KunenaUpload::class)->onlyMethods(['getFolder'])->getMock();
        $upload->expects($this->atLeastOnce())->method('getFolder')->willReturn($this->directory);
        $upload->addExtensions(['png']);

        return $upload;
    }

    public function testCompletedUploadCanBeCleanedUp(): void
    {
        $upload = $this->upload();
        $protected = $upload->getProtectedFile('avatar.png');
        file_put_contents($protected, 'abc');

        $response = $upload->ajaxUpload([
            'filename' => 'avatar.png', 'size' => 3, 'chunkStart' => 3, 'chunkEnd' => 3, 'image_type' => 'avatar',
        ]);

        $this->assertTrue($response['completed']);
        $this->assertSame(md5('abc'), $response['hash']);
        $this->assertSame('abc', file_get_contents($protected));
        $upload->cleanup();
        $this->assertFileDoesNotExist($protected);
    }

    public function testInvalidChunkRemovesOnlyTheProtectedFile(): void
    {
        foreach (['target.png', $this->directory . '/target.png'] as $filename) {
            $upload = $this->upload();
            $target = $this->directory . '/target.png';
            $protected = $upload->getProtectedFile($filename);
            file_put_contents($target, 'keep');
            file_put_contents($protected, 'partial upload');

            try {
                $upload->ajaxUpload(['filename' => $filename, 'size' => 0, 'chunkEnd' => 1]);
                $this->fail('Invalid chunk was accepted.');
            } catch (RuntimeException $exception) {
                $this->assertSame(400, $exception->getCode());
                $this->assertSame('COM_KUNENA_UPLOAD_ERROR_EXTRA_CHUNK', $exception->getMessage());
            }

            $upload->cleanup();
            $this->assertSame('keep', file_get_contents($target));
            $this->assertFileDoesNotExist($protected);
        }
    }

    public function testFailureBeforeProtectedPathDoesNotDeletePreviousUploadOrMaskError(): void
    {
        $upload = $this->upload();
        $protected = $upload->getProtectedFile('first.png');

        try {
            $upload->ajaxUpload(['filename' => 'first.png', 'size' => 0, 'chunkEnd' => 1]);
            $this->fail('Invalid chunk was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertSame('COM_KUNENA_UPLOAD_ERROR_EXTRA_CHUNK', $exception->getMessage());
        }

        file_put_contents($protected, 'another upload');
        file_put_contents($this->directory . '/target.php', 'keep');

        try {
            $upload->ajaxUpload(['filename' => 'target.php', 'size' => 0, 'chunkEnd' => 1]);
            $this->fail('Invalid extension was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertSame('COM_KUNENA_UPLOAD_ERROR_EXTENSION_FILE', $exception->getMessage());
        }

        $upload->cleanup();
        $this->assertSame('another upload', file_get_contents($protected));
        $this->assertSame('keep', file_get_contents($this->directory . '/target.php'));
    }
}
