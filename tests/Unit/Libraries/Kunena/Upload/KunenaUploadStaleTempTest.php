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

namespace Kunena\Tests\Unit\Libraries\Kunena\Upload;

use Kunena\Forum\Libraries\Upload\KunenaUpload;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The parts of the uploads which were never finished (the size of the request was never reached) are removed from the temporary
 * folder once they are a day old, by the task which cleans the pending uploads: they stayed for good, outside the limit of the
 * pending uploads (which counts rows, and they have none), so a user could fill the disk file after file.
 */
final class KunenaUploadStaleTempTest extends UnitTestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir() . '/kunena-uploads-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/{,.}*', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        @rmdir($this->folder);

        parent::tearDown();
    }

    public function testTheOldPartsGoAndTheNewOnesStay(): void
    {
        $now = 1_800_000_000;

        foreach (['old' => $now - 2 * 86400, 'new' => $now - 600, 'index.html' => $now - 2 * 86400] as $name => $time) {
            file_put_contents($this->folder . '/' . $name, 'x');
            touch($this->folder . '/' . $name, $time);
        }

        $this->assertSame(1, KunenaUpload::removeStaleTemp($this->folder, $now));
        $this->assertFileDoesNotExist($this->folder . '/old');
        $this->assertFileExists($this->folder . '/new');
        $this->assertFileExists($this->folder . '/index.html');
        $this->assertSame(0, KunenaUpload::removeStaleTemp($this->folder . '/missing', $now));
    }

    /**
     * The task of the pending uploads runs it on the temporary folder of the uploads (KunenaUpload::getFolder()).
     */
    public function testTheTaskOfThePendingUploadsRemovesThem(): void
    {
        $task = \Kunena\Tests\Unit\Support\Files::read('src/plugins/plg_task_kunena/src/Extension/Kunena.php');

        $this->assertStringContainsString("KunenaUpload::removeStaleTemp(KunenaPath::tmpdir() . '/uploads', time());", $task);
        $this->assertStringContainsString('return "{$dir}/uploads";', \Kunena\Tests\Unit\Support\Files::read('src/libraries/kunena/src/Upload/KunenaUpload.php'));
    }
}
