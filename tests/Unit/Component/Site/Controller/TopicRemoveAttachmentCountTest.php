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
 * The removal of a file of a saved message in the form of the edit (task removeattachments) takes it off the count of the topic:
 * the count went down only in the save of the message with the removal (KunenaMessage::updateAttachments()), and the save after the
 * removal finds the file no more, so the topic kept its paperclip in the lists. (The task needs a whole site: its code is read.)
 */
final class TopicRemoveAttachmentCountTest extends UnitTestCase
{
    public function testTheTopicCountsTheFileNoMore(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicController.php'));

        $this->assertSame(1, preg_match('/public function removeattachments\(\).*?\n    \}\n/s', $source, $method));

        $delete = strpos($method[0], '$success[\'result\'] = $instance->delete();');
        $count  = strpos($method[0], '$topic->attachments = max(0, (int) $topic->attachments - 1);');

        $this->assertNotFalse($count);
        $this->assertLessThan($count, $delete);
        $this->assertStringContainsString('if ($success[\'result\'] && $message instanceof KunenaMessage && $message->exists() && (int) $message->hold === (int) $message->getTopic()->hold) {', $method[0]);
    }
}
