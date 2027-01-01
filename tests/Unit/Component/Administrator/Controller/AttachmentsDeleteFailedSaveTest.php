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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The delete of an attachment of a message in the backend: the message deletes the file when it is saved. A save which failed (the
 * check of an old message, a database error) kept the file, and the page said "The attachment(s) has been deleted successfully", or
 * showed the error page of the exception. Now the error is shown, without the message of success. (The task needs a whole site:
 * its code is read.)
 */
final class AttachmentsDeleteFailedSaveTest extends UnitTestCase
{
    public function testAFailedSaveIsAnError(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/AttachmentsController.php'));

        $this->assertSame(1, preg_match('/public function delete\(\).*?\n    \}\n/s', $source, $method));
        $this->assertStringContainsString('$saved = $message->save();', $method[0]);
        $this->assertStringNotContainsString("\n            \$message->save();\n", $method[0]);
        $this->assertMatchesRegularExpression("/if \\(!\\\$failed\\) \\{\n\s*\\\$this->app->enqueueMessage\\(Text::_\\('COM_KUNENA_ATTACHMENTS_DELETED_SUCCESSFULLY'\\), 'success'\\);/", $method[0]);
    }
}
