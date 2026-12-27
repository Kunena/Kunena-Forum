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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\CMS\Factory;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * "Send a mail to the user when he is banned and unbanned": each mail has a text.
 */
class UserControllerBanMailTest extends ControllerTestCase
{
    private const ADMIN = 10;

    private const MEMBER = 20;

    /**
     * The texts of the mails which were sent.
     *
     * @var string[]
     */
    private static array $sent = [];

    protected array $settings = ['sendMailUserBanned' => 1, 'sendEmails' => 1, 'email' => 'forum@example.org', 'emailSenderName' => 'Forum', 'useMailTemplates' => 0];

    protected function controller(): string
    {
        return UserController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::$sent       = [];
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        // As PHPMailer: a mail without a text is refused.
        $mailer = new class (true) extends Mail {
            public ?\Closure $report = null;

            public function send()
            {
                ($this->report)($this->Body);

                return $this->Body !== '';
            }
        };
        $mailer->report = static function (string $body): void {
            self::$sent[] = $body;
        };
        $factory = $this->createStub(MailerFactoryInterface::class);
        $factory->method('createMailer')->willReturn($mailer);
        Factory::getContainer()->set(MailerFactoryInterface::class, $factory);

        $this->user(self::ADMIN);
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
    }

    /**
     * The texts of the settings are empty by default, and a mail without a text is refused: the user was not told.
     */
    public function testABanWithoutATextInTheSettingsIsMailed(): void
    {
        $this->runTask('ban', self::ADMIN, ['userid' => self::MEMBER, 'block' => 0], 'post', 'site');

        $this->assertSame(['COM_KUNENA_USER_BANNED_MAIL_TITLE'], self::$sent, json_encode($this->messages));
    }
}
