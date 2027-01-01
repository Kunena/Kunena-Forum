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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Message;

use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The quote in a new reply has an empty line below it, as the quotes of Multi-quote have: it was the whole text, and on a phone the cursor
 * could not leave it. A reply without a quote starts empty.
 */
final class KunenaMessageQuoteLineTest extends LibraryTestCase
{
    protected array $settings = ['ipTracking' => 0, 'allowChangeSubject' => 0, 'showImgForGuest' => 1, 'showFileForGuest' => 1];

    private function topic(): KunenaTopic
    {
        $category         = $this->createStub(KunenaCategory::class);
        $category->review = 0;
        $topic            = $this->getStubBuilder(KunenaTopic::class)->onlyMethods(['getCategory'])->getStub();
        $topic->method('getCategory')->willReturn($category);
        $topic->id                    = 5;
        $topic->first_post_id         = 12;
        $topic->first_post_guest_name = 'Visitor';
        $topic->first_post_message    = 'First';

        return $topic;
    }

    public function testTheQuoteOfAMessage(): void
    {
        $message = $this->getStubBuilder(KunenaMessage::class)->onlyMethods(['getTopic', 'getCategory'])->getStub();
        $message->method('getTopic')->willReturn($this->topic());
        $message->method('getCategory')->willReturn($this->topic()->getCategory());
        $message->id      = 12;
        $message->name    = 'Visitor';
        $message->message = 'Hello';

        $this->assertStringEndsWith("]Hello[/quote]\n\n", (string) $message->newReply(['quote' => true])[1]->message);
        $this->assertSame('', (string) $message->newReply(['quote' => false])[1]->message);
    }

    public function testTheQuoteOfTheFirstMessageOfATopic(): void
    {
        $this->assertStringEndsWith("]First[/quote]\n\n", (string) $this->topic()->newReply(true)->message);
    }
}
