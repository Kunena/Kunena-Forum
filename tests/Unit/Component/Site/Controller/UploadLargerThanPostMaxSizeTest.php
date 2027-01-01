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
 * PHP drops the file and all the fields of a request which is larger than post_max_size: the upload of a post said "Forbidden" (it has no
 * category), the one of an avatar that no file was sent. The tasks close all the output buffers, so this test reads their code.
 */
final class UploadLargerThanPostMaxSizeTest extends UnitTestCase
{
    public function testTheUploadsSayThatTheFileIsTooLarge(): void
    {
        foreach (['Topic/TopicAttachmentsTrait.php' => "getInt('catid', 0)", 'UserController.php' => "'filename'   =>"] as $file => $first) {
            $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/' . $file));
            $upload = substr($source, (int) strpos($source, 'public function upload()'));
            $check  = strpos($upload, "if (\$this->input->getMethod() === 'POST' && !\$_POST && !\$_FILES && str_starts_with(\$this->input->server->getString('CONTENT_TYPE', ''), 'multipart/')) {\n                throw new RuntimeException(Text::_('COM_KUNENA_UPLOAD_ERROR_SIZE'), 400);");

            $this->assertNotFalse($check, $file);
            $this->assertGreaterThan(strpos($upload, 'try {'), $check, 'The answer is JSON.');
            $this->assertLessThan(strpos($upload, $first), $check, 'Before the fields are read.');
        }
    }
}
