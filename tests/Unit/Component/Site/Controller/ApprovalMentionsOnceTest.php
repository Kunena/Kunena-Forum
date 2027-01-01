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
 * The approvals (of one message, of the selected topics, of the selected posts) tell the mentioned users of a message which was
 * published before only about the mentions which its edit added (KunenaMessage::sendApprovalMentionNotifications()): they called
 * sendMentionNotifications() without the old text, so every mentioned user got the e-mail again at each approval. The behaviour
 * is tested in KunenaMessageEmailTest. (The tasks need a whole site: their code is read.)
 */
final class ApprovalMentionsOnceTest extends UnitTestCase
{
    public function testTheApprovalsTellTheNewMentionsOnly(): void
    {
        $topic  = Files::read('src/site/src/Controllers/TopicController.php');
        $topics = Files::read('src/site/src/Controllers/TopicsController.php');

        $this->assertStringContainsString('KunenaMessageHelper::get($message->id, true)->sendApprovalMentionNotifications($publishedBefore);', $topic);
        $this->assertStringContainsString('KunenaMessageHelper::get($topic->first_post_id, true)->sendApprovalMentionNotifications($publishedBefore);', $topics);
        $this->assertStringContainsString('$message->sendApprovalMentionNotifications($publishedBefore);', $topics);
        $this->assertStringNotContainsString('->sendMentionNotifications();', $topics);
    }
}
