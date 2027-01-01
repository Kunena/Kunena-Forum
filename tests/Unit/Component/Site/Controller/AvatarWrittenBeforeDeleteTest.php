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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The upload of an avatar writes the new avatar (under another name) before it deletes the old one: the old one was deleted first,
 * and a write which failed (the rights of the folder, a full disk; the result of the write of an SVG was not even read) left the
 * profile with the name of a file which was not there. (The upload needs a whole site: its code is read.)
 */
final class AvatarWrittenBeforeDeleteTest extends UnitTestCase
{
    public function testTheOldAvatarIsDeletedAfterTheNewOneIsWritten(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/UserController.php'));

        $this->assertSame(1, preg_match('/\n    public function upload\(.*?\n    \}\n/s', $source, $upload));
        $this->assertStringNotContainsString('$this->deleteOldAvatars($user);', $upload[0], 'The upload does not delete the old avatar itself.');
        $this->assertSame(2, substr_count($upload[0], '$this->storeNewAvatar($user, $extension, '), 'The SVG and the picture.');

        // The helper: the write into a temporary name, its result checked, then the delete of the old one, then the rename.
        $this->assertSame(1, preg_match('/\n    protected function storeNewAvatar\(.*?\n    \}\n/s', $source, $store));
        $write  = strpos($store[0], '$written = $write($temp);');
        $check  = strpos($store[0], 'if (!$written || !is_file($temp)) {');
        $delete = strpos($store[0], '$this->deleteOldAvatars($user);');
        $rename = strpos($store[0], 'if (!rename($temp, $target)) {');

        $this->assertIsInt($write);
        $this->assertTrue($write < $check && $check < $delete && $delete < $rename, 'Write, check, delete the old one, rename.');
    }

    /**
     * Kunena 7 left the resized copies of an upload when the user took a picture of the gallery: his next upload has the same name, and
     * the copies of the old picture were shown for it.
     */
    public function testTheCopiesOfAnOlderUploadWithTheSameNameAreDeleted(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/UserController.php'));

        $this->assertSame(1, preg_match('/\n    protected function storeNewAvatar\(.*?\n    \}\n/s', $source, $store));
        $this->assertGreaterThan(
            (int) strpos($store[0], '$written = $write($temp);'),
            (int) strpos($store[0], "\$this->deleteResizedAvatars('users/' . basename(\$target));"),
        );
    }
}
