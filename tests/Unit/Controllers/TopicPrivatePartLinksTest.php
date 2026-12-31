<?php

/**
 * Kunena Component
 *
 * The private part of a post follows the rules of the text: the maximum of links and of the length, and no links of a new user. Only
 * the message itself was checked, so any number of links reached the author of the post replied to.
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Tests\Unit\Controllers;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TopicPrivatePartLinksTest extends TestCase
{
    private const CONTROLLER = __DIR__ . '/../../../src/site/src/Controllers/TopicController.php';

    private static function method(string $name): string
    {
        $source = (string) file_get_contents(self::CONTROLLER);
        $start  = strpos($source, "function {$name}(");

        self::assertNotFalse($start, "TopicController::{$name}()");

        return substr($source, $start, strpos($source, "\n    }\n", $start) - $start);
    }

    public static function tasks(): array
    {
        return ['a new post' => ['post', 'postPrivate'], 'an edit' => ['edit', 'editPrivate']];
    }

    /**
     * The text which is checked is the one which is saved: an edit checked the field private_message, which no form has.
     */
    #[DataProvider('tasks')]
    public function testThePrivatePartIsCheckedBeforeItIsSaved(string $task, string $save): void
    {
        $body = self::method($task);

        $this->assertStringContainsString("getRaw('message_private')", $body);
        $this->assertStringNotContainsString('private_message', $body);

        $places = [
            'the length'            => strpos($body, "\$this->privatePart(\$fields['private'])"),
            'the links of new users' => strpos($body, '$private = (string) $this->removeLinksInMessage($private);'),
            'the maximum of links'  => strpos($body, '$this->checkMaxLinks($html . \' \' . KunenaParser::parseBBCode($private), $topic)'),
            'the message is saved'  => strpos($body, '$message->save()'),
            'the private part is saved' => strpos($body, "\$this->{$save}(\$message, \$private);"),
        ];

        foreach ($places as $what => $place) {
            $this->assertNotFalse($place, $what);
        }

        $sorted = $places;
        asort($sorted);

        $this->assertSame(array_keys($places), array_keys($sorted));
    }

    #[DataProvider('tasks')]
    public function testTheSaveReadsNoTextOfTheRequest(string $task, string $save): void
    {
        $this->assertStringNotContainsString("'message_private'", self::method($save));
    }
}
