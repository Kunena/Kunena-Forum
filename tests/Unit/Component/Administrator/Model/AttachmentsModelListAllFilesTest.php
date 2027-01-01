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

namespace Kunena\Tests\Unit\Component\Administrator\Model;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The list of the files in the backend has every file of its page, as its total counts them: it took them with the right to read a
 * file on the site, which gives an administrator neither the uploads of the other users which wait for their message nor the files
 * of a message which is gone. Those were missing (a page of 20 showed fewer rows), and could not be deleted from the list. (The list
 * needs the database of a site: its code is read.)
 */
final class AttachmentsModelListAllFilesTest extends UnitTestCase
{
    public function testTheListTakesTheFilesWithoutTheRightOfTheSite(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Model/AttachmentsModel.php'));

        $this->assertSame(1, preg_match('/protected function _getList\(.*?\n    \}\n/s', $source, $method));
        $this->assertStringContainsString("KunenaAttachmentHelper::getById(\$ids, 'none')", $method[0]);
    }
}
