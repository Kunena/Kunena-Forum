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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Joomla\CMS\Factory;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Kunena\Forum\Libraries\Tools\KunenaMailTest;
use Kunena\Tests\Integration\LibraryTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\MockObject\Stub;

/**
 * The test e-mails have the sender of the real ones: they had the title of the forum, also when the option "Sender name" had another name, so a mistake in
 * that option was not seen (and the option seemed to do nothing).
 */
final class KunenaMailTestSenderTest extends LibraryTestCase
{
    protected array $settings = ['email' => 'forum@example.com', 'boardTitle' => 'My Forum', 'emailSenderName' => 'The Team'];

    public function testTheTestEmailHasTheNameOfTheSender(): void
    {
        $senders = [];
        $mail    = $this->createStub(Mail::class);
        $mail->method('setSender')->willReturnCallback(function ($from) use (&$senders, $mail): Stub {
            $senders[] = $from;

            return $mail;
        });
        $mail->method('send')->willReturn(true);
        $factory = $this->createStub(MailerFactoryInterface::class);
        $factory->method('createMailer')->willReturn($mail);
        Factory::getContainer()->share(MailerFactoryInterface::class, static fn (): Stub => $factory);

        $this->assertTrue(KunenaMailTest::send('me@example.com')['ok']);
        $this->assertSame([['forum@example.com', 'The Team']], $senders);

        // "Send me this e-mail" of the mail templates (it needs the templates of a site: its code is read).
        $this->assertStringContainsString('$mail->setSender(KunenaMailTemplate::sender());', Files::read('src/libraries/kunena/src/Tools/KunenaMailPreview.php'));
    }
}
