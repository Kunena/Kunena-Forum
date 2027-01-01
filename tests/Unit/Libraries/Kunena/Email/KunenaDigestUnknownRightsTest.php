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

namespace Kunena\Tests\Unit\Libraries\Kunena\Email;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A digest goes by the rule of the e-mails of the mail queue (KunenaMessage::mayGetNotification(), KunenaMessageQueuedRecipientTest): a
 * post of a category whose rights nobody knows on the console was left out of the digest, and taken off the list for good. (The
 * digest sends e-mails: its code is read.)
 */
final class KunenaDigestUnknownRightsTest extends UnitTestCase
{
    public function testTheDigestAsksTheRuleOfTheMailQueue(): void
    {
        $source = Files::read('src/libraries/kunena/src/Email/KunenaDigest.php');
        $send   = strpos($source, 'public static function send(KunenaUser $user, array $ids): bool');

        $this->assertNotFalse($send);
        $this->assertStringContainsString('!$message->mayGetNotification($user, false)', substr($source, $send, 2000));
        $this->assertStringNotContainsString("isAuthorised('read'", substr($source, $send, 2000));
    }
}
