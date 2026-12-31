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

namespace Kunena\Tests\Unit\Security;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * "Hide Replies For Guests": a guest read the hidden replies in the history under the reply form, in a quote, in the feed of a category
 * and in the tooltip of the last post in the index.
 */
class HiddenRepliesTest extends UnitTestCase
{
    private static function method(string $file, string $name): string
    {
        $code = str_replace("\r\n", "\n", Files::read('src/' . $file));

        self::assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $code, $match), $name);

        return $match[0];
    }

    public function testTheHistoryHasTheTeaser(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/topic/edit/history/default.php');

        $this->assertStringContainsString("echo \$teaser ? Text::_('COM_KUNENA_TEASER_TEXT') : KunenaParser::parseBBCode(", $code);
        $this->assertStringContainsString('$teaser ? [] : $this->message->getAttachments()', $code);
    }

    public function testTheQuoteIsEmpty(): void
    {
        $reply = self::method('libraries/kunena/src/Forum/Message/KunenaMessage.php', 'newReply');

        $this->assertStringContainsString('KunenaConfig::getInstance()->teaser && $this->id != $topic->first_post_id;', $reply);
        $this->assertStringContainsString("if (\$fields['quote'] === true && !\$hidden) {", $reply);
    }

    public function testTheFeedOfACategoryAndTheIndex(): void
    {
        $feed = self::method('site/src/Controller/Application/Category/Feed/CategoryDisplay.php', 'before');
        $link = self::method('libraries/kunena/src/Layout/KunenaLayout.php', 'getLastPostLink');

        $this->assertMatchesRegularExpression('/config->teaser && [^\n]+\{\s+\$description = Text::_\(\'COM_KUNENA_TEASER_TEXT\'\);/', $feed);
        $this->assertStringContainsString('$hidden ? $lastTopic->first_post_message : $lastTopic->last_post_message', $link);
    }
}
