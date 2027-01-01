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
 * The files of an edited message which are protected ("Protect attachments"): the script named them by their hash, which the list
 * of the files of a message (task loadattachments) does not give, so their name was "undefined" ("Insert all" wrote
 * [attachment=N]undefined[/attachment]). The name is the fallback. (The script runs in a browser: its code is read.)
 */
final class UploadMainProtectedNameTest extends UnitTestCase
{
    public function testAProtectedFileWithoutAHashHasItsName(): void
    {
        $script     = Files::read('src/media/kunena/core/js/upload.main.js');
        $controller = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicController.php'));

        // The list of the files of a message has no hash.
        $this->assertSame(1, preg_match('/public function loadattachments\(\).*?\n    \}\n/s', $controller, $method));
        $this->assertStringNotContainsString('->hash', $method[0]);

        $this->assertStringNotContainsString('isProtected ? file.hash : file.name', $script);
        $this->assertSame(2, substr_count($script, 'isProtected ? (file.hash || file.name) : file.name'));
    }
}
