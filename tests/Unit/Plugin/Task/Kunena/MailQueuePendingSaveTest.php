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

namespace Kunena\Tests\Unit\Plugin\Task\Kunena;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The task which sends a queued notification saves the recipients who are still to be sent after every 50 e-mails and at the end
 * of the notification, not after each e-mail: the list of a topic with many subscribers was written again for every recipient (2,000
 * recipients: 2,000 writes of up to 240 KB, 12 s of a run of 31 s). (The task sends mails: its code is read.)
 */
final class MailQueuePendingSaveTest extends UnitTestCase
{
    private static function sendNotifications(): string
    {
        $source = str_replace("\r\n", "\n", Files::read('src/plugins/plg_task_kunena/src/Extension/Kunena.php'));

        self::assertSame(1, preg_match('/protected function sendNotifications\(.*?\n    \}\n/s', $source, $m));

        return $m[0];
    }

    public function testTheRecipientsStillToBeSentAreSavedAfterEvery50Mails(): void
    {
        $source = Files::read('src/plugins/plg_task_kunena/src/Extension/Kunena.php');
        $method = self::sendNotifications();

        $this->assertStringContainsString('private const int PENDING_SAVE_INTERVAL = 50;', $source);
        $this->assertStringContainsString('if (++$unsaved >= self::PENDING_SAVE_INTERVAL) {', $method);

        // One write of the list in the method: in the closure which saves it.
        $this->assertSame(1, substr_count($method, "\$db->quote(json_encode(array_values(\$pendingRecipients)))"));
    }

    /**
     * Saved when the sending failed and when it succeeded: the notifications are marked as sent at the end of the batch only, so a
     * run which was stopped before it sent the finished notifications of the batch again to all their recipients, and a sent
     * notification kept the addresses since the last save.
     */
    public function testTheRecipientsWhoGotTheMailAreSavedAtTheEndOfEachNotification(): void
    {
        $method = self::sendNotifications();

        $this->assertSame(1, preg_match('/catch \(Throwable \$e\) \{.*?\n                \}\n(.*?)if \(!\$sent\) \{(.*?)continue;/s', $method, $m));
        $this->assertStringContainsString("\n                if (\$unsaved) {\n                    \$savePending();\n                }\n", $m[1]);
        $this->assertStringContainsString('$failedIds[] = (int) $mail->id;', $m[2]);
    }
}
