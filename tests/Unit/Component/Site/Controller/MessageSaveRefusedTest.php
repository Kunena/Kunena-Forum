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
 * A message which the database refused (KunenaMessage::save() gives false, without an exception) is an error of the post, of
 * the edit and of the reply of the API: they went on as if it was saved, said so, and sent the mails of the subscribers about
 * a post which is not there. (The tasks need a whole site: their code is read.)
 */
final class MessageSaveRefusedTest extends UnitTestCase
{
    public function testTheSiteRefusesAMessageWhichIsNotSaved(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicController.php'));

        // The post and the edit.
        $this->assertSame(2, preg_match_all('/if \(!\$message->save\(\)\) \{\s*throw new Exception\(Text::_\(\'COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED\'\)\);/', $source));
        $this->assertStringContainsString('COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED = "', Files::read('src/admin/language/en-GB/com_kunena.libraries.ini'));
    }

    public function testTheApiRefusesAReplyWhichIsNotSaved(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Api/KunenaApiReply.php'));

        $this->assertMatchesRegularExpression('/\$saved = \$message->save\(\);.*?if \(!\$saved\) \{\s*throw new RuntimeException\(Text::_\(\'COM_KUNENA_LIB_MESSAGE_ERROR_NOT_SAVED\'\), 400\);/s', $source);
    }
}
