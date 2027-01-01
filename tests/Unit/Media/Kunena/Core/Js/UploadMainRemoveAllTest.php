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
 * "Remove all" of the posting form removes the files of its list only: it took every [attachment=N] of the text, and a reply which
 * quotes a post has the files of that post in its quote, so a moderator (or the author of the quoted post) deleted them from the
 * quoted post. (The script runs in a browser: its code is read.)
 */
final class UploadMainRemoveAllTest extends UnitTestCase
{
    public function testOnlyTheFilesOfTheListAreRemoved(): void
    {
        $script = str_replace("\r\n", "\n", Files::read('src/media/kunena/core/js/upload.main.js'));

        $this->assertSame(1, preg_match('/const removeAll = async \(e\) => \{.*?\n\t\};\n/s', $script, $function));
        $this->assertStringContainsString('const listed = new Set(listedFiles().map((file) => Number(file.id)));', $function[0]);
        $this->assertStringContainsString('if (listed.has(parseInt(match[1], 10))', $function[0]);
    }
}
