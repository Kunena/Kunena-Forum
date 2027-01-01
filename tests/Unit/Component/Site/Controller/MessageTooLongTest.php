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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A text which is too long is refused before it is parsed: the parser needs many times its size of the memory. (The tasks need a
 * whole site: their code is read.)
 */
final class MessageTooLongTest extends UnitTestCase
{
    public static function tasks(): array
    {
        return [
            'a new post' => ['post', 'KunenaMessage::checkLength($fields[\'message\']);'],
            'an edit'    => ['edit', 'KunenaMessage::checkLength($fields[\'message\'], \strlen((string) $message->message));'],
        ];
    }

    #[DataProvider('tasks')]
    public function testTheLengthIsCheckedBeforeTheTextIsParsed(string $task, string $check): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicController.php'));
        $start  = (int) strpos($source, '    public function ' . $task . '()');
        $body   = substr($source, $start, (int) strpos($source, "\n    }\n", $start) - $start);

        $this->assertSame(1, substr_count($body, $check));
        $this->assertLessThan(strpos($body, 'KunenaParser::parseBBCode('), strpos($body, $check));

        if ($task === 'edit') {
            // The length of the saved text: before the message gets the new one.
            $this->assertLessThan(strpos($body, '$message->edit($fields);'), strpos($body, $check));
        }
    }

    public function testTheErrorHasAText(): void
    {
        $this->assertStringContainsString('COM_KUNENA_LIB_TABLE_MESSAGES_ERROR_TOO_LONG = "', Files::read('src/admin/language/en-GB/com_kunena.libraries.ini'));
    }
}
