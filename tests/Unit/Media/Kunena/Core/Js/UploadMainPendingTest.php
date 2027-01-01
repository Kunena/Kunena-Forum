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

namespace Kunena\Tests\Unit\Media\Kunena\Core\Js;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The form of a post is sent only when no upload is running any more: the first finished upload of several enabled the button, and
 * the files still on their way were not in the post. A refusal without a message enables it too (it stayed disabled for good). The
 * removal of a file and the refusal of too many files enabled it while another file was still on its way.
 * (The script runs in a browser: its code is read.)
 */
final class UploadMainPendingTest extends UnitTestCase
{
    public function testTheFormWaitsForEveryUpload(): void
    {
        $script = str_replace("\r\n", "\n", Files::read('src/media/kunena/core/js/upload.main.js'));

        $this->assertStringContainsString('pending += files.length;', $script);
        $this->assertStringContainsString('const last = finished();', $script);
        $this->assertSame(3, substr_count($script, 'setSubmit(last);'), 'A saved file, a refused one, and one which Remove all took off the list.');
        $this->assertStringContainsString('setSubmit(finished());', $script);

        // No upload enables the form on its own any more, nor the removal of a file or the refusal of too many files while another
        // file is on its way (the post was sent without it).
        $this->assertSame(0, substr_count($script, 'setSubmit(true);'));
        $this->assertStringNotContainsString('submit.disabled = false;', $script);
        $this->assertSame(3, substr_count($script, 'setSubmit(pending === 0);'), 'The removal, the refusal, and the private files of a refused post.');
    }
}
