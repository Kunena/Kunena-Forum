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

namespace Kunena\Tests\Unit\Libraries\Kunena\Attachment;

use Kunena\Forum\Libraries\Attachment\KunenaPendingAttachment;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The files which wait for a message have a limit: a member who uploaded file after file without posting filled the disk.
 */
class KunenaPendingAttachmentLimitTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testTheLimitFollowsTheFilesOfAMessage(): void
    {
        $this->assertSame(16, KunenaPendingAttachment::limit(8, true));
        $this->assertSame(50, KunenaPendingAttachment::limit(0, true));
        $this->assertSame(160, KunenaPendingAttachment::limit(8, false), 'The guests share one user id');
    }

    public function testTheUploadAsksForTheLimitBeforeItTakesTheFile(): void
    {
        $upload = self::method('site/src/Controllers/TopicController.php', 'upload');
        $check  = strpos($upload, 'KunenaAttachmentHelper::countPending(');

        $this->assertIsInt($check);
        $this->assertLessThan(strpos($upload, '->ajaxUpload('), $check);
    }
}
