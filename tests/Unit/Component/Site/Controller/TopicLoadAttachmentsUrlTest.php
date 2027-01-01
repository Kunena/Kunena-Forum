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
 * The list of the files of an edited message (task loadattachments, JSON) has their addresses as addresses: they were escaped for
 * HTML (&amp;), and the script sets them as the src of the preview, so an address of the forum (protected, private, anonymous)
 * asked for "amp;id" and the preview was broken. (The task needs a whole site: its code is read.)
 */
final class TopicLoadAttachmentsUrlTest extends UnitTestCase
{
    public function testTheAddressesAreNotEscapedForHtml(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicController.php'));

        $this->assertSame(1, preg_match('/public function loadattachments\(\).*?\n    \}\n/s', $source, $method));
        $this->assertStringContainsString('$attach->getFormFile()', $method[0]);

        $source = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Attachment/KunenaAttachment.php'));

        $this->assertSame(1, preg_match('/public function getFormFile\(\).*?\n    \}\n/s', $source, $method));
        $this->assertStringContainsString('$object->path      = $this->getUrl(false, true, false);', $method[0]);
    }
}
