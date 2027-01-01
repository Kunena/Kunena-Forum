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

use Joomla\CMS\Mail\Mail;
use Kunena\Forum\Libraries\Email\KunenaEmail;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The mails of the mentions and of the digest had their HTML only, also on a forum with the option "Plain Text Emails".
 */
final class KunenaEmailSetBodyTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->requireJoomla();
    }

    private function mail(bool $plain): string
    {
        $mail = new Mail();
        $mail->setSender(['forum@example.com', 'Forum']);
        $mail->addRecipient('member@example.com');
        KunenaEmail::setBody($mail, '<p>Tom &amp; Jerry</p>', 'Tom & Jerry', $plain);
        $this->assertTrue($mail->preSend());

        return $mail->getSentMIMEMessage();
    }

    public function testTheHtmlHasThePlainTextNextToIt(): void
    {
        $mail = $this->mail(false);

        $this->assertStringContainsString('multipart/alternative', $mail);
        $this->assertStringContainsString('<p>Tom &amp; Jerry</p>', $mail);
        $this->assertStringContainsString("\nTom & Jerry", $mail);
    }

    public function testThePlainMailIsTextOnly(): void
    {
        $mail = $this->mail(true);

        $this->assertStringContainsString('Content-Type: text/plain', $mail);
        $this->assertStringNotContainsString('multipart/alternative', $mail);
        $this->assertStringNotContainsString('<p>', $mail);
        $this->assertStringContainsString("\nTom & Jerry", $mail);
    }

    /**
     * No mail of the library is HTML without a text. (The mails need a whole site: the code is read.)
     */
    public function testTheMentionsAndTheDigestUseIt(): void
    {
        foreach (['Forum/Message/KunenaMessage.php', 'Email/KunenaDigest.php'] as $file) {
            $source = Files::read('src/libraries/kunena/src/' . $file);

            $this->assertStringContainsString('KunenaEmail::setBody($mail, $body, $text);', $source);
            $this->assertStringNotContainsString('isHtml(true)', $source);
        }
    }
}
