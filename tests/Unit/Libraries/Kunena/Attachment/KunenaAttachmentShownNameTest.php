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

namespace Kunena\Tests\Unit\Libraries\Kunena\Attachment;

use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The name of an attachment which the forum shows (the list of the files, the name of a download). The file of an anonymous message
 * gets a random name on the disk (its folder and its name told who wrote the message), and its name is kept in filename_real. Without
 * the protection of the attachments (the default) the forum showed the name on the disk: 32 hexadecimal characters without an
 * extension, so the download had no extension either.
 */
final class KunenaAttachmentShownNameTest extends UnitTestCase
{
    private const string RANDOM = '3f9c0a1b2c3d4e5f60718293a4b5c6e1';

    public function testARandomNameOnTheDiskShowsTheNameOfTheUpload(): void
    {
        $this->requireJoomla();

        $attachment = self::bare(KunenaAttachment::class, ['protected' => 0, 'filename' => self::RANDOM, 'filename_real' => 'report.pdf']);

        $this->assertSame(['report.pdf', 'pdf'], [$attachment->getFilename(false), $attachment->getExtension(false)]);
    }

    /**
     * The list of the files in the form of an edited post had the random names: two PDF files could not be told apart, and "Remove File"
     * deletes at once.
     */
    public function testTheFormListsTheNameOfTheUpload(): void
    {
        $this->requireJoomla();

        foreach ([[1, self::RANDOM, 'report.pdf', 'report.pdf'], [0, self::RANDOM, 'report.pdf', 'report.pdf'], [0, 'report-1.pdf', 'report.pdf', 'report-1.pdf']] as [$protected, $filename, $real, $shown]) {
            $attachment = new class () extends KunenaAttachment {
                public function __construct()
                {
                }

                public function getUrl($thumb = false, $inline = true, $escape = true): string
                {
                    return 'index.php?id=1';
                }
            };
            $attachment->protected     = $protected;
            $attachment->filename      = $filename;
            $attachment->filename_real = $real;
            $attachment->filetype      = 'application/pdf';
            $attachment->size          = 2048;

            $this->assertSame($shown, $attachment->getFormFile()->name);
        }
    }
}
