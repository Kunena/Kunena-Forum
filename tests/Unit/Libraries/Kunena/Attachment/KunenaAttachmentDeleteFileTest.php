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

namespace Joomla\Filesystem;

/**
 * The unlink() of Joomla's File::delete(): the server may not delete a file with "stuck" in its name.
 */
function unlink(string $file): bool
{
    return !str_contains($file, 'stuck') && \unlink($file);
}

namespace Kunena\Tests\Unit\Libraries\Kunena\Attachment;

use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Tests\Unit\Support\EmptyDatabase;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Throwable;

/**
 * A file which the server may not delete (another owner) does not keep the other files of the deleted posts.
 */
final class KunenaAttachmentDeleteFileTest extends UnitTestCase
{
    // In a process of its own: File::delete() keeps the unlink() which it has called once.
    #[RunInSeparateProcess]
    public function testAFileWhichCannotBeDeletedDoesNotKeepTheOtherOnes(): void
    {
        $this->requireJoomla();

        // No other attachment has the files: without an answer of the database they stay.
        EmptyDatabase::install();

        $folder = 'media/kunena/attachments/delete-test-' . bin2hex(random_bytes(4));
        $path   = JPATH_ROOT . '/' . $folder;
        mkdir($path . '/thumb', 0777, true);
        touch($path . '/stuck.png');
        touch($path . '/thumb/stuck.png');
        touch($path . '/thumb/other.png');
        rename($path . '/thumb/other.png', $path . '/other.png');

        try {
            foreach (['stuck.png', 'other.png'] as $name) {
                self::invoke(self::bare(KunenaAttachment::class, ['folder' => $folder, 'filename' => $name, '_exists' => true]), 'deleteFile');
            }

            $error = '';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        } finally {
            $left = is_file($path . '/other.png');
            array_map(\unlink(...), array_merge(glob($path . '/*.png'), glob($path . '/thumb/*.png')));
            rmdir($path . '/thumb');
            rmdir($path);
        }

        $this->assertSame(['', false], [$error, $left]);
    }
}
