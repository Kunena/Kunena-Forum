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
 * "Insert all" and "Set all private" follow the state of each file: "Insert all" put a private file into the text (and made it
 * inline: a file of the private message shown in the post), "Set all private" made the files of the text private too (their tags
 * stayed in the text) and marked every button done. (The script runs in a browser: its code is read.)
 */
final class UploadMainPrivateStateTest extends UnitTestCase
{
    public function testTheButtonsForAllFilesFollowEachFile(): void
    {
        $script = str_replace("\r\n", "\n", Files::read('src/media/kunena/core/js/upload.main.js'));

        $this->assertStringContainsString("const isPrivateFile = (id) => fileButtons('private')", $script);

        $this->assertSame(1, preg_match('/const insertAll = \(e\) => \{.*?\n\t\};\n/s', $script, $insert));
        $this->assertStringContainsString('|| isPrivateFile(file.id)) {', $insert[0]);

        $this->assertSame(1, preg_match('/const setSecureAll = async \(e\) => \{.*?\n\t\};\n/s', $script, $secure));
        $this->assertStringContainsString(".filter((id) => !new RegExp('\\\\[attachment=' + id + '\\\\]').test(text));", $secure[0]);
        $this->assertStringContainsString('.filter((button) => ids.map(String).includes(String(fileIdOf(buttonData.get(button)))))', $secure[0]);
    }
}
