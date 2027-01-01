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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Closure;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Email\KunenaMailTemplate;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionProperty;

/**
 * "Send a mail to the user when he is banned and unbanned": each mail has a text.
 */
final class UserControllerBanMailTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int MEMBER = 20;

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
            public ?Closure $report = null;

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

        // The site is in Dutch; the texts show their language.
        $languages = $this->createStub(LanguageFactoryInterface::class);
        $languages->method('createLanguage')->willReturnCallback(function (string $tag): Language {
            $language = $this->createStub(Language::class);
            $language->method('_')->willReturnCallback(static fn (string $key): string => "$tag $key");

            return $language;
        });
        Factory::getContainer()->set(LanguageFactoryInterface::class, $languages);
        $this->replace(KunenaMailTemplate::class, 'languages', []);
        $record = new ComponentRecord(['option' => 'com_languages', 'enabled' => 1]);
        $record->setParams(new Registry(['site' => 'nl-NL']));
        $this->replace(ComponentHelper::class, 'components', ['com_languages' => $record] + (array) (new ReflectionProperty(ComponentHelper::class, 'components'))->getValue());

        $this->user(self::ADMIN);
        $this->user(self::MEMBER);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
    }

    /**
     * The texts of the settings are empty by default, and a mail without a text is refused: the user was not told. The title which is sent
     * then is in the language of the user, not in the one of the moderator.
     */
    public function testABanWithoutATextInTheSettingsIsMailed(): void
    {
        $this->runTask('ban', self::ADMIN, ['userid' => self::MEMBER, 'block' => 0], 'post', 'site');

        $this->assertSame(['nl-NL COM_KUNENA_USER_BANNED_MAIL_TITLE'], self::$sent, json_encode($this->messages));
    }

    /**
     * The warning which bans the user is a ban too.
     */
    public function testTheBanOfTheWarningsIsMailed(): void
    {
        $this->setting(['warnings' => 1, 'warningBanPoints' => 5, 'warningBanDays' => 7, 'warningExpireDays' => 30, 'logModeration' => 0]);
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'T', 'posts' => 1, 'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::MEMBER, 'last_post_id' => 1, 'last_post_time' => 1000, 'last_post_userid' => self::MEMBER, 'language' => '*']);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::MEMBER, 'name' => 'N', 'subject' => 'T', 'time' => 1000, 'ip' => '']);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Text']);

        Factory::$language->method('getPluralSuffixes')->willReturn(['1']);

        foreach ([[2, []], [5, ['nl-NL COM_KUNENA_USER_BANNED_MAIL_TITLE']]] as [$points, $mails]) {
            $this->runTask('warn', self::ADMIN, ['mesid' => 1, 'id' => 1, 'points' => $points, 'reason' => 'Rude'], 'post', 'site');
            $this->assertSame($mails, self::$sent, json_encode($this->messages));
        }
    }
}
